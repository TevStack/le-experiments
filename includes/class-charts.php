<?php
/**
 * Small server-rendered charts for the results screens: inline SVG and
 * percentage-positioned HTML, so there's no chart library to load.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Charts {

	/** Uplift axis for range bars, in percent. */
	const AXIS = array( -40, 100 );

	public static function axis_pos( $v ) {
		$p = ( $v - self::AXIS[0] ) / ( self::AXIS[1] - self::AXIS[0] ) * 100;
		return max( 0, min( 100, $p ) );
	}

	/** Left / width / dot positions and colour for an uplift range. */
	public static function range( array $cmp ) {
		$l = self::axis_pos( $cmp['lo'] );
		$r = self::axis_pos( $cmp['hi'] );
		return array(
			'left'  => round( $l, 2 ),
			'width' => round( max( 1, $r - $l ), 2 ),
			'dot'   => round( self::axis_pos( $cmp['up'] ), 2 ),
			'zero'  => round( self::axis_pos( 0 ), 2 ),
			'cls'   => $cmp['lo'] > 0 ? 'is-good' : ( $cmp['hi'] < 0 ? 'is-bad' : 'is-open' ),
		);
	}

	/** Range bar markup. */
	public static function range_bar( array $cmp, $size = '' ) {
		if ( empty( $cmp['ok'] ) ) {
			return '<span class="lex-muted">–</span>';
		}
		$r = self::range( $cmp );
		return sprintf(
			'<div class="lex-range %6$s" role="img" aria-label="%7$s"><span class="lex-range__track"></span><span class="lex-range__zero" style="left:%1$s%%"></span><span class="lex-range__bar %2$s" style="left:%3$s%%;width:%4$s%%"></span><span class="lex-range__dot" style="left:%5$s%%"></span></div>',
			$r['zero'],
			$r['cls'],
			$r['left'],
			$r['width'],
			$r['dot'],
			esc_attr( $size ),
			/* translators: 1: estimate, 2: low, 3: high */
			esc_attr( sprintf( __( 'Uplift %1$s, likely %2$s to %3$s', 'le-experiments' ), le_x_signed( $cmp['up'] ), le_x_signed( $cmp['lo'] ), le_x_signed( $cmp['hi'] ) ) )
		);
	}

	/**
	 * Polyline points for a series, on a W×H box. Nulls are skipped.
	 *
	 * @param array $values numbers or nulls
	 */
	public static function points( array $values, $min, $max, $w = 600, $h = 200 ) {
		$n   = count( $values );
		$pts = array();
		$rng = ( $max - $min ) ? ( $max - $min ) : 1;
		foreach ( $values as $i => $v ) {
			if ( null === $v ) {
				continue;
			}
			$x     = $n > 1 ? $i / ( $n - 1 ) * $w : $w / 2;
			$y     = $h - ( $v - $min ) / $rng * $h;
			$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}
		return implode( ' ', $pts );
	}

	/** Range of a set of rates, padded, ignoring the noisy first two days. */
	public static function rate_bounds( array $series ) {
		$vals = array();
		foreach ( $series as $i => $d ) {
			if ( $i < 2 && count( $series ) > 4 ) {
				continue;
			}
			foreach ( array( 'ra', 'rb' ) as $k ) {
				if ( null !== $d[ $k ] ) {
					$vals[] = $d[ $k ];
				}
			}
		}
		if ( ! $vals ) {
			return array( 0, 0.1 );
		}
		$lo  = min( $vals );
		$hi  = max( $vals );
		$pad = ( $hi - $lo ) * 0.15;
		if ( $pad <= 0 ) {
			$pad = 0.01;
		}
		return array( max( 0, $lo - $pad ), $hi + $pad );
	}
}
