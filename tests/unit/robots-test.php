<?php
/**
 * Unit tests for Pegasus Boots multi-network robots.txt and llms.txt canonical guard.
 *
 * @package Xophz_Compass_Pegasus_Boots
 */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );

$GLOBALS['test_options']    = array();
$GLOBALS['test_query_vars'] = array();
$GLOBALS['test_filters']    = array();

function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['test_options'] ) ? $GLOBALS['test_options'][ $key ] : $default;
}

function get_query_var( string $var, $default = '' ) {
	return array_key_exists( $var, $GLOBALS['test_query_vars'] ) ? $GLOBALS['test_query_vars'][ $var ] : $default;
}

function home_url( string $path = '' ): string {
	$base = 'https://www.westwooddiscount.com';
	if ( '' === $path ) {
		return $base . '/';
	}
	return $base . ( 0 === strpos( $path, '/' ) ? $path : '/' . $path );
}

function esc_url_raw( string $url, array $protocols = array( 'http', 'https' ) ): string {
	$scheme = parse_url( $url, PHP_URL_SCHEME );
	if ( ! $scheme || ! in_array( strtolower( $scheme ), $protocols, true ) ) {
		return '';
	}
	return $url;
}

function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}

function apply_filters( string $hook, $value ) {
	if ( isset( $GLOBALS['test_filters'][ $hook ] ) ) {
		return call_user_func( $GLOBALS['test_filters'][ $hook ], $value );
	}
	return $value;
}

function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {}
function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {}
function remove_action( string $hook, $callback, int $priority = 10 ): void {}

function wp_sitemaps_get_server(): object {
	return new class {
		public function sitemaps_enabled(): bool {
			return true;
		}
	};
}

require_once dirname( __DIR__, 2 ) . '/includes/class-pegasus-boots-robots.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-pegasus-boots-llms.php';

$failures = 0;
function assert_true( string $label, bool $condition ): void {
	global $failures;
	if ( ! $condition ) {
		$failures++;
		fwrite( STDERR, "FAIL: {$label}\n" );
		return;
	}
	echo "PASS: {$label}\n";
}

function assert_equals( string $label, $actual, $expected ): void {
	global $failures;
	if ( $actual !== $expected ) {
		$failures++;
		fwrite( STDERR, "FAIL: {$label}\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n" );
		return;
	}
	echo "PASS: {$label}\n";
}

$robots = new Xophz_Compass_Pegasus_Boots_Robots();
$llms   = new Xophz_Compass_Pegasus_Boots_LLMS();

// 1. Auto-appends detected Sitemap: line and preserves AI governance block.
$_SERVER['HTTP_HOST'] = 'www.westwooddiscount.com';
$GLOBALS['test_options']['xophz_pegasus_boots_settings'] = array();
$out1 = $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true );
assert_true( '1a. Includes detected wp-sitemap.xml', strpos( $out1, 'Sitemap: https://www.westwooddiscount.com/wp-sitemap.xml' ) !== false );
assert_true( '1b. Preserves AI governance block', strpos( $out1, '# START Pegasus Boots AI Governance' ) !== false );
assert_true( '1c. Non-public blog returns original output', $robots->filter_robots_txt( "User-agent: *\nDisallow: /\n", false ) === "User-agent: *\nDisallow: /\n" );

// 2. Appends multiple extra sitemaps (relative + absolute) and deduplicates case-insensitively.
$GLOBALS['test_options']['xophz_pegasus_boots_settings'] = array(
	'robots_extra_sitemaps' => array(
		'/news-sitemap.xml',
		'HTTPS://WWW.WESTWOODDISCOUNT.COM/WP-SITEMAP.XML',
		'https://cdn.westwooddiscount.com/video-sitemap.xml',
		"https://bad.example.com/inject\nUser-agent: *",
		'javascript:alert(1)',
	),
);
$existing2 = "User-agent: *\nDisallow: /wp-admin/\n\nSitemap: https://www.westwooddiscount.com/wp-sitemap.xml\n";
$out2      = $robots->filter_robots_txt( $existing2, true );
assert_equals( '2a. Existing Sitemap appears only once', substr_count( strtolower( $out2 ), 'https://www.westwooddiscount.com/wp-sitemap.xml' ), 1 );
assert_true( '2b. Relative extra sitemap resolved to home_url', strpos( $out2, 'Sitemap: https://www.westwooddiscount.com/news-sitemap.xml' ) !== false );
assert_true( '2c. Absolute extra sitemap appended', strpos( $out2, 'Sitemap: https://cdn.westwooddiscount.com/video-sitemap.xml' ) !== false );
assert_true( '2d. Rejects newline injection and javascript scheme', strpos( $out2, 'bad.example.com' ) === false && strpos( $out2, 'javascript:' ) === false );

// 3. Applies robots_custom_rules under User-agent: * BEFORE AI bot groups.
$GLOBALS['test_options']['xophz_pegasus_boots_settings'] = array(
	'robots_custom_rules' => "Disallow: /private-preview/\nAllow: /public-preview/",
);
$out3 = $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true );
$pos_custom = strpos( $out3, "User-agent: *\nDisallow: /private-preview/" );
$pos_ai     = strpos( $out3, '# START Pegasus Boots AI Governance' );
assert_true( '3a. Custom rules wrapped under User-agent: *', $pos_custom !== false );
assert_true( '3b. Custom rules placed before AI governance block', $pos_custom !== false && $pos_ai !== false && $pos_custom < $pos_ai );

// 4. Applies robots_domain_overrides (disallow_all and host-specific sitemaps).
$GLOBALS['test_options']['xophz_pegasus_boots_settings'] = array(
	'robots_domain_overrides' => array(
		'staging.westwooddiscount.com' => array(
			'disallow_all' => true,
		),
		'alt.westwooddiscount.com' => array(
			'disallow_all' => false,
			'custom_rules' => "Disallow: /promo-internal/",
			'sitemaps'     => array( 'https://alt.westwooddiscount.com/alt-sitemap.xml' ),
		),
	),
);
$_SERVER['HTTP_HOST'] = 'staging.westwooddiscount.com:443';
$out4_staging = $robots->filter_robots_txt( "User-agent: *\nAllow: /\n", true );
assert_equals( '4a. Host override disallow_all blocks entire host', $out4_staging, "User-agent: *\nDisallow: /\n" );

$_SERVER['HTTP_HOST'] = 'alt.westwooddiscount.com';
$out4_alt = $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true );
assert_true( '4b. Host override applies host-specific sitemap', strpos( $out4_alt, 'Sitemap: https://alt.westwooddiscount.com/alt-sitemap.xml' ) !== false );
assert_true( '4c. Host override does not emit default wp-sitemap.xml', strpos( $out4_alt, 'wp-sitemap.xml' ) === false );
assert_true( '4d. Host override includes host custom rule', strpos( $out4_alt, 'Disallow: /promo-internal/' ) !== false );

$_SERVER['HTTP_HOST'] = 'www.westwooddiscount.com';
$out4_primary = $robots->filter_robots_txt( "User-agent: *\nDisallow: /wp-admin/\n", true );
assert_true( '4e. Primary host keeps default sitemap and ignores alt sitemap', strpos( $out4_primary, 'wp-sitemap.xml' ) !== false && strpos( $out4_primary, 'alt-sitemap.xml' ) === false );

// 5. llms.txt canonical redirect prevention.
$GLOBALS['test_query_vars'] = array();
assert_equals( '5a. Normal request keeps redirect_url', $llms->prevent_canonical_redirect( 'https://www.westwooddiscount.com/about/', 'https://www.westwooddiscount.com/about' ), 'https://www.westwooddiscount.com/about/' );

$GLOBALS['test_query_vars'] = array( 'pegasus_boots_llms' => '1' );
assert_equals( '5b. llms.txt cancels canonical redirect', $llms->prevent_canonical_redirect( 'https://www.westwooddiscount.com/llms.txt/', 'https://www.westwooddiscount.com/llms.txt' ), false );

$GLOBALS['test_query_vars'] = array( 'pegasus_boots_llms_full' => '1' );
assert_equals( '5c. llms-full.txt cancels canonical redirect', $llms->prevent_canonical_redirect( 'https://www.westwooddiscount.com/llms-full.txt/', 'https://www.westwooddiscount.com/llms-full.txt' ), false );

exit( $failures > 0 ? 1 : 0 );
