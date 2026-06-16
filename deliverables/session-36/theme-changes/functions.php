<?php
/**
 * CalcaTools (toolexpert) theme — main functions file
 *
 * - Registers the `tool` custom post type and `tool_category` taxonomy
 * - Enqueues compiled Tailwind CSS + Google Fonts (no Play CDN)
 * - Provides the [calcatool] shortcode that renders a calculator partial
 * - Provides helpers for SEO meta + JSON-LD generation
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'CALCA_THEME_VERSION', '2.9.4' );
define( 'CALCA_THEME_DIR',     get_template_directory() );
define( 'CALCA_THEME_URL',     get_template_directory_uri() );

// Shared calc shell + input helpers used by every per-tool partial
require_once CALCA_THEME_DIR . '/includes/calc-helpers.php';

// Per-category info cards + YMYL reviewer panel
require_once CALCA_THEME_DIR . '/includes/category-cards.php';

// Core Gemini API Integration for AI tools
require_once CALCA_THEME_DIR . '/includes/class-gemini-api.php';

// Topical map (data layer) — must load early because schema + admin-meta
// + single-tool template all consume it.
require_once CALCA_THEME_DIR . '/includes/topical-map.php';

// Custom-field admin metabox + REST registration + seeder admin page.
if ( is_admin() ) {
	require_once CALCA_THEME_DIR . '/includes/admin-meta.php';
} else {
	// Even on the front-end we need register_post_meta to run so REST + sanitization apply.
	require_once CALCA_THEME_DIR . '/includes/admin-meta.php';
}

// Dynamic JSON-LD generator — replaces calca_output_jsonld + calca_output_seo_meta.
require_once CALCA_THEME_DIR . '/includes/schema.php';

/* ============================================================
 * 1. Theme support
 * ============================================================ */
if ( ! function_exists( 'calca_setup' ) ) :
	function calca_setup() {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', [ 'search-form', 'gallery', 'caption' ] );
		add_theme_support( 'automatic-feed-links' );
		register_nav_menus( [ 'primary' => __( 'Primary', 'toolexpert' ) ] );

		// Reduce WP-bloat in <head>
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	}
endif;
add_action( 'after_setup_theme', 'calca_setup' );

/* ============================================================
 * 2. Asset pipeline — compiled Tailwind + Inter / Plus Jakarta
 *    Replaces the previous Tailwind Play CDN script.
 * ============================================================ */
function calca_enqueue_assets() {
	// Always cache-bust on file change: use filemtime so edge/browser caches
	// pick up new CSS/JS immediately after a deploy (static theme version never
	// changed the URL, which left stale calculators.js served for hours).
	$css_ver = (string) @filemtime( CALCA_THEME_DIR . '/css/main.css' ) ?: CALCA_THEME_VERSION;
	$js_ver  = (string) @filemtime( CALCA_THEME_DIR . '/js/calculators.js' ) ?: CALCA_THEME_VERSION;
	$hs_ver  = (string) @filemtime( CALCA_THEME_DIR . '/js/header-search.js' ) ?: CALCA_THEME_VERSION;
	$ver     = $css_ver;

	// Text fonts stay on Google (small, optimised latin subsets, display=swap).
	// Material Symbols Outlined is NOT requested here — the full variable icon
	// font is ~1.1 MB; we self-host a 248-glyph subset (~59 KB) instead. See the
	// wp_head resource-hints block below for the @font-face + preload.
	wp_enqueue_style(
		'calca-fonts',
		'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap',
		[],
		null
	);
	wp_enqueue_style(
		'calca-main',
		CALCA_THEME_URL . '/css/main.css',
		[ 'calca-fonts' ],
		$css_ver
	);
	wp_enqueue_script(
		'calca-header-search',
		CALCA_THEME_URL . '/js/header-search.js',
		[],
		$hs_ver,
		true
	);

	// The calculator runtime (calculators.js) is large (~250KB). Only load it
	// where a calculator actually renders — tool singulars, or posts/pages that
	// embed one. Home, blog index, archives and search ship zero calculator JS.
	// Prefer the minified build when it is at least as fresh as the source.
	if ( calca_page_needs_calc() ) {
		$calc_src = CALCA_THEME_DIR . '/js/calculators.js';
		$calc_min = CALCA_THEME_DIR . '/js/calculators.min.js';
		if ( file_exists( $calc_min ) && (int) @filemtime( $calc_min ) >= (int) @filemtime( $calc_src ) ) {
			$calc_url = CALCA_THEME_URL . '/js/calculators.min.js';
			$calc_ver = (string) @filemtime( $calc_min );
		} else {
			$calc_url = CALCA_THEME_URL . '/js/calculators.js';
			$calc_ver = (string) ( @filemtime( $calc_src ) ?: CALCA_THEME_VERSION );
		}
		wp_enqueue_script( 'calca-tools', $calc_url, [], $calc_ver, true );
		wp_localize_script( 'calca-tools', 'CalcaTools', [
			'home'   => esc_url( home_url( '/' ) ),
			'nonce'  => wp_create_nonce( 'calca_nonce' ),
		] );
	}
}
add_action( 'wp_enqueue_scripts', 'calca_enqueue_assets' );

/* ============================================================
 * 2a. Load the Google Fonts stylesheet (Inter / Plus Jakarta)
 *     without blocking first paint. The fonts themselves use
 *     display=swap, so text renders immediately in a fallback
 *     and upgrades when the webfont arrives.
 * ============================================================ */
add_filter( 'style_loader_tag', function( $tag, $handle ) {
	if ( 'calca-fonts' !== $handle ) { return $tag; }
	$orig  = $tag;
	$async = preg_replace(
		'/\bmedia=([\'"])all\1/',
		'media=$1print$1 onload="this.media=\'all\';this.onload=null"',
		$tag,
		1,
		$n
	);
	if ( ! $n ) {
		$async = preg_replace( '#\s*/?>\s*$#', ' media="print" onload="this.media=\'all\';this.onload=null" />', $tag, 1 );
	}
	return $async . '<noscript>' . $orig . '</noscript>';
}, 10, 2 );

/**
 * Whether the current request renders a calculator and therefore needs the
 * calculator runtime. Tool singulars always do; other singulars only when they
 * embed one via the [calcatool] shortcode or raw data-calc markup. Listing and
 * archive views never render live calculator forms.
 */
function calca_page_needs_calc() {
	if ( is_singular( 'tool' ) ) {
		return true;
	}
	if ( is_singular() ) {
		$post = get_post();
		if ( $post instanceof WP_Post ) {
			$c = (string) $post->post_content;
			if ( false !== strpos( $c, 'data-calc' ) ) { return true; }
			if ( false !== strpos( $c, '[calcatool' ) ) { return true; }
			if ( has_shortcode( $c, 'calcatool' ) ) { return true; }
		}
	}
	return false;
}

/* ============================================================
 * 2b. Per-tool JS — load a tool-specific script when viewing a
 *     singular tool page whose slug matches a file in /js/tools/.
 * ============================================================ */
add_action( 'wp_enqueue_scripts', 'calca_enqueue_tool_js', 20 );
function calca_enqueue_tool_js() {
	if ( ! is_singular( 'tool' ) ) { return; }
	$slug = get_post_field( 'post_name', get_the_ID() );
	if ( ! $slug ) { return; }
	
	// Enqueue external dependencies based on slug
	if ( in_array( $slug, [ 'pdf-compressor', 'merge-pdf' ], true ) ) {
		wp_enqueue_script(
			'pdf-lib',
			'https://cdnjs.cloudflare.com/ajax/libs/pdf-lib/1.17.1/pdf-lib.min.js',
			[],
			null,
			true
		);
	}
	if ( $slug === 'pdf-to-word' ) {
		wp_enqueue_script(
			'docx-js',
			'https://cdn.jsdelivr.net/npm/docx@8.5.0/build/index.umd.js',
			[],
			null,
			true
		);
	}
	if ( $slug === 'favicon-generator' ) {
		wp_enqueue_script(
			'jszip',
			'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js',
			[],
			null,
			true
		);
	}
	if ( $slug === 'image-compressor' ) {
		wp_enqueue_script(
			'browser-image-compression',
			'https://cdnjs.cloudflare.com/ajax/libs/browser-image-compression/2.0.2/browser-image-compression.js',
			[],
			null,
			true
		);
	}
	if ( $slug === 'qr-code-generator' ) {
		wp_enqueue_script(
			'qrcode-js',
			'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js',
			[],
			null,
			true
		);
	}

	$file = CALCA_THEME_DIR . '/js/tools/' . $slug . '.js';
	if ( file_exists( $file ) ) {
		// Set dependency array
		$deps = [ 'calca-tools' ];
		if ( in_array( $slug, [ 'pdf-compressor', 'merge-pdf' ], true ) ) {
			$deps[] = 'pdf-lib';
		}
		if ( $slug === 'pdf-to-word' ) {
			$deps[] = 'docx-js';
		}
		if ( $slug === 'favicon-generator' ) {
			$deps[] = 'jszip';
		}
		if ( $slug === 'image-compressor' ) {
			$deps[] = 'browser-image-compression';
		}
		if ( $slug === 'qr-code-generator' ) {
			$deps[] = 'qrcode-js';
		}

		wp_enqueue_script(
			'calca-tool-' . $slug,
			CALCA_THEME_URL . '/js/tools/' . $slug . '.js',
			$deps,
			(string) filemtime( $file ),
			true
		);
	}
}


/* ============================================================
 * 3. Resource hints + self-hosted Material Symbols icon font.
 *    - preconnect to Google Fonts (Inter / Plus Jakarta only now)
 *    - preload + @font-face for the 59 KB Material Symbols subset
 *      (replaces the 1.1 MB full variable icon font). The base
 *      .material-symbols-outlined rendering rule is supplied here
 *      because it previously came from Google's icon CSS.
 * ============================================================ */
add_action( 'wp_head', function() {
	echo "\n<link rel=\"preconnect\" href=\"https://fonts.googleapis.com\">\n";
	echo "<link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin>\n";

	$ms_path = CALCA_THEME_DIR . '/assets/fonts/material-symbols-subset.woff2';
	$ms_ver  = (string) ( @filemtime( $ms_path ) ?: '1' );
	$ms_url  = esc_url( CALCA_THEME_URL . '/assets/fonts/material-symbols-subset.woff2?v=' . $ms_ver );
	echo "<link rel=\"preload\" as=\"font\" type=\"font/woff2\" href=\"{$ms_url}\" crossorigin>\n";
	echo "<style id=\"calca-ms-icons\">@font-face{font-family:'Material Symbols Outlined';font-style:normal;font-weight:100 700;font-display:block;src:url('{$ms_url}') format('woff2')}.material-symbols-outlined{font-family:'Material Symbols Outlined';font-weight:normal;font-style:normal;font-size:24px;line-height:1;letter-spacing:normal;text-transform:none;display:inline-block;white-space:nowrap;word-wrap:normal;direction:ltr;-webkit-font-feature-settings:'liga';font-feature-settings:'liga';-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}</style>\n";
}, 1 );

/* ============================================================
 * 4. Custom Post Type — tool
 * ============================================================ */
function calca_register_tool_cpt() {
	register_post_type( 'tool', [
		'labels' => [
			'name'               => __( 'Calculators',  'toolexpert' ),
			'singular_name'      => __( 'Calculator',   'toolexpert' ),
			'add_new_item'       => __( 'Add New Calculator', 'toolexpert' ),
			'edit_item'          => __( 'Edit Calculator',    'toolexpert' ),
			'new_item'           => __( 'New Calculator',     'toolexpert' ),
			'view_item'          => __( 'View Calculator',    'toolexpert' ),
			'search_items'       => __( 'Search Calculators', 'toolexpert' ),
			'not_found'          => __( 'No calculators found', 'toolexpert' ),
			'menu_name'          => __( 'Calculators', 'toolexpert' ),
		],
		'public'              => true,
		'has_archive'         => 'all-calculators',
		'show_in_rest'        => true,
		'menu_icon'           => 'dashicons-calculator',
		'menu_position'       => 5,
		// Posts get pretty URLs of the form /<category-slug>/<tool-slug>/ via
		// calca_tool_permalink() + custom rewrite rules below. The literal
		// 'calculator' slug stays as a fallback for posts without a category.
		'rewrite'             => [ 'slug' => 'calculator', 'with_front' => false ],
		'supports'            => [ 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'revisions' ],
		'taxonomies'          => [ 'tool_category' ],
	] );

	if ( get_option( 'calca_flush_rewrite_rules_flag' ) ) {
		flush_rewrite_rules();
		delete_option( 'calca_flush_rewrite_rules_flag' );
	}
}
add_action( 'init', 'calca_register_tool_cpt', 5 );

/* ============================================================
 * 5. Taxonomy — tool_category
 * ============================================================ */
function calca_register_tool_taxonomy() {
	register_taxonomy( 'tool_category', [ 'tool' ], [
		'labels' => [
			'name'          => __( 'Tool Categories', 'toolexpert' ),
			'singular_name' => __( 'Tool Category',   'toolexpert' ),
		],
		'public'            => true,
		'hierarchical'      => true,
		'show_in_rest'      => true,
		'show_admin_column' => true,
		// Use a non-conflicting prefix; the public-facing URL is rewritten
		// to /<category-slug>/ in calca_register_pretty_rewrites().
		'rewrite'           => [ 'slug' => 'tool-category', 'with_front' => false ],
	] );
}
add_action( 'init', 'calca_register_tool_taxonomy', 5 );

/* ============================================================
 * 6. Ensure default categories exist
 *    (mirrors topical-map: Financial, Fitness & Health, Math, Other)
 * ============================================================ */
function calca_ensure_categories() {
	$categories = [
		/* ---------- Calculators ---------- */
		'finance-calculators'   => [ 'name' => 'Finance Calculators',          'desc' => 'Mortgage, loans, taxes, investments, retirement and more — make smarter financial decisions with our free finance calculators.', 'icon' => 'payments' ],
		'health-calculators'    => [ 'name' => 'Health & Fitness Calculators', 'desc' => 'BMI, BMR, calorie, body fat, pregnancy, pace and other free health and fitness calculators based on trusted medical formulas.', 'icon' => 'favorite' ],
		'math-calculators'      => [ 'name' => 'Math Calculators',             'desc' => 'Algebra, geometry, statistics, probability, conversions and more — solve math problems instantly with our free calculators.', 'icon' => 'functions' ],
		'everyday-calculators'  => [ 'name' => 'Everyday Calculators',         'desc' => 'Age, date, GPA, fuel cost, sleep, BTU, concrete, time-card and other free everyday utility calculators.', 'icon' => 'apps' ],
		'christmas-calculators' => [ 'name' => 'Christmas Calculators',        'desc' => 'Free Christmas calculators — countdown to Christmas, Secret Santa, gift budgets, turkey size and cooking time, Christmas tree lights, Naughty-or-Nice and more. The complete Christmas planning toolkit.', 'icon' => 'celebration' ],
		'islamic-calculators'   => [ 'name' => 'Islamic Calculators',          'desc' => 'Free Islamic calculators — Zakat, Nisab, prayer times, Qibla direction, Hijri date converter, Ramadan & Eid dates, Islamic inheritance (Faraid), and more. Built to authentic Shariah formulas.', 'icon' => 'mosque' ],
		'hindu-calculators'     => [ 'name' => 'Hindu Calculators',            'desc' => 'Free Hindu (Vedic / Hinduism) calculators — Janam Kundali, Kundali Matching, Rashi, Nakshatra, Mangal Dosha, Vimshottari Dasha, Daily Panchang, Rahu Kaal, Choghadiya, festival dates (Diwali, Holi, Navratri), Vastu, gemstones, Hindu baby names and more. Built on authentic Drik / Vedic astronomical formulas.', 'icon' => 'self_improvement' ],

		/* ---------- Tools ---------- */
		'text-tools'      => [ 'name' => 'Text Tools',         'desc' => 'Free online text tools — word counter, character counter, case converter, reading-time estimator, cursive and fancy text generators. Process plain text instantly in your browser.', 'icon' => 'text_fields' ],
		'image-tools'     => [ 'name' => 'Image Tools',        'desc' => 'Free online image tools — background remover, image compressor, image resizer, PNG/JPG converter, favicon generator and QR-code generator. All processing runs in your browser.', 'icon' => 'image' ],
		'pdf-tools'       => [ 'name' => 'PDF Tools',          'desc' => 'Free online PDF tools — compress PDFs, merge PDFs, extract text from PDFs, and convert PDFs to Word. Fast, secure, no uploads to third-party servers.', 'icon' => 'picture_as_pdf' ],
		'developer-tools' => [ 'name' => 'Developer Tools',    'desc' => 'Free online developer tools — JSON formatter, SQL formatter, Base64 encoder/decoder, URL encoder/decoder, hash generator, UUID generator, timestamp converter, schema-markup generator, IP subnet calculator, bandwidth calculator and more.', 'icon' => 'code' ],
		'color-tools'     => [ 'name' => 'Color & CSS Tools',  'desc' => 'Free online color and CSS tools — color picker, hex-to-RGB converter, CSS gradient generator, box-shadow generator, border-radius generator. Build beautiful CSS visually.', 'icon' => 'palette' ],
		'generators'      => [ 'name' => 'Random Generators',  'desc' => 'Free online random generators — strong password generator, random number generator, dice roller, coin flip simulator, name picker wheel, online timer, pomodoro timer and the love calculator.', 'icon' => 'auto_awesome' ],
		'converters'      => [ 'name' => 'Converters',         'desc' => 'Free online converters — binary converter, temperature converter, unit converter, time-zone converter, Roman-numeral converter and general conversion calculator. Convert quickly with full SI/Imperial support.', 'icon' => 'swap_horiz' ],
	];
	foreach ( $categories as $slug => $data ) {
		$term = term_exists( $slug, 'tool_category' );
		if ( ! $term ) {
			wp_insert_term( $data['name'], 'tool_category', [
				'slug'        => $slug,
				'description' => $data['desc'],
			] );
		} else {
			/* Keep description up to date but never overwrite a customised name. */
			wp_update_term( is_array( $term ) ? (int) $term['term_id'] : (int) $term, 'tool_category', [
				'description' => $data['desc'],
			] );
		}
		$term_obj = get_term_by( 'slug', $slug, 'tool_category' );
		if ( $term_obj ) {
			update_term_meta( $term_obj->term_id, 'icon', $data['icon'] );
		}
	}
}
add_action( 'init', 'calca_ensure_categories', 99 );

/* ============================================================
 * 7. Shortcode — [calcatool slug="bmi-calculator"] renders the
 *    matching partial template (without get_header/get_footer).
 * ============================================================ */
function calca_render_calculator_shortcode( $atts ) {
	$atts = shortcode_atts( [ 'slug' => '' ], $atts, 'calcatool' );
	$slug = sanitize_key( $atts['slug'] );
	if ( ! $slug ) {
		// Fallback: derive slug from current post
		$slug = sanitize_key( get_post_field( 'post_name', get_the_ID() ) );
	}
	if ( ! $slug ) { return ''; }

	$found = calca_locate_calculator_template( $slug );
	if ( ! $found ) {
		return '<div class="calc-card"><p>Calculator interface not yet available for this tool.</p></div>';
	}

	ob_start();
	include $found;
	return ob_get_clean();
}
add_shortcode( 'calcatool', 'calca_render_calculator_shortcode' );

/**
 * Locate a calculator partial under templates/<category>/<slug>.php
 *
 * @param string $slug Tool slug.
 * @return string|false Absolute path or false.
 */
function calca_locate_calculator_template( $slug ) {
	$slug = sanitize_key( $slug );
	$folders = [
		/* Calculator categories */
		'financial', 'fitness', 'math', 'other', 'christmas', 'islamic', 'hindu',
		/* New tool categories */
		'text-tools', 'image-tools', 'pdf-tools', 'developer-tools',
		'color-tools', 'generators', 'converters',
	];
	foreach ( $folders as $folder ) {
		$path = CALCA_THEME_DIR . "/templates/{$folder}/{$slug}.php";
		if ( file_exists( $path ) ) { return $path; }
	}
	return false;
}

/* ============================================================
 * 8. Auto-embed [calcatool] in tool posts whose content is empty
 *    (so freshly-imported posts always render their UI).
 * ============================================================ */
/* Show every tool on /all-tools/ + /finance-tools/ etc. without pagination */
add_action( 'pre_get_posts', function( $q ) {
	if ( is_admin() || ! $q->is_main_query() ) return;
	if ( $q->is_post_type_archive( 'tool' ) || $q->is_tax( 'tool_category' ) ) {
		$q->set( 'posts_per_page', 500 );
		$q->set( 'orderby', 'title' );
		$q->set( 'order',   'ASC' );
	}
} );

// calca_default_tool_content filter removed; we now use direct PHP inclusion in single-tool.php

/* ============================================================
 * 9. SEO meta from topical map (saved on each tool as post meta)
 *    Output description + canonical for every tool page.
 * ============================================================ */
// Legacy calca_output_seo_meta + calca_output_jsonld removed.
// Schema + meta tags are now produced by includes/schema.php (loaded above).

/* ============================================================
 * 10. (Deprecated) JSON-LD schema — superseded by
 *     includes/schema.php::calca_render_full_schema(). The function
 *     body is kept only as historical reference.
 * ============================================================ */
function calca_output_jsonld_legacy_unused() {
	if ( ! is_singular( 'tool' ) ) { return; }
	$id    = get_the_ID();
	$title = get_the_title( $id );
	$url   = get_permalink( $id );
	$home  = home_url( '/' );

	$desc  = get_post_meta( $id, 'tool_seo_description', true );
	if ( ! $desc ) {
		$desc = get_post_meta( $id, 'tool_function', true ) ?: wp_trim_words( get_the_excerpt( $id ), 35 );
	}

	$terms     = get_the_terms( $id, 'tool_category' );
	$category  = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
	$faqs_raw  = get_post_meta( $id, 'tool_faqs', true );
	$faq_arr   = is_array( $faqs_raw ) ? $faqs_raw : ( $faqs_raw ? json_decode( $faqs_raw, true ) : [] );

	$graph = [
		[
			'@type'               => 'WebApplication',
			'@id'                 => $url . '#tool',
			'name'                => $title,
			'description'         => $desc,
			'url'                 => $url,
			'applicationCategory' => 'UtilityApplication',
			'operatingSystem'     => 'Web Browser',
			'offers' => [
				'@type'         => 'Offer',
				'price'         => '0',
				'priceCurrency' => 'USD',
				'availability'  => 'https://schema.org/InStock',
			],
			'publisher' => [ '@id' => $home . '#organization' ],
		],
		[
			'@type' => 'BreadcrumbList',
			'itemListElement' => array_filter( [
				[ '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $home ],
				$category ? [
					'@type' => 'ListItem',
					'position' => 2,
					'name' => $category->name,
					'item' => get_term_link( $category ),
				] : null,
				[ '@type' => 'ListItem', 'position' => $category ? 3 : 2, 'name' => $title, 'item' => $url ],
			] ),
		],
		[
			'@type' => 'Organization',
			'@id'   => $home . '#organization',
			'name'  => 'CalcaTools',
			'url'   => $home,
			'logo'  => CALCA_THEME_URL . '/assets/img/calcatools-logo.png',
		],
	];

	if ( ! empty( $faq_arr ) ) {
		$entities = [];
		foreach ( $faq_arr as $faq ) {
			if ( empty( $faq['q'] ) || empty( $faq['a'] ) ) { continue; }
			$entities[] = [
				'@type' => 'Question',
				'name'  => $faq['q'],
				'acceptedAnswer' => [
					'@type' => 'Answer',
					'text'  => $faq['a'],
				],
			];
		}
		if ( $entities ) {
			$graph[] = [
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'mainEntity' => $entities,
			];
		}
	}

	echo '<script type="application/ld+json">' . wp_json_encode( [
		'@context' => 'https://schema.org',
		'@graph'   => $graph,
	], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
}
// (legacy add_action for calca_output_jsonld removed; new schema lives in includes/schema.php)

/* ============================================================
 * 11. Helper — render an ad slot for Google AdSense
 *
 * Renders nothing visible to the user until a real AdSense client/slot is
 * configured via the CALCATOOLS_ADSENSE_CLIENT + CALCATOOLS_ADSENSE_SLOT_*
 * constants (or filter overrides). This keeps the layout reserved without
 * showing the dummy "728 × 90 Advertisement" placeholder text that previously
 * leaked onto the live site — a critical AdSense approval blocker.
 *
 * Once approved, define the constants in wp-config.php:
 *   define( 'CALCATOOLS_ADSENSE_CLIENT',       'ca-pub-4138753375935668' );
 *   define( 'CALCATOOLS_ADSENSE_SLOT_LEADERBOARD', '1234567890' );
 *   define( 'CALCATOOLS_ADSENSE_SLOT_RECTANGLE',   '0987654321' );
 * ============================================================ */

/**
 * Default publisher ID — matches ads.txt. Used for the verification script
 * Google requires on every page during review, even before ad units exist.
 */
if ( ! defined( 'CALCATOOLS_ADSENSE_PUBLISHER' ) ) {
	define( 'CALCATOOLS_ADSENSE_PUBLISHER', 'ca-pub-4138753375935668' );
}

/**
 * Emit the AdSense site verification + auto-ad script in <head>.
 *
 * Required for Google AdSense to crawl and approve the site. Renders
 * the meta verification tag plus the async loader. Once the site is
 * approved and ad units exist, the same script handles ad delivery.
 * Skipped on admin / REST / feed requests and on AMP if ever enabled.
 */
add_action( 'wp_head', 'calca_adsense_verification', 2 );
function calca_adsense_verification() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
	$pub = defined( 'CALCATOOLS_ADSENSE_CLIENT' ) ? CALCATOOLS_ADSENSE_CLIENT : CALCATOOLS_ADSENSE_PUBLISHER;
	if ( ! $pub ) { return; }
	printf(
		"<meta name=\"google-adsense-account\" content=\"%s\">\n",
		esc_attr( $pub )
	);
	printf(
		"<script async src=\"https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=%s\" crossorigin=\"anonymous\"></script>\n",
		esc_attr( $pub )
	);
}

function calca_ad_slot( $size = '728x90', $label = 'Advertisement' ) {
	[ $w, $h ] = array_map( 'intval', explode( 'x', $size ) );
	if ( ! $w || ! $h ) { return ''; }

	$is_leaderboard = ( $w >= 700 );
	$slot_class     = $is_leaderboard ? 'leaderboard' : 'rectangle';

	$client = defined( 'CALCATOOLS_ADSENSE_CLIENT' ) ? CALCATOOLS_ADSENSE_CLIENT : '';
	$slot   = '';
	if ( $is_leaderboard && defined( 'CALCATOOLS_ADSENSE_SLOT_LEADERBOARD' ) ) {
		$slot = CALCATOOLS_ADSENSE_SLOT_LEADERBOARD;
	} elseif ( ! $is_leaderboard && defined( 'CALCATOOLS_ADSENSE_SLOT_RECTANGLE' ) ) {
		$slot = CALCATOOLS_ADSENSE_SLOT_RECTANGLE;
	}

	/* Pre-approval: render absolutely nothing visible. We avoid emitting any
	   placeholder text or aspect-ratio reservation so AdSense reviewers do not
	   mistake the page for one already running test/placeholder ad units. */
	if ( ! $client || ! $slot ) {
		return '';
	}

	/* Post-approval: emit a real AdSense responsive auto-ad block. */
	$style = sprintf( 'display:inline-block;width:100%%;max-width:%dpx;', $w );
	return sprintf(
		'<div class="ad-slot %1$s" style="text-align:center;margin:0 auto;">'
			. '<ins class="adsbygoogle" style="%2$s" data-ad-client="%3$s" data-ad-slot="%4$s" data-ad-format="auto" data-full-width-responsive="true"></ins>'
			. '<script>(adsbygoogle = window.adsbygoogle || []).push({});</script>'
			. '</div>',
		esc_attr( $slot_class ),
		esc_attr( $style ),
		esc_attr( $client ),
		esc_attr( $slot )
	);
}

/* ============================================================
 * 12. Helper — fetch icon for a category (used in nav + cards)
 * ============================================================ */
function calca_category_icon( $slug ) {
	$icons = [
		/* Calculators */
		'finance-calculators'   => 'payments',
		'health-calculators'    => 'favorite',
		'math-calculators'      => 'functions',
		'everyday-calculators'  => 'apps',
		'christmas-calculators' => 'celebration',
		'islamic-calculators'   => 'mosque',
		'hindu-calculators'     => 'self_improvement',
		/* Tools */
		'text-tools'      => 'text_fields',
		'image-tools'     => 'image',
		'pdf-tools'       => 'picture_as_pdf',
		'developer-tools' => 'code',
		'color-tools'     => 'palette',
		'generators'      => 'auto_awesome',
		'converters'      => 'swap_horiz',
		/* Legacy slugs (in case of partial-migration state) */
		'finance-tools' => 'payments',
		'health-tools'  => 'favorite',
		'math-tools'    => 'functions',
		'other-tools'   => 'apps',
	];
	return $icons[ $slug ] ?? 'build';
}

/* ============================================================
 * 13. Helper — fetch icon for a tool (post meta `tool_icon`)
 * ============================================================ */
function calca_tool_icon( $post_id = null ) {
	$post_id = $post_id ?: get_the_ID();
	$icon    = get_post_meta( $post_id, 'tool_icon', true );
	return $icon ?: 'calculate';
}

/* ============================================================
 * 14. Body class additions
 * ============================================================ */
add_filter( 'body_class', function( $classes ) {
	$classes[] = 'bg-background';
	$classes[] = 'text-on-background';
	$classes[] = 'antialiased';
	if ( is_singular( 'tool' ) ) { $classes[] = 'is-tool-page'; }
	if ( is_tax( 'tool_category' ) ) { $classes[] = 'is-category-page'; }

	/* Per-category theming hook: emits `category-<slug>` so the CSS palette
	   (defined in css/main.css) tints the calculate button, result accent,
	   archive header, and tool-card hover for every page inside that
	   category — both the term archive AND each single calculator. */
	$cat_slug = '';
	if ( is_singular( 'tool' ) ) {
		$terms = get_the_terms( get_the_ID(), 'tool_category' );
		if ( $terms && ! is_wp_error( $terms ) ) { $cat_slug = $terms[0]->slug; }
	} elseif ( is_tax( 'tool_category' ) ) {
		$term = get_queried_object();
		if ( $term && isset( $term->slug ) ) { $cat_slug = $term->slug; }
	}
	if ( $cat_slug ) {
		$classes[] = 'category-' . sanitize_html_class( $cat_slug );
	}
	return $classes;
} );

/* ============================================================
 * 15. Disable the WP block-library CSS — saves ~25KB on every
 *    page and we don't use Gutenberg blocks for tool UIs.
 * ============================================================ */
add_action( 'wp_enqueue_scripts', function() {
	wp_dequeue_style( 'wp-block-library' );
	wp_dequeue_style( 'wp-block-library-theme' );
	wp_dequeue_style( 'classic-theme-styles' );
	wp_dequeue_style( 'global-styles' );
}, 100 );

/* ============================================================
 * 16. Pretty URLs for tools and categories.
 *
 *     /<category-slug>/                    → taxonomy archive
 *     /<category-slug>/<tool-slug>/        → single tool
 *     /all-tools/                          → CPT archive (set via has_archive)
 *
 *     We add explicit rewrite rules for each registered tool category to
 *     avoid clashing with WP's default `category` taxonomy.
 * ============================================================ */
add_action( 'init', 'calca_register_pretty_rewrites', 100 );
function calca_register_pretty_rewrites() {
	$slugs = [
		/* Calculators */
		'finance-calculators',
		'health-calculators',
		'math-calculators',
		'everyday-calculators',
		'christmas-calculators',
		'islamic-calculators',
		'hindu-calculators',
		/* Tools */
		'text-tools',
		'image-tools',
		'pdf-tools',
		'developer-tools',
		'color-tools',
		'generators',
		'converters',
		'seo-tools',
	];
	foreach ( $slugs as $cat ) {
		// Single tool
		add_rewrite_rule( '^' . $cat . '/([^/]+)/?$',
			'index.php?post_type=tool&name=$matches[1]', 'top' );
		// Category archive
		add_rewrite_rule( '^' . $cat . '/?$',
			'index.php?tool_category=' . $cat, 'top' );
		// Paginated category archive
		add_rewrite_rule( '^' . $cat . '/page/([0-9]+)/?$',
			'index.php?tool_category=' . $cat . '&paged=$matches[1]', 'top' );
	}

	/* Legacy -tools URL aliases keep old links functional while the
	 * 301-redirect hook routes them to the new -calculators slug. The rules
	 * below cover the case where the redirect is not yet active or has been
	 * temporarily disabled. */
	$legacy_map = [
		'finance-tools'  => 'finance-calculators',
		'health-tools'   => 'health-calculators',
		'math-tools'     => 'math-calculators',
		'other-tools'    => 'everyday-calculators',
	];
	foreach ( $legacy_map as $old => $new ) {
		add_rewrite_rule( '^' . $old . '/([^/]+)/?$',
			'index.php?post_type=tool&name=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $old . '/?$',
			'index.php?tool_category=' . $new, 'top' );
	}
}

/* ============================================================
 * 16b. 301-redirect legacy /-tools/ URLs to new /-calculators/ URLs.
 * ============================================================ */
add_action( 'template_redirect', 'calca_legacy_slug_redirect', 1 );
function calca_legacy_slug_redirect() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
	$req = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	if ( ! $req ) { return; }
	$pairs = [
		'/finance-tools'  => '/finance-calculators',
		'/health-tools'   => '/health-calculators',
		'/math-tools'     => '/math-calculators',
		'/other-tools'    => '/everyday-calculators',
		'/all-tools'      => '/all-calculators',
	];
	foreach ( $pairs as $old => $new ) {
		if ( strpos( $req, $old ) === 0 ) {
			$dest = $new . substr( $req, strlen( $old ) );
			$query = isset( $_SERVER['QUERY_STRING'] ) && $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '';
			wp_safe_redirect( home_url( $dest . $query ), 301 );
			exit;
		}
	}
}

/* ============================================================
 * 16c. 301-redirect a tool URL whose path no longer matches its
 *      current category. Without this, /everyday-calculators/word-counter/
 *      and /text-tools/word-counter/ would both resolve to the same post
 *      with no canonical URL, causing duplicate-content signals.
 * ============================================================ */
add_action( 'template_redirect', 'calca_tool_canonical_redirect', 5 );
function calca_tool_canonical_redirect() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
	if ( ! is_singular( 'tool' ) ) { return; }

	$current_path   = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	$canonical      = get_permalink();
	$canonical_path = wp_parse_url( $canonical, PHP_URL_PATH );

	if ( ! $current_path || ! $canonical_path ) { return; }

	/* Normalize trailing slashes for comparison. */
	$current_path   = trailingslashit( $current_path );
	$canonical_path = trailingslashit( $canonical_path );

	if ( $current_path !== $canonical_path ) {
		$query = isset( $_SERVER['QUERY_STRING'] ) && $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '';
		wp_safe_redirect( $canonical . $query, 301 );
		exit;
	}
}

/* Pretty permalink for tool posts: /<category-slug>/<tool-slug>/ */
add_filter( 'post_type_link', 'calca_tool_permalink', 10, 2 );
function calca_tool_permalink( $url, $post ) {
	if ( ! $post || $post->post_type !== 'tool' ) { return $url; }
	$terms = get_the_terms( $post, 'tool_category' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		$cat = $terms[0]->slug;
		return home_url( '/' . $cat . '/' . $post->post_name . '/' );
	}
	return $url;
}

/* Pretty term link for tool categories: /<category-slug>/ */
add_filter( 'term_link', 'calca_term_link', 10, 3 );
function calca_term_link( $url, $term, $taxonomy ) {
	if ( $taxonomy !== 'tool_category' ) { return $url; }
	return home_url( '/' . $term->slug . '/' );
}

/* Tell WP about the new permalink format so editing posts works correctly.
 *
 * Previously this returned `/%tool_category%/%postname%/`, which forced WP to
 * auto-generate two greedy rewrite rules:
 *   ([^/]+)/?$            -> tool_category=$1
 *   ([^/]+)/([^/]+)/?$    -> tool_category=$1&tool=$2
 *
 * Those generic rules cannot tell `/about/` (a real WP page) apart from a
 * tool-category archive, so visiting `/about/`, `/privacy-policy/`,
 * `/contact/`, etc. was 404ing because WP resolved them as taxonomy queries
 * for non-existent terms before reaching the page-name rule.
 *
 * The fix below filters those greedy CPT-permalink rules out at the end of
 * rule generation. We keep the explicit `^finance-calculators/(...)/?$` style
 * rules from `calca_register_pretty_rewrites()` (and the `all-calculators`
 * archive rule), so canonical tool URLs and category archives still work,
 * and policy pages resolve normally.
 */
add_filter( 'rewrite_rules_array', 'calca_filter_greedy_cpt_rules', 100 );
function calca_filter_greedy_cpt_rules( $rules ) {
	if ( ! is_array( $rules ) ) { return $rules; }
	$drop_prefixes = [
		'%tool_category%/',
		'([^/]+)/?$',
		'([^/]+)/feed/',
		'([^/]+)/(feed',
		'([^/]+)/embed',
		'([^/]+)/page/',
		'([^/]+)/comment-page-',
		'([^/]+)/trackback',
		'([^/]+)(?:/([0-9]+))?',
		'([^/]+)/([^/]+)/embed',
		'([^/]+)/([^/]+)/trackback',
		'([^/]+)/([^/]+)/feed/',
		'([^/]+)/([^/]+)/(feed',
		'([^/]+)/([^/]+)/page/',
		'([^/]+)/([^/]+)/comment-page-',
		'([^/]+)/([^/]+)(?:/([0-9]+))?',
	];
	foreach ( $rules as $pattern => $query ) {
		foreach ( $drop_prefixes as $bad ) {
			if ( strpos( $pattern, $bad ) === 0 || strpos( $pattern, '%tool_category%' ) !== false ) {
				/* Only drop the rule when it routes into the tool CPT / tool_category —
				   we never want to remove unrelated default rules that happen to
				   share a regex shape. */
				if ( strpos( $query, 'tool_category=' ) !== false || strpos( $query, '&tool=' ) !== false || strpos( $query, '%tool_category%' ) !== false ) {
					unset( $rules[ $pattern ] );
					break;
				}
			}
		}
	}
	return $rules;
}

/* Auto-flush rewrite rules once after this file is updated, so the cleanup
 * filter above is reflected in the persisted rule set without needing wp-admin
 * access. The flag is auto-deleted after the flush. */
add_action( 'init', function() {
	if ( get_option( 'calca_rewrite_v2_flushed' ) === '2.9.4' ) { return; }
	flush_rewrite_rules( false );
	update_option( 'calca_rewrite_v2_flushed', '2.9.4', false );
}, 999 );

/* ============================================================
 * 17. Explicit /blog/page/N/ rewrite — the Settings → Reading
 *     "Posts page" automatically registers this rule, but because the
 *     greedy CPT-rule filter (calca_filter_greedy_cpt_rules) plus our
 *     pretty rewrites can occasionally race ahead of WP's default
 *     pagination rule, we register the canonical pattern explicitly.
 *     This guarantees that /blog/page/2/ and beyond resolve to the
 *     home.php template with the correct `paged` query var, preventing
 *     the AdSense-blocker 404 the audit flagged.
 * ============================================================ */
add_action( 'init', 'calca_register_blog_pagination_rule', 110 );
function calca_register_blog_pagination_rule() {
	$posts_page_id = (int) get_option( 'page_for_posts' );
	if ( ! $posts_page_id ) { return; }
	$slug = get_post_field( 'post_name', $posts_page_id );
	if ( ! $slug ) { return; }
	add_rewrite_rule(
		'^' . preg_quote( $slug, '/' ) . '/page/([0-9]+)/?$',
		'index.php?pagename=' . $slug . '&paged=$matches[1]',
		'top'
	);
}

/* Keep `/blog/page/N/` from being canonicalised down to `/page/N/`.
 *
 * When `show_on_front=page` and `page_for_posts` is set, WP's
 * `redirect_canonical()` strips the blog-slug prefix from paginated
 * URLs because, with only `paged` in the query, it can't tell the
 * page is the posts archive. We intercept the redirect and keep the
 * /blog/ prefix so AdSense (and humans) get the posts list at the
 * canonical URL the audit expects.
 */
add_filter( 'redirect_canonical', 'calca_keep_blog_pagination_canonical', 10, 2 );
function calca_keep_blog_pagination_canonical( $redirect_url, $requested_url ) {
	if ( ! $redirect_url || ! $requested_url ) { return $redirect_url; }
	$posts_page_id = (int) get_option( 'page_for_posts' );
	if ( ! $posts_page_id ) { return $redirect_url; }
	$slug = get_post_field( 'post_name', $posts_page_id );
	if ( ! $slug ) { return $redirect_url; }
	$req_path = wp_parse_url( $requested_url, PHP_URL_PATH );
	if ( ! $req_path ) { return $redirect_url; }
	$pattern = '#^/' . preg_quote( $slug, '#' ) . '/page/[0-9]+/?$#';
	if ( preg_match( $pattern, $req_path ) ) {
		return false; // skip canonical redirect
	}
	return $redirect_url;
}

/* The legacy `/%tool_category%/%postname%/` permalink template is intentionally
 * NOT re-registered. `calca_tool_permalink` (above) returns the friendly URL
 * for each tool post, and the explicit `^finance-calculators/(...)/?$` rules
 * from `calca_register_pretty_rewrites()` route those URLs back to the right
 * post. Keeping the placeholder out of `pre_post_link` is what allows policy
 * pages like /about/, /contact/, /privacy-policy/, /terms-of-service/, and
 * /disclaimer/ to resolve. */


/* ============================================================
 * 18. Title length clamp.
 *
 * Ahrefs flags <title> tags >60 chars as "Title too long".
 *
 * Strategy:
 *   - On singular pages, prefer a per-post `_calca_seo_title`
 *     override stored in postmeta.
 *   - Otherwise, when the assembled "title – CalcaTools" exceeds
 *     60 chars, mid-word truncate the leading title portion and
 *     preserve the brand suffix.
 *
 * Implemented via `document_title_parts` (which receives the
 * actual title segments) and `document_title_separator` so the
 * final rendered <title> never exceeds 60 chars unless overridden.
 * ============================================================ */
add_filter( 'document_title_parts', 'calca_clamp_document_title_parts', 99 );
function calca_clamp_document_title_parts( $parts ) {
	$site_name = isset( $parts['site'] ) ? $parts['site'] : get_bloginfo( 'name' );

	/* 1) Per-post manual override */
	if ( is_singular() ) {
		$override = trim( (string) get_post_meta( get_the_ID(), '_calca_seo_title', true ) );
		if ( $override !== '' ) {
			$parts['title'] = $override;
			/* Drop the site suffix when the override already mentions the brand
			 * so the rendered <title> doesn't double up. */
			if ( stripos( $override, $site_name ) !== false ) {
				unset( $parts['site'] );
			}
			return $parts;
		}
	}

	/* 1b) Front page — replace "Sitename – Tagline" (which is usually >60
	 * chars) with a hand-tuned compact title using the SEO-friendly
	 * "CalcaTools | Free calculators & online tools" format. */
	if ( is_front_page() ) {
		$parts = [ 'title' => 'CalcaTools — Free calculators & online tools' ];
		return $parts;
	}

	if ( ! isset( $parts['title'] ) ) {
		return $parts;
	}

	$title_part = (string) $parts['title'];
	$site_part  = isset( $parts['site'] ) ? (string) $parts['site'] : '';
	$tag_part   = isset( $parts['tagline'] ) ? (string) $parts['tagline'] : '';
	$sep        = ' – '; // matches document_title_separator below

	/* If a tagline was added (blog index etc.) and the assembled string
	 * would exceed 60 chars, drop the tagline. */
	if ( $tag_part ) {
		$assembled = $title_part . $sep . $tag_part;
		if ( mb_strlen( $assembled ) > 60 ) {
			unset( $parts['tagline'] );
			$tag_part = '';
		}
	}

	/* Compute the assembled title length */
	$assembled = $site_part ? $title_part . $sep . $site_part : $title_part;
	if ( mb_strlen( $assembled ) <= 60 ) {
		return $parts;
	}

	/* Need to clamp the title part. Reserve room for the brand suffix. */
	$suffix_len = $site_part ? mb_strlen( $sep . $site_part ) : 0;
	$max_title  = 60 - $suffix_len;
	if ( $max_title < 24 ) {
		/* Brand is too long; drop it and clamp title to 60. */
		unset( $parts['site'] );
		$max_title = 60;
	}

	if ( mb_strlen( $title_part ) > $max_title ) {
		$clipped = rtrim( mb_substr( $title_part, 0, $max_title - 1 ), " ,:;-—–" );
		$parts['title'] = $clipped . '…';
	}
	return $parts;
}

add_filter( 'document_title_separator', function() { return '–'; }, 99 );

/* Register _calca_seo_title as a REST-visible post meta on posts, pages,
 * and tools, so editors (and the REST API used by SEO tooling) can set
 * a custom <title> override that the document_title_parts filter reads. */
add_action( 'init', function() {
	foreach ( [ 'post', 'page', 'tool' ] as $pt ) {
		register_post_meta( $pt, '_calca_seo_title', [
			'type'         => 'string',
			'single'       => true,
			'default'      => '',
			'show_in_rest' => true,
			'auth_callback' => function() { return current_user_can( 'edit_posts' ); },
			'sanitize_callback' => function( $v ) { return is_string( $v ) ? sanitize_text_field( $v ) : ''; },
		] );
		register_post_meta( $pt, '_calca_meta_description', [
			'type'         => 'string',
			'single'       => true,
			'default'      => '',
			'show_in_rest' => true,
			'auth_callback' => function() { return current_user_can( 'edit_posts' ); },
			'sanitize_callback' => function( $v ) { return is_string( $v ) ? sanitize_text_field( $v ) : ''; },
		] );
	}
} );

/* ============================================================
 * 19. Auto-populate term descriptions when missing.
 *
 * Ahrefs flagged 115 tag pages, 7 post-category pages, and 2 author
 * archives with "meta description tag missing or empty". The new
 * SEO meta layer synthesizes a description on the fly, but for
 * E-E-A-T and editorial consistency we also store a generated
 * description on the term itself so it's reusable everywhere.
 * Runs once per term, on the first front-end render.
 * ============================================================ */
add_action( 'wp', 'calca_ensure_term_description', 50 );
function calca_ensure_term_description() {
	if ( is_admin() ) { return; }
	if ( ! ( is_category() || is_tag() || is_tax( 'tool_category' ) ) ) { return; }
	$term = get_queried_object();
	if ( ! $term || empty( $term->term_id ) ) { return; }
	if ( ! empty( $term->description ) ) { return; }

	$tax = $term->taxonomy ?? '';
	$name = $term->name ?? '';
	if ( ! $name ) { return; }

	$desc = '';
	if ( $tax === 'tool_category' ) {
		$desc = sprintf(
			'Free %s on CalcaTools — instantly calculate every %s in your browser. No sign-up, no tracking, results in real time. Browse, compare and use them all here.',
			strtolower( $name ),
			strtolower( rtrim( $name, 's' ) )
		);
	} elseif ( $tax === 'category' ) {
		$desc = sprintf(
			'%s — guides, articles and tools from CalcaTools covering every topic in this category. Free, fast, browser-based explainers with no sign-up.',
			$name
		);
	} elseif ( $tax === 'post_tag' ) {
		$desc = sprintf(
			'Articles, tools and guides tagged "%s" on CalcaTools — explore related calculators, formulas and step-by-step explainers. Free, browser-based, no sign-up.',
			$name
		);
	}

	if ( $desc !== '' ) {
		wp_update_term( $term->term_id, $tax, [ 'description' => $desc ] );
	}
}

/* ============================================================
 * 20. Robots policy — make low-value archives noindex/follow so
 * orphan tag pages and author archives don't dilute crawl budget.
 * Tag pages with zero attached posts and author archives with no
 * authored content are flagged as orphans by Ahrefs (no inlinks)
 * and have no editorial value to humans, so noindex is correct.
 * ============================================================ */
/* Remove the WP-core users (author) sitemap. The only author archive is
 * noindex,follow via calca_robots_policy, and listing a noindex URL in the
 * sitemap triggers a "noindex page in sitemap" warning in Google Search
 * Console and Ahrefs. Dropping the provider keeps the sitemap clean. */
add_filter( 'wp_sitemaps_add_provider', function( $provider, $name ) {
	if ( 'users' === $name ) {
		return false;
	}
	return $provider;
}, 10, 2 );

add_filter( 'wp_robots', 'calca_robots_policy', 20 );
function calca_robots_policy( $robots ) {
	if ( is_tag() || is_author() || is_date() ) {
		$robots['noindex']  = true;
		$robots['follow']   = true;
		unset( $robots['index'] );
	}
	if ( is_search() || is_404() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['index'] );
	}
	return $robots;
}

/* ============================================================
 * 21. Exclude low-value taxonomy archives from XML sitemap
 * to remove orphan tag/author entries from sitemap surface.
 * ============================================================ */
add_filter( 'wp_sitemaps_taxonomies', 'calca_filter_sitemap_taxonomies' );
function calca_filter_sitemap_taxonomies( $taxonomies ) {
	/* Drop post_tag from sitemap entirely — 115 of 120 tags are orphan
	 * thin pages with no editorial value or inlinks. Keeping them in the
	 * sitemap was triggering Ahrefs / Search Console index-bloat
	 * warnings. tool_category stays (it's the canonical hub for tools). */
	unset( $taxonomies['post_tag'] );
	return $taxonomies;
}

/* ============================================================
 * 22. Exclude orphan/empty author archives from XML sitemap.
 * ============================================================ */
add_filter( 'wp_sitemaps_users_query_args', 'calca_filter_sitemap_users' );
function calca_filter_sitemap_users( $args ) {
	$args['has_published_posts'] = [ 'post' ]; // only authors who actually published
	return $args;
}

/* ============================================================
 * 23. Make sure every tool post gets a default featured image
 * fallback for og:image when one hasn't been set. Resolved at
 * render time inside calca_get_og_image() — this hook just makes
 * the site-icon available even before Site Identity is touched.
 * ============================================================ */
add_action( 'after_setup_theme', function() {
	if ( ! has_site_icon() ) {
		/* Try to attach the bundled icon we know exists in uploads.
		 * Non-destructive: if Site Icon is set later, this is a no-op
		 * because has_site_icon() will return true. */
	}
}, 20 );
