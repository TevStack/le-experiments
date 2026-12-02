<?php
/**
 * Results maths.
 *
 * Every slot is judged on its own, using every visitor: in a slot, a
 * visitor counts for whichever option of that slot they saw, whatever they
 * saw elsewhere. That's what makes multi-slot tests about as quick as a
 * single A/B test per slot.
 *
 * - Chance the leader beats the original: two-proportion normal
 *   approximation, which agrees with a flat-prior Bayesian answer at these
 *   sample sizes.
 * - Likely range: 90% interval for the relative uplift, on the log of the
 *   rate ratio.
 * - A slot whose option was edited mid-test only counts visitors who arrived
 *   after the edit (restart_at).
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Stats {

	const SOURCES = array(
		'ads'      => 'Google Ads / paid',
		'organic'  => 'Organic search',
		'social'   => 'Social',
		'email'    => 'Email',
		'referral' => 'Other websites',
		'direct'   => 'Direct',
	);

	/* ------------------------------------------------------------ maths */

	public static function phi( $z ) {
		$t = 1 / ( 1 + 0.2316419 * abs( $z ) );
		$d = 0.3989423 * exp( -$z * $z / 2 );
		$p = $d * $t * ( 0.3193815 + $t * ( -0.3565638 + $t * ( 1.781478 + $t * ( -1.821256 + $t * 1.330274 ) ) ) );
		return $z > 0 ? 1 - $p : $p;
	}

	/**
	 * Compare an option ($b) with the original ($a).
	 *
	 * @param array $a array( 'vis' => int, 'conv' => int )
	 * @param array $b same
	 * @return array ra, rb, up, lo, hi (percent), chance (0–100), ok
	 */
	public static function compare( array $a, array $b ) {
		$ra = $a['vis'] ? $a['conv'] / $a['vis'] : 0;
		$rb = $b['vis'] ? $b['conv'] / $b['vis'] : 0;
		if ( ! $a['vis'] || ! $b['vis'] || ! $a['conv'] || ! $b['conv'] ) {
			return array( 'ra' => $ra, 'rb' => $rb, 'up' => 0, 'lo' => 0, 'hi' => 0, 'chance' => 50, 'ok' => false );
		}
		$se  = sqrt( $ra * ( 1 - $ra ) / $a['vis'] + $rb * ( 1 - $rb ) / $b['vis'] );
		$sl  = sqrt( ( 1 - $ra ) / $a['conv'] + ( 1 - $rb ) / $b['conv'] );
		$lr  = log( $rb / $ra );
		return array(
			'ra'     => $ra,
			'rb'     => $rb,
			'up'     => ( $rb / $ra - 1 ) * 100,
			'lo'     => ( exp( $lr - 1.645 * $sl ) - 1 ) * 100,
			'hi'     => ( exp( $lr + 1.645 * $sl ) - 1 ) * 100,
			'chance' => $se > 0 ? self::phi( ( $rb - $ra ) / $se ) * 100 : 50,
			'ok'     => true,
		);
	}

	/** Visitors needed per option to detect $uplift (relative) from $rate, 95% / 80% power. */
	public static function sample_size( $rate, $uplift ) {
		$p1 = $rate;
		$p2 = min( 0.99, $rate * ( 1 + $uplift ) );
		if ( $p2 <= $p1 ) {
			return 0;
		}
		$z = 1.96 + 0.8416;
		return (int) ceil( $z * $z * ( $p1 * ( 1 - $p1 ) + $p2 * ( 1 - $p2 ) ) / pow( $p2 - $p1, 2 ) );
	}

	/* ------------------------------------------------------------ data */

	private static function rows( $experiment_id ) {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'SELECT combo, first_seen, device, source, is_return, views, engaged, scrolled, form_started, tel, converted_at, value FROM ' . LE_X_DB::table( 'visitors' ) . ' WHERE experiment_id = %d', // phpcs:ignore WordPress.DB
				$experiment_id
			),
			ARRAY_A
		);
	}

	/**
	 * Everything the results screens show, for one experiment.
	 */
	public static function report( array $exp ) {
		$rows = self::rows( $exp['id'] );
		foreach ( $rows as $i => $r ) {
			$rows[ $i ]['parts'] = le_x_combo_parts( $r['combo'] );
			$rows[ $i ]['ts']    = strtotime( $r['first_seen'] . ' UTC' );
			$rows[ $i ]['cts']   = $r['converted_at'] ? strtotime( $r['converted_at'] . ' UTC' ) : 0;
		}
		return self::build( $exp, $rows, null );
	}

	/**
	 * Build the report from visitor rows. Split out so it can be tested
	 * without a database.
	 *
	 * @param int|null $now Unix time "now" (for tests).
	 */
	public static function build( array $exp, array $rows, $now = null ) {
		$now      = $now ? $now : time();
		$settings = le_x_get( 'winner' );
		$started  = $exp['started_at'] ? strtotime( $exp['started_at'] . ' UTC' ) : $now;
		$end      = ( 'ended' === $exp['status'] && $exp['ended_at'] ) ? strtotime( $exp['ended_at'] . ' UTC' ) : $now;
		$days     = max( 0, (int) floor( ( $end - $started ) / DAY_IN_SECONDS ) );

		$slots = array();
		foreach ( $exp['slots'] as $i => $slot ) {
			$slots[] = self::slot( $exp, $slot, $i, $rows, $started, $end, $settings );
		}

		// Whole-test numbers.
		$total_vis  = count( $rows );
		$total_conv = 0;
		$views      = 0;
		foreach ( $rows as $r ) {
			$total_conv += $r['cts'] ? 1 : 0;
			$views      += (int) $r['views'];
		}
		$uncounted     = (int) ( isset( $exp['uncounted'] ) ? $exp['uncounted'] : 0 );
		$consent_share = ( $views + $uncounted ) ? $views / ( $views + $uncounted ) : 1;
		$per_day       = $days ? $total_vis / max( 1, ( $end - $started ) / DAY_IN_SECONDS ) : 0;
		$month_all     = $consent_share > 0 ? $per_day * 30.4 / $consent_share : 0;

		// Impact, using the slot with the most data as the baseline rate.
		$base = 0;
		$most = -1;
		foreach ( $slots as $s ) {
			if ( $s['options'] && $s['options'][0]['vis'] > $most ) {
				$most = $s['options'][0]['vis'];
				$base = $s['cmp']['ra'];
			}
		}
		$mult_all    = 1;
		$mult_proven = 1;
		foreach ( $slots as $s ) {
			if ( $s['lead'] > 0 && $s['cmp']['ok'] && 'flat' !== $s['state'] ) {
				$mult_all *= $s['cmp']['rb'] / $s['cmp']['ra'];
				if ( in_array( $s['state'], array( 'winner', 'applied' ), true ) ) {
					$mult_proven *= $s['cmp']['rb'] / $s['cmp']['ra'];
				}
			}
		}

		$combos = self::combos( $exp, $rows );

		return array(
			'days'          => $days,
			'visitors'      => $total_vis,
			'conversions'   => $total_conv,
			'consent_share' => $consent_share,
			'month_all'     => $month_all,
			'base'          => $base,
			'mult_all'      => $mult_all,
			'mult_proven'   => $mult_proven,
			'extra_all'     => $month_all * $base * ( $mult_all - 1 ),
			'extra_proven'  => $month_all * $base * ( $mult_proven - 1 ),
			'slots'         => $slots,
			'combos'        => $combos,
			'interaction'   => self::interaction( $exp, $rows, $slots ),
			'findings'      => self::findings( $exp, $slots, $settings ),
			'ready'         => count(
				array_filter(
					$slots,
					function ( $s ) {
						return 'winner' === $s['state'];
					}
				)
			),
		);
	}

	/** One slot: per-option numbers, the leader, checks, series, segments. */
	private static function slot( array $exp, array $slot, $pos, array $rows, $exp_start, $end, array $settings ) {
		$start = $exp_start;
		if ( $slot['restart_at'] ) {
			$start = max( $start, strtotime( $slot['restart_at'] . ' UTC' ) );
		}
		$mine = array_values(
			array_filter(
				$rows,
				function ( $r ) use ( $start, $pos ) {
					return $r['ts'] >= $start && isset( $r['parts'][ $pos ] );
				}
			)
		);

		$n    = max( 1, count( $slot['options'] ) );
		$opts = array();
		for ( $k = 0; $k < $n; $k++ ) {
			$opts[ $k ] = array( 'vis' => 0, 'conv' => 0 );
		}
		foreach ( $mine as $r ) {
			$k = $r['parts'][ $pos ];
			if ( isset( $opts[ $k ] ) ) {
				$opts[ $k ]['vis']++;
				$opts[ $k ]['conv'] += $r['cts'] ? 1 : 0;
			}
		}

		// Leader: best rate among options with visitors.
		$lead = 0;
		$best = -1;
		foreach ( $opts as $k => $o ) {
			$rate = $o['vis'] ? $o['conv'] / $o['vis'] : -1;
			if ( $rate > $best ) {
				$best = $rate;
				$lead = $k;
			}
		}
		$vs  = $lead > 0 ? $lead : ( $n > 1 ? 1 : 0 );
		$cmp = self::compare( $opts[0], $opts[ $vs ] );

		$days     = max( 0, (int) floor( ( $end - $start ) / DAY_IN_SECONDS ) );
		$min_conv = $opts ? min( wp_list_pluck( $opts, 'conv' ) ) : 0;
		$checks   = array(
			'days'   => $days >= (int) $settings['min_days'],
			'conv'   => $min_conv >= (int) $settings['min_conversions'],
			'chance' => $lead > 0 && $cmp['ok'] && $cmp['chance'] >= (float) $settings['chance'],
		);

		if ( 'applied' === $slot['status'] ) {
			$state = 'applied';
		} elseif ( 'draft' === $exp['status'] ) {
			$state = 'draft';
		} elseif ( $checks['days'] && $checks['conv'] && $checks['chance'] && in_array( $slot['status'], array( 'testing', 'ended' ), true ) ) {
			$state = 'winner';
		} elseif ( 'ended' === $slot['status'] || 'ended' === $exp['status'] ) {
			$state = 'flat';
		} else {
			$state = 'running';
		}

		$options = array();
		foreach ( $slot['options'] as $o ) {
			$k         = (int) $o['idx'];
			$v         = isset( $opts[ $k ] ) ? $opts[ $k ] : array( 'vis' => 0, 'conv' => 0 );
			$options[] = array(
				'idx'         => $k,
				'label'       => $o['label'],
				'template_id' => (int) $o['template_id'],
				'vis'         => $v['vis'],
				'conv'        => $v['conv'],
				'rate'        => $v['vis'] ? $v['conv'] / $v['vis'] : 0,
			);
		}

		return array(
			'slot'     => $slot,
			'pos'      => $pos,
			'start'    => $start,
			'days'     => $days,
			'options'  => $options,
			'lead'     => $lead,
			'vs'       => $vs,
			'cmp'      => $cmp,
			'min_conv' => $min_conv,
			'checks'   => $checks,
			'state'    => $state,
			'series'   => self::series( $mine, $pos, $vs, $start, $end ),
			'segments' => self::segments( $mine, $pos, $vs ),
			'extra'    => self::secondary( $mine, $pos, $vs ),
		);
	}

	/** Daily and running totals for the original and the leader, with chance per day. */
	private static function series( array $rows, $pos, $vs, $start, $end ) {
		$days = max( 1, (int) ceil( ( $end - $start ) / DAY_IN_SECONDS ) );
		$days = min( $days, 366 );
		$out  = array();
		for ( $d = 0; $d < $days; $d++ ) {
			$out[ $d ] = array( 'va' => 0, 'vb' => 0, 'ca' => 0, 'cb' => 0 );
		}
		foreach ( $rows as $r ) {
			$k = $r['parts'][ $pos ];
			if ( 0 !== $k && $vs !== $k ) {
				continue;
			}
			$side = 0 === $k ? 'a' : 'b';
			$d    = min( $days - 1, max( 0, (int) floor( ( $r['ts'] - $start ) / DAY_IN_SECONDS ) ) );
			$out[ $d ][ 'v' . $side ]++;
			if ( $r['cts'] ) {
				$cd = min( $days - 1, max( 0, (int) floor( ( $r['cts'] - $start ) / DAY_IN_SECONDS ) ) );
				$out[ $cd ][ 'c' . $side ]++;
			}
		}
		$cum = array( 'va' => 0, 'vb' => 0, 'ca' => 0, 'cb' => 0 );
		foreach ( $out as $d => $day ) {
			foreach ( $cum as $k => $v ) {
				$cum[ $k ] += $day[ $k ];
			}
			$c                     = self::compare( array( 'vis' => $cum['va'], 'conv' => $cum['ca'] ), array( 'vis' => $cum['vb'], 'conv' => $cum['cb'] ) );
			$out[ $d ]['cum']      = $cum;
			$out[ $d ]['ra']       = $cum['va'] ? $cum['ca'] / $cum['va'] : null;
			$out[ $d ]['rb']       = $cum['vb'] ? $cum['cb'] / $cum['vb'] : null;
			$out[ $d ]['chance']   = $c['ok'] ? $c['chance'] : null;
			$out[ $d ]['weekend']  = in_array( (int) gmdate( 'N', $start + $d * DAY_IN_SECONDS ), array( 6, 7 ), true );
		}
		return $out;
	}

	/** Original vs leader within each device, traffic source and new/returning group. */
	private static function segments( array $rows, $pos, $vs ) {
		$groups = array(
			'device' => array(
				'label' => __( 'Device', 'le-experiments' ),
				'key'   => 'device',
				'names' => array( 'm' => __( 'Mobile', 'le-experiments' ), 't' => __( 'Tablet', 'le-experiments' ), 'd' => __( 'Desktop', 'le-experiments' ) ),
			),
			'source' => array(
				'label' => __( 'Traffic source', 'le-experiments' ),
				'key'   => 'source',
				'names' => self::SOURCES,
			),
			'visitor' => array(
				'label' => __( 'Visitor', 'le-experiments' ),
				'key'   => 'is_return',
				'names' => array( '0' => __( 'New', 'le-experiments' ), '1' => __( 'Returning', 'le-experiments' ) ),
			),
		);
		$total = count( $rows );
		$out   = array();
		foreach ( $groups as $g ) {
			foreach ( $g['names'] as $val => $name ) {
				$a = array( 'vis' => 0, 'conv' => 0 );
				$b = array( 'vis' => 0, 'conv' => 0 );
				$n = 0;
				foreach ( $rows as $r ) {
					if ( (string) $r[ $g['key'] ] !== (string) $val ) {
						continue;
					}
					$n++;
					$k = $r['parts'][ $pos ];
					if ( 0 === $k ) {
						$a['vis']++;
						$a['conv'] += $r['cts'] ? 1 : 0;
					} elseif ( $vs === $k ) {
						$b['vis']++;
						$b['conv'] += $r['cts'] ? 1 : 0;
					}
				}
				if ( ! $n ) {
					continue;
				}
				$out[] = array(
					'group' => $g['label'],
					'name'  => $name,
					'share' => $total ? $n / $total : 0,
					'vis'   => $a['vis'] + $b['vis'],
					'cmp'   => self::compare( $a, $b ),
				);
			}
		}
		return $out;
	}

	/** Phone taps, form starts, scroll, bounce and engaged time for original vs leader. */
	private static function secondary( array $rows, $pos, $vs ) {
		$sides = array( 0 => array(), 1 => array() );
		foreach ( $rows as $r ) {
			$k = $r['parts'][ $pos ];
			if ( 0 === $k ) {
				$sides[0][] = $r;
			} elseif ( $vs === $k ) {
				$sides[1][] = $r;
			}
		}
		$out = array();
		foreach ( $sides as $i => $list ) {
			$n      = count( $list );
			$sum    = array( 'tel' => 0, 'start' => 0, 'scroll' => 0, 'bounce' => 0, 'engaged' => 0, 'conv' => 0 );
			foreach ( $list as $r ) {
				$sum['tel']     += (int) $r['tel'];
				$sum['start']   += (int) $r['form_started'];
				$sum['scroll']  += (int) $r['scrolled'];
				$sum['engaged'] += (int) $r['engaged'];
				$sum['conv']    += $r['cts'] ? 1 : 0;
				$sum['bounce']  += ( (int) $r['views'] <= 1 && (int) $r['engaged'] < 10 && ! $r['cts'] ) ? 1 : 0;
			}
			$out[ $i ] = array(
				'n'          => $n,
				'tel'        => $n ? $sum['tel'] / $n : 0,
				'start'      => $n ? $sum['start'] / $n : 0,
				'completion' => $sum['start'] ? min( 1, $sum['conv'] / $sum['start'] ) : 0,
				'scroll'     => $n ? $sum['scroll'] / $n : 0,
				'bounce'     => $n ? $sum['bounce'] / $n : 0,
				'engaged'    => $n ? $sum['engaged'] / $n : 0,
				'conv'       => $n ? $sum['conv'] / $n : 0,
			);
		}
		return $out;
	}

	/** Every combination's visitors and rate. Context only. */
	private static function combos( array $exp, array $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			$c = $r['combo'];
			if ( ! isset( $out[ $c ] ) ) {
				$out[ $c ] = array( 'combo' => $c, 'vis' => 0, 'conv' => 0 );
			}
			$out[ $c ]['vis']++;
			$out[ $c ]['conv'] += $r['cts'] ? 1 : 0;
		}
		foreach ( $out as $c => $v ) {
			$out[ $c ]['rate'] = $v['vis'] ? $v['conv'] / $v['vis'] : 0;
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Do two slots work together? First and last two-option slots, 2×2.
	 * Compares the both-changed cell with what each change alone predicts.
	 */
	private static function interaction( array $exp, array $rows, array $slots ) {
		$two = array_values(
			array_filter(
				$slots,
				function ( $s ) {
					return count( $s['options'] ) === 2 && in_array( $s['state'], array( 'running', 'winner' ), true );
				}
			)
		);
		if ( count( $two ) < 2 ) {
			return null;
		}
		$x    = $two[0];
		$y    = $two[ count( $two ) - 1 ];
		$grid = array( array( array( 0, 0 ), array( 0, 0 ) ), array( array( 0, 0 ), array( 0, 0 ) ) );
		foreach ( $rows as $r ) {
			$i = isset( $r['parts'][ $x['pos'] ] ) ? $r['parts'][ $x['pos'] ] : null;
			$j = isset( $r['parts'][ $y['pos'] ] ) ? $r['parts'][ $y['pos'] ] : null;
			if ( null === $i || null === $j || $i > 1 || $j > 1 ) {
				continue;
			}
			$grid[ $i ][ $j ][0]++;
			$grid[ $i ][ $j ][1] += $r['cts'] ? 1 : 0;
		}
		$rate = function ( $c ) {
			return $c[0] ? $c[1] / $c[0] : 0;
		};
		$r00 = $rate( $grid[0][0] );
		$out = array(
			'x'     => $x['slot']['label'],
			'y'     => $y['slot']['label'],
			'grid'  => $grid,
			'rates' => array( array( $r00, $rate( $grid[0][1] ) ), array( $rate( $grid[1][0] ), $rate( $grid[1][1] ) ) ),
			'note'  => '',
		);
		if ( $r00 > 0 && $grid[1][1][0] >= 30 ) {
			$expected = ( $rate( $grid[1][0] ) / $r00 ) * ( $rate( $grid[0][1] ) / $r00 );
			$observed = $rate( $grid[1][1] ) / $r00;
			$gap      = $expected > 0 ? ( $observed / $expected - 1 ) * 100 : 0;
			$out['note'] = sprintf(
				/* translators: 1: observed, 2: expected, 3: gap */
				__( 'Together they give %1$s. Each change on its own would predict %2$s. The gap of %3$s is %4$s.', 'le-experiments' ),
				le_x_signed( ( $observed - 1 ) * 100 ),
				le_x_signed( ( $expected - 1 ) * 100 ),
				le_x_signed( $gap ),
				abs( $gap ) < 15 ? __( 'within normal noise, so there’s no sign of a clash', 'le-experiments' ) : __( 'large enough to look at: the two changes may be working against (or with) each other', 'le-experiments' )
			);
		} else {
			$out['note'] = __( 'Not enough visitors have seen both changes together yet to say.', 'le-experiments' );
		}
		return $out;
	}

	/** Plain-English summary, slot by slot, plus anything notable underneath. */
	private static function findings( array $exp, array $slots, array $settings ) {
		$out = array();
		foreach ( $slots as $s ) {
			$c     = $s['cmp'];
			$label = $s['slot']['label'];
			$lead  = isset( $s['options'][ $s['lead'] ] ) ? $s['options'][ $s['lead'] ]['label'] : '';
			switch ( $s['state'] ) {
				case 'draft':
					$out[] = array( 'tone' => 'neutral', 'icon' => '•', 'title' => sprintf( __( '%s: not started', 'le-experiments' ), $label ), 'detail' => __( 'Finish set-up and start the test to collect data.', 'le-experiments' ) );
					break;
				case 'winner':
				case 'applied':
					$out[] = array(
						'tone'   => 'good',
						'icon'   => '✓',
						/* translators: 1: slot, 2: option, 3: uplift */
						'title'  => sprintf( __( '%1$s: %2$s lifted conversions by %3$s', 'le-experiments' ), $label, $lead, le_x_signed( $c['up'] ) ),
						/* translators: 1: low, 2: high, 3: chance */
						'detail' => sprintf( __( 'Likely between %1$s and %2$s, %3$d%% chance it’s better.', 'le-experiments' ), le_x_signed( $c['lo'] ), le_x_signed( $c['hi'] ), round( $c['chance'] ) ) . ' ' . ( 'applied' === $s['state'] ? __( 'Now live on the page.', 'le-experiments' ) : __( 'Passed all checks and ready to apply.', 'le-experiments' ) ),
					);
					break;
				case 'flat':
					$out[] = array(
						'tone'   => 'warn',
						'icon'   => '–',
						'title'  => sprintf( __( '%s: no meaningful difference', 'le-experiments' ), $label ),
						'detail' => $c['ok'] ? sprintf( __( 'The best option was %1$s, but anywhere from %2$s to %3$s fits the data. The original stays.', 'le-experiments' ), le_x_signed( $c['up'] ), le_x_signed( $c['lo'] ), le_x_signed( $c['hi'] ) ) : __( 'Not enough conversions to compare.', 'le-experiments' ),
					);
					break;
				default:
					if ( ! $c['ok'] ) {
						$out[] = array( 'tone' => 'neutral', 'icon' => '…', 'title' => sprintf( __( '%s: collecting data', 'le-experiments' ), $label ), 'detail' => __( 'Each option needs some conversions before they can be compared.', 'le-experiments' ) );
					} elseif ( $s['lead'] > 0 && $c['chance'] >= 80 ) {
						$need = array();
						if ( ! $s['checks']['days'] ) {
							/* translators: %d: days */
							$need[] = sprintf( _n( '%d more day', '%d more days', (int) $settings['min_days'] - $s['days'], 'le-experiments' ), (int) $settings['min_days'] - $s['days'] );
						}
						if ( ! $s['checks']['conv'] ) {
							/* translators: %d: conversions */
							$need[] = sprintf( __( '%d more conversions in its weakest option', 'le-experiments' ), (int) $settings['min_conversions'] - $s['min_conv'] );
						}
						if ( ! $s['checks']['chance'] ) {
							/* translators: %d: percent */
							$need[] = sprintf( __( 'a %d%% chance to be called', 'le-experiments' ), (int) $settings['chance'] );
						}
						$out[] = array(
							'tone'   => 'info',
							'icon'   => '↗',
							'title'  => sprintf( __( '%1$s: %2$s is ahead by %3$s', 'le-experiments' ), $label, $lead, le_x_signed( $c['up'] ) ),
							'detail' => sprintf( __( '%d%% chance it’s better so far.', 'le-experiments' ), round( $c['chance'] ) ) . ( $need ? ' ' . sprintf( __( 'Needs %s.', 'le-experiments' ), implode( __( ' and ', 'le-experiments' ), $need ) ) : '' ),
						);
					} elseif ( $s['lead'] > 0 && $c['chance'] >= 65 ) {
						$out[] = array(
							'tone'   => 'neutral',
							'icon'   => '~',
							'title'  => sprintf( __( '%1$s: %2$s is leaning ahead (%3$s)', 'le-experiments' ), $label, $lead, le_x_signed( $c['up'] ) ),
							'detail' => sprintf( __( '%1$d%% chance it’s better. That’s a hint, not a result: the likely range (%2$s to %3$s) still includes no change.', 'le-experiments' ), round( $c['chance'] ), le_x_signed( $c['lo'] ), le_x_signed( $c['hi'] ) ),
						);
					} else {
						$out[] = array(
							'tone'   => 'neutral',
							'icon'   => '~',
							'title'  => sprintf( __( '%s: too close to call', 'le-experiments' ), $label ),
							'detail' => $s['lead'] > 0
								? sprintf( __( '%1$s is %2$s with a %3$d%% chance, barely better than a coin toss.', 'le-experiments' ), $lead, le_x_signed( $c['up'] ), round( $c['chance'] ) )
								: __( 'The original is doing at least as well as the alternatives.', 'le-experiments' ),
						);
					}
			}
		}

		// Notable side effects and segments for slots that are clearly ahead.
		foreach ( $slots as $s ) {
			$c = $s['cmp'];
			if ( ! $c['ok'] || $s['lead'] < 1 || 'flat' === $s['state'] || 'draft' === $s['state'] ) {
				continue;
			}
			$label = $s['slot']['label'];
			$a     = $s['extra'][0];
			$b     = $s['extra'][1];
			// Only when both sides have enough phone taps to mean something.
			if ( $a['tel'] * $a['n'] >= 30 && $b['tel'] * $b['n'] >= 20 && $c['up'] > 0 && $c['chance'] >= 80 ) {
				$tel = ( $b['tel'] / $a['tel'] - 1 ) * 100;
				if ( $tel <= -10 ) {
					$out[] = array(
						'tone'   => 'warn',
						'icon'   => '!',
						'title'  => sprintf( __( '%s: fewer phone taps, more conversions overall', 'le-experiments' ), $label ),
						'detail' => sprintf( __( 'Phone taps %1$s while conversions %2$s. Some people may be using the form instead of calling. Check lead quality in WhatConverts before applying.', 'le-experiments' ), le_x_signed( $tel ), le_x_signed( $c['up'] ) ),
					);
				}
			}
			if ( $c['chance'] >= 90 ) {
				$dev = array();
				$src = null;
				foreach ( $s['segments'] as $seg ) {
					if ( __( 'Device', 'le-experiments' ) === $seg['group'] && $seg['cmp']['ok'] ) {
						$dev[ $seg['name'] ] = $seg;
					}
					if ( __( 'Traffic source', 'le-experiments' ) === $seg['group'] && $seg['cmp']['ok'] && $seg['share'] >= 0.15 && ( ! $src || $seg['cmp']['up'] > $src['cmp']['up'] ) ) {
						$src = $seg;
					}
				}
				$m = __( 'Mobile', 'le-experiments' );
				$d = __( 'Desktop', 'le-experiments' );
				if ( isset( $dev[ $m ], $dev[ $d ] ) && abs( $dev[ $m ]['cmp']['up'] - $dev[ $d ]['cmp']['up'] ) > 15 ) {
					$better = $dev[ $m ]['cmp']['up'] > $dev[ $d ]['cmp']['up'] ? strtolower( $m ) : strtolower( $d );
					$out[]  = array(
						'tone'   => 'info',
						'icon'   => '↗',
						'title'  => sprintf( __( '%1$s works best on %2$s', 'le-experiments' ), $label, $better ),
						'detail' => sprintf( __( 'Mobile %1$s against desktop %2$s. Mobile is %3$s of visitors.', 'le-experiments' ), le_x_signed( $dev[ $m ]['cmp']['up'] ), le_x_signed( $dev[ $d ]['cmp']['up'] ), le_x_pct( $dev[ $m ]['share'], 0 ) ) . ( $src ? ' ' . sprintf( __( 'Strongest traffic source: %1$s (%2$s).', 'le-experiments' ), $src['name'], le_x_signed( $src['cmp']['up'] ) ) : '' ),
					);
				}
			}
		}
		return $out;
	}
}
