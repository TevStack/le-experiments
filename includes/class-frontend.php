<?php
/**
 * Front end: which version a request shows, and the scripts that assign and
 * count visitors.
 *
 * How it stays cache-safe:
 * - The server never looks at cookies to decide what to show. It renders the
 *   combination named in the ?lex=ID:COMBO query argument, so every
 *   combination is its own cacheable URL, and the clean URL is always the
 *   original page.
 * - A tiny script at the top of <head> gives a consenting visitor a
 *   combination (kept in a cookie) and, if the URL doesn't match it, swaps
 *   the URL with location.replace before anything paints. Other query
 *   arguments (gclid, utm_*) are kept.
 * - Search engines see the clean URL as canonical.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Frontend {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 10, 2 );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'strip_lex' ) );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'strip_lex' ) );
		add_action( 'wp_footer', array( __CLASS__, 'debug_comment' ), 999 );
	}

	/** Does this request ask for a combination? A cheap check, safe to run early. */
	public static function lex_requested() {
		return isset( $_GET['lex'] ) && is_string( $_GET['lex'] ) && preg_match( '/^\d+:\d(?:-\d){0,9}$/', wp_unslash( $_GET['lex'] ) ); // phpcs:ignore WordPress.Security
	}

	/** What happened while this page rendered, for the testing-mode debug comment. */
	private static $trace = array();

	public static function trace( $key, $value ) {
		if ( 'render' === $key ) {
			self::$trace['render'][] = $value;
		} else {
			self::$trace[ $key ] = $value;
		}
	}

	/**
	 * While testing mode is on, every page with an experiment ends with an
	 * HTML comment saying which combination the server rendered and whether
	 * each option was swapped in. The simulator reads it. Nothing in it is
	 * private, and it disappears when testing mode is turned off.
	 */
	public static function debug_comment() {
		if ( ! class_exists( 'LE_X_Testing' ) || ! LE_X_Testing::enabled() || ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		$map     = LE_X_Experiments::running_map();
		$assign  = self::assignment_for( $post_id );
		if ( ! $assign && ! isset( $map[ $post_id ] ) && ! self::lex_requested() ) {
			return;
		}
		$out = array(
			'v'        => LE_X_VERSION,
			'post'     => $post_id,
			'lex'      => self::lex_requested() ? sanitize_text_field( wp_unslash( $_GET['lex'] ) ) : null, // phpcs:ignore WordPress.Security
			'combo'    => $assign ? $assign['combo'] : null,
			'running'  => isset( $map[ $post_id ] ) ? (int) $map[ $post_id ] : null,
			'builder'  => did_action( 'elementor/loaded' ) ? 'elementor ' . ( defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '?' ) : 'elementor not loaded',
			'filter'   => isset( self::$trace['render'] ) ? 'ran' : 'did not run',
			'render'   => isset( self::$trace['render'] ) ? self::$trace['render'] : array(),
			'cache'    => isset( self::$trace['element_cache'] ) ? self::$trace['element_cache'] : 'untouched',
			'rendered' => gmdate( 'c' ),
		);
		echo "\n<!-- le-x-debug " . str_replace( '--', '- -', wp_json_encode( $out ) ) . " -->\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * The experiment and combination this request should render for a post,
	 * from ?lex=ID:COMBO. Logged-in managers can preview any status.
	 *
	 * @return array|null array( 'exp' => array, 'combo' => '1-0-1' )
	 */
	public static function assignment_for( $post_id ) {
		static $memo = array();
		$post_id = (int) $post_id;
		if ( array_key_exists( $post_id, $memo ) ) {
			return $memo[ $post_id ];
		}
		$memo[ $post_id ] = null;

		$lex = isset( $_GET['lex'] ) ? sanitize_text_field( wp_unslash( $_GET['lex'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! preg_match( '/^(\d+):(\d(?:-\d){0,9})$/', $lex, $m ) ) {
			return null;
		}
		$exp = LE_X_Experiments::get( (int) $m[1] );
		if ( ! $exp || (int) $exp['post_id'] !== $post_id ) {
			return null;
		}
		$preview = current_user_can( le_x_capability() ) && in_array( $exp['status'], array( 'draft', 'paused', 'running' ), true );
		if ( 'running' !== $exp['status'] && ! $preview ) {
			return null;
		}
		if ( ! LE_X_Experiments::valid_combo( $exp, $m[2] ) ) {
			return null;
		}
		$memo[ $post_id ] = array( 'exp' => $exp, 'combo' => $m[2] );
		return $memo[ $post_id ];
	}

	/** Visitors who are never tested: managers previewing, and anyone excluded. */
	private static function excluded() {
		if ( le_x_get( 'exclude', 'logged_in' ) && is_user_logged_in() ) {
			return true;
		}
		return false;
	}

	/**
	 * Front-end config: the experiment on this page (if any) and every running
	 * experiment's goal, so goals reached on other pages still count.
	 */
	private static function config() {
		$map = LE_X_Experiments::running_map();
		if ( ! $map ) {
			return null;
		}
		$page = null;
		$all  = array();
		foreach ( $map as $post_id => $id ) {
			$exp = LE_X_Experiments::get( $id );
			if ( ! $exp ) {
				continue;
			}
			$all[] = array(
				'id'    => $exp['id'],
				'shape' => LE_X_Experiments::shape( $exp ),
				'goal'  => array(
					'type'     => $exp['goal']['type'],
					'selector' => (string) $exp['goal']['selector'],
					'url'      => (string) $exp['goal']['url'],
				),
				'slots' => array_map(
					function ( $s ) {
						return $s['label'];
					},
					$exp['slots']
				),
			);
			if ( is_singular() && (int) get_queried_object_id() === (int) $post_id ) {
				$page = count( $all ) - 1;
			}
		}
		if ( ! $all ) {
			return null;
		}
		return array(
			'rest'         => esc_url_raw( rest_url( LE_X_REST::NS . '/e' ) ),
			'consent'      => le_x_get( 'consent', 'mode' ),
			'afterConsent' => le_x_get( 'consent', 'after_consent' ),
			'clarity'      => (bool) le_x_get( 'send', 'clarity' ),
			'ga4'          => (bool) le_x_get( 'send', 'ga4' ),
			'page'         => $page,
			'exps'         => $all,
		);
	}

	public static function head() {
		if ( self::excluded() ) {
			return;
		}
		$config = self::config();
		if ( ! $config ) {
			return;
		}
		wp_print_inline_script_tag(
			'window.leXConfig=' . wp_json_encode( $config ) . ";\n" . self::head_script(),
			array(
				'id'             => 'le-x-head',
				'data-le-ignore' => true, // LE Consent must not block this; it checks consent itself.
			)
		);
	}

	/**
	 * Runs before first paint. Kept small and dependency-free.
	 */
	private static function head_script() {
		return <<<'JS'
(function(){var C=window.leXConfig;if(!C)return;
function ck(n){var m=document.cookie.match(new RegExp('(?:^|; )'+n+'=([^;]*)'));return m?decodeURIComponent(m[1]):null}
function put(n,v,d){document.cookie=n+'='+encodeURIComponent(v)+'; Max-Age='+(d*86400)+'; Path=/; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'')}
function consent(){if(C.consent==='exempt')return true;var L=window.leConsentConfig;if(!L)return false;var raw=ck(L.cookieName||'le_consent');if(!raw)return false;
try{var s=JSON.parse(raw);if(!s||!s.c)return false;if(L.askAgainOnChange&&s.v!==L.version)return false;if(s.t&&(Date.now()/1000-s.t)>L.expiryDays*86400)return false;return s.c.indexOf('analytics')>-1}catch(e){return false}}
function bot(){return !!navigator.webdriver||/bot|crawl|spider|slurp|lighthouse|headless|preview/i.test(navigator.userAgent)}
function norm(c,shape){if(!c)return null;var p=c.split('-');if(p.length!==shape.length)return null;for(var i=0;i<p.length;i++){if(!/^\d$/.test(p[i]))return null;if(shape[i]===1){p[i]='0'}else if(+p[i]>=shape[i]){return null}}return p.join('-')}
C.ck=ck;C.put=put;C.ok=function(){return consent()&&!bot()};
C.vid=function(){var v=ck('le_x_vid');if(!v||!/^[a-f0-9]{16}$/.test(v)){var b=new Uint8Array(8);(window.crypto||window.msCrypto).getRandomValues(b);v=Array.prototype.map.call(b,function(x){return('0'+x.toString(16)).slice(-2)}).join('');put('le_x_vid',v,365)}return v};
C.combo=function(e){var raw=ck('le_x_'+e.id),c=norm(raw,e.shape);if(c&&c!==raw)put('le_x_'+e.id,c,90);return c};
C.assign=function(e){var c=C.combo(e);if(c)return c;c=e.shape.map(function(n){return n>1?Math.floor(Math.random()*n):0}).join('-');put('le_x_'+e.id,c,90);
if(!ck('le_x_first'))put('le_x_first',String(Math.floor(Date.now()/1000)),365);
if(!ck('le_x_src'))put('le_x_src',C.source(),90);C.vid();return ck('le_x_'+e.id)===c?c:null};
C.source=function(){var q=location.search,r=document.referrer,h=location.hostname;
if(/[?&](gclid|gbraid|wbraid|msclkid)=/.test(q)||/[?&]utm_medium=(cpc|ppc|paid)/i.test(q))return 'ads';
if(/[?&]fbclid=/.test(q)||/[?&]utm_source=(facebook|instagram|linkedin|tiktok)/i.test(q))return 'social';
if(/[?&]utm_medium=email/i.test(q))return 'email';
if(!r||r.indexOf(h)>-1)return 'direct';
if(/google\.|bing\.|duckduckgo\.|yahoo\.|ecosia\.|baidu\./i.test(r))return 'organic';
if(/facebook\.|instagram\.|linkedin\.|t\.co|twitter\.|x\.com|tiktok\./i.test(r))return 'social';return 'referral'};
C.go=function(e){var c=C.assign(e);if(!c)return false;var want=e.id+':'+c,u=new URL(location.href);if(u.searchParams.get('lex')===want)return false;
try{var k='le_x_hop',n=+(sessionStorage.getItem(k)||0);if(n>3)return false;sessionStorage.setItem(k,n+1)}catch(x){}
u.searchParams.set('lex',want);location.replace(u.toString());return true};
var e=C.page===null?null:C.exps[C.page];if(!e)return;
if(C.ok()){C.go(e)}else{try{var b=JSON.stringify({e:e.id,t:'n'});if(!(navigator.sendBeacon&&navigator.sendBeacon(C.rest,new Blob([b],{type:'text/plain'}))))fetch(C.rest,{method:'POST',body:b,keepalive:true,credentials:'same-origin',headers:{'Content-Type':'text/plain'}})}catch(x){}
document.addEventListener('le-consent:change',function(){if(!C.ok())return;if(C.afterConsent==='reload'){C.go(e)}else{C.assign(e)}})}
})();
JS;
	}

	public static function enqueue() {
		if ( self::excluded() || ! LE_X_Experiments::running_map() ) {
			return;
		}
		wp_enqueue_script( 'le-x-tracker', LE_X_URL . 'assets/js/tracker.js', array(), LE_X_VERSION, true );
		wp_script_add_data( 'le-x-tracker', 'strategy', 'defer' );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 2 );
	}

	/** LE Consent must leave the tracker alone: it checks consent itself. */
	public static function tag( $html, $handle ) {
		if ( 'le-x-tracker' === $handle && false === strpos( $html, 'data-le-ignore' ) ) {
			$html = str_replace( '<script ', '<script data-le-ignore ', $html );
		}
		return $html;
	}

	/** Combination URLs point search engines at the clean page. */
	public static function canonical( $url, $post ) {
		return self::strip_lex( $url );
	}

	public static function strip_lex( $url ) {
		return is_string( $url ) ? remove_query_arg( 'lex', $url ) : $url;
	}
}
