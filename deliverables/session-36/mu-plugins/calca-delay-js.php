<?php
/**
 * Plugin Name: CalcaTools — Delay Third-Party JS (performance)
 * Description: Defers heavy third-party scripts (Google Tag Manager, GA4/Site Kit
 *              gtag, AdSense, Ahrefs) until the first real user interaction (or a
 *              safety timeout). Cuts mobile Total Blocking Time dramatically while
 *              keeping analytics + ads fully functional for engaged users. Search
 *              engines and ad crawlers (Googlebot / Mediapartners-Google / AdsBot /
 *              Bingbot) are served the scripts immediately (no delay) so indexing
 *              and ad rendering are never affected. Bypass with ?nodelayjs=1.
 * Author: CalcaTools
 * Version: 1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Should this request be delay-optimised? */
function calca_delayjs_active() {
	if ( is_admin() ) { return false; }
	if ( isset( $_GET['nodelayjs'] ) ) { return false; }
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) { return false; }
	if ( function_exists( 'is_feed' ) && is_feed() ) { return false; }
	if ( function_exists( 'is_embed' ) && is_embed() ) { return false; }
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) { return false; }
	if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) { return false; }
	if ( defined( 'DOING_CRON' ) && DOING_CRON ) { return false; }
	// Serve crawlers & ad bots the scripts immediately (indexing + ad rendering).
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';
	if ( $ua && preg_match( '/(Googlebot|Mediapartners-Google|AdsBot-Google|APIs-Google|Storebot-Google|bingbot|BingPreview|Slurp|DuckDuckBot|Baiduspider|YandexBot|facebookexternalhit|ia_archiver)/i', $ua ) ) {
		return false;
	}
	return true;
}

add_action( 'template_redirect', function () {
	if ( ! calca_delayjs_active() ) { return; }
	ob_start( 'calca_delayjs_rewrite' );
}, 1 );

/**
 * Rewrite the buffered HTML: convert targeted third-party scripts into inert
 * placeholders and append a small loader that re-activates them on interaction.
 */
function calca_delayjs_rewrite( $html ) {
	if ( ! is_string( $html ) || strlen( $html ) < 200 ) { return $html; }
	// Only touch full HTML documents.
	if ( stripos( $html, '</body>' ) === false || stripos( $html, '<html' ) === false ) { return $html; }

	try {
		$src_domains = array(
			'googletagmanager.com',
			'googlesyndication.com',
			'google-analytics.com',
			'doubleclick.net',
			'adtrafficquality.google',
			'analytics.ahrefs.com',
		);
		$inline_markers = array( "gtm.start", "gtag(", "adsbygoogle", "googletagmanager", "google-analytics" );
		$count = 0;

		// 1) External scripts with a src on a delayed domain.
		$html = preg_replace_callback(
			'#<script\b([^>]*?)\ssrc=(["\'])(.*?)\2([^>]*?)>\s*</script>#is',
			function ( $m ) use ( $src_domains, &$count ) {
				$src = $m[3];
				foreach ( $src_domains as $d ) {
					if ( stripos( $src, $d ) !== false ) {
						$attrs = preg_replace( '#\stype=(["\']).*?\1#i', '', $m[1] . $m[4] );
						$attrs = preg_replace( '#\ssrc=(["\']).*?\1#i', '', $attrs );
						$count++;
						return '<script type="calcadelay/js" data-cdsrc="' . esc_attr( $src ) . '"' . $attrs . '></script>';
					}
				}
				return $m[0];
			},
			$html
		);

		// 2) Inline scripts (no src) whose body contains a delay marker.
		$html = preg_replace_callback(
			'#<script\b((?:(?!\ssrc=)[^>])*)>(.*?)</script>#is',
			function ( $m ) use ( $inline_markers, &$count ) {
				$attr = $m[1];
				$body = $m[2];
				// Never touch structured data or already-delayed/loader scripts.
				if ( stripos( $attr, 'application/ld+json' ) !== false ) { return $m[0]; }
				if ( stripos( $attr, 'calcadelay' ) !== false ) { return $m[0]; }
				if ( stripos( $attr, 'type=' ) !== false
					&& stripos( $attr, 'javascript' ) === false ) { return $m[0]; }
				foreach ( $inline_markers as $mk ) {
					if ( stripos( $body, $mk ) !== false ) {
						$attr = preg_replace( '#\stype=(["\']).*?\1#i', '', $attr );
						$count++;
						return '<script type="calcadelay/js"' . $attr . '>' . $body . '</script>';
					}
				}
				return $m[0];
			},
			$html
		);

		if ( $count < 1 ) { return $html; }

		$loader = '<script id="calca-delayjs-loader">'
			. '(function(){var fired=false,'
			. 'ev=["keydown","mousedown","mousemove","wheel","touchstart","touchmove","scroll","click"];'
			. 'function load(){if(fired)return;fired=true;'
			. 'ev.forEach(function(e){window.removeEventListener(e,load,{passive:true})});'
			. 'var q=[].slice.call(document.querySelectorAll(\'script[type="calcadelay/js"]\'));'
			. 'function next(){if(!q.length)return;var o=q.shift(),n=document.createElement("script"),i,a;'
			. 'for(i=0;i<o.attributes.length;i++){a=o.attributes[i];'
			. 'if(a.name==="type")continue;if(a.name==="data-cdsrc"){continue;}n.setAttribute(a.name,a.value);} '
			. 'var s=o.getAttribute("data-cdsrc");'
			. 'if(s){n.src=s;n.onload=n.onerror=next;o.parentNode.replaceChild(n,o);}'
			. 'else{n.text=o.text||o.textContent||"";o.parentNode.replaceChild(n,o);next();}}'
			. 'next();}'
			. 'ev.forEach(function(e){window.addEventListener(e,load,{passive:true})});'
			. 'setTimeout(load,15000);'
			. '})();</script>';

		$html = str_replace( '</body>', $loader . '</body>', $html );
		return $html;
	} catch ( \Throwable $e ) {
		return $html; // never break the page
	}
}
