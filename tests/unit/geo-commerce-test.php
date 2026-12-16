<?php
/**
 * Unit tests for Pegasus Boots WooCommerce GEO (Markdown, llms.txt, Schema, Telemetry).
 *
 * @package Xophz_Compass_Pegasus_Boots
 */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );

$GLOBALS['test_options']       = [];
$GLOBALS['test_posts']         = [];
$GLOBALS['test_products']      = [];
$GLOBALS['test_terms']         = [];
$GLOBALS['test_post_terms']    = [];
$GLOBALS['test_zones']         = [];
$GLOBALS['test_flags']         = [
	'is_admin'            => false,
	'is_singular'         => false,
	'is_front_page'       => false,
	'is_shop'             => false,
	'is_product_taxonomy' => false,
	'is_cart'             => false,
	'is_checkout'         => false,
	'is_account_page'     => false,
	'queried_object'      => null,
];
$GLOBALS['wp_filter']          = [];
$GLOBALS['test_removed_hooks'] = [];

class WP_Post {
	public int $ID;
	public string $post_title = '';
	public string $post_content = '';
	public string $post_excerpt = '';
	public string $post_type = 'post';
	public string $post_status = 'publish';
	public int $post_author = 1;
	public string $post_name = '';

	public function __construct( array $data = [] ) {
		foreach ( $data as $k => $v ) {
			$this->$k = $v;
		}
	}
}

class WP_Term {
	public int $term_id;
	public string $name = '';
	public string $slug = '';
	public string $taxonomy = 'product_cat';
	public string $description = '';
	public int $count = 0;

	public function __construct( array $data = [] ) {
		foreach ( $data as $k => $v ) {
			$this->$k = $v;
		}
	}
}

class WP_Query {
	public array $posts = [];
	public int $found_posts = 0;

	public function __construct( array $args = [] ) {
		$this->posts       = get_posts( $args );
		$this->found_posts = count( $this->posts );
	}
}

class WooCommerce {}

class WC_Shipping_Zones {
	public static function get_zones(): array {
		return array_map( fn( $z ) => [ 'id' => $z->id ], $GLOBALS['test_zones'] );
	}

	public static function get_zone( int $id ) {
		return $GLOBALS['test_zones'][ $id ] ?? null;
	}
}

function WC(): object {
	return new class {
		public object $countries;
		public function __construct() {
			$this->countries = new class {
				public function get_shipping_countries(): array {
					return [ 'US' => 'United States (US)', 'PR' => 'Puerto Rico' ];
				}
			};
		}
	};
}

class Xophz_Compass_Public {
	public function inject_aeo_json_ld(): void {}
	public function unrelated_callback(): void {}
}

function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['test_options'] ) ? $GLOBALS['test_options'][ $key ] : $default;
}
function update_option( string $key, $value, $autoload = null ): bool {
	$GLOBALS['test_options'][ $key ] = $value;
	return true;
}
function get_bloginfo( string $show = '' ): string {
	return 'tagline' === $show || 'description' === $show ? 'Bargains & Closeouts' : 'Test Store & Co';
}
function home_url( string $path = '' ): string {
	$base = 'https://www.example-store.com';
	if ( '' === $path ) {
		return $base . '/';
	}
	return $base . ( 0 === strpos( $path, '/' ) ? $path : '/' . $path );
}
function get_permalink( $post ): string {
	$p = is_object( $post ) ? $post : ( $GLOBALS['test_posts'][ (int) $post ] ?? null );
	if ( ! $p ) {
		return home_url( '/' );
	}
	if ( 'product' === $p->post_type ) {
		return home_url( '/product/' . $p->post_name . '/' );
	}
	if ( 'home' === $p->post_name ) {
		return home_url( '/' );
	}
	return home_url( '/' . $p->post_name . '/' );
}
function get_post( int $id ) {
	return $GLOBALS['test_posts'][ $id ] ?? null;
}
function get_pages( array $args = [] ): array {
	return array_values( array_filter( $GLOBALS['test_posts'], fn( WP_Post $p ) => 'page' === $p->post_type && 'publish' === $p->post_status ) );
}
function get_posts( array $args = [] ): array {
	$type = $args['post_type'] ?? 'post';
	return array_values( array_filter( $GLOBALS['test_posts'], fn( WP_Post $p ) => $p->post_type === $type && 'publish' === $p->post_status ) );
}
function get_post_type_archive_link( string $post_type ): string {
	return home_url( '/shop/' );
}
function get_post_type_object( string $pt ) {
	return (object) [ 'labels' => (object) [ 'name' => ucfirst( $pt ) . 's' ] ];
}
function wc_get_product( int $id ) {
	return $GLOBALS['test_products'][ $id ] ?? null;
}
function wc_get_page_id( string $slug ): int {
	$map = [ 'cart' => 6, 'checkout' => 7, 'myaccount' => 8, 'shop' => 5 ];
	return $map[ $slug ] ?? 0;
}
function get_woocommerce_currency(): string {
	return 'USD';
}
function get_woocommerce_currency_symbol( string $currency = '' ): string {
	return '$';
}
function wc_attribute_label( string $name, $product = null ): string {
	return ucfirst( str_replace( 'pa_', '', $name ) );
}
function get_the_post_thumbnail_url( int $id, string $size = 'full' ): string {
	return home_url( "/wp-content/uploads/item-{$id}.jpg" );
}
function get_the_date( string $d, $post = null ): string {
	return '2026-12-15T10:00:00-07:00';
}
function get_the_modified_date( string $d, $post = null ): string {
	return '2026-12-15T12:00:00-07:00';
}
function get_the_author_meta( string $field, int $user_id ): string {
	return 'Store Team';
}
function get_author_posts_url( int $user_id ): string {
	return home_url( '/author/store-team/' );
}
function wp_get_post_terms( int $post_id, string $tax, array $args = [] ) {
	$terms = $GLOBALS['test_post_terms'][ $post_id ][ $tax ] ?? [];
	return ( 'names' === ( $args['fields'] ?? '' ) ) ? array_map( fn( WP_Term $t ) => $t->name, $terms ) : $terms;
}
function get_terms( array $args = [] ): array {
	return $GLOBALS['test_terms'][ $args['taxonomy'] ?? 'product_cat' ] ?? [];
}
function get_term_link( WP_Term $term ): string {
	return home_url( '/product-category/' . $term->slug . '/' );
}
function is_wp_error( $thing ): bool {
	return false;
}
function strip_shortcodes( string $text ): string {
	return preg_replace( '/\[woocommerce_my_account\]|\[westwood_departments\]/i', '', $text );
}
function wp_strip_all_tags( string $text ): string {
	return trim( strip_tags( $text ) );
}
function wp_trim_words( string $text, int $num_words = 55, string $more = '...' ): string {
	$words = preg_split( '/\s+/', trim( $text ) );
	if ( ! $words || ( 1 === count( $words ) && '' === $words[0] ) ) {
		return '';
	}
	return count( $words ) > $num_words ? implode( ' ', array_slice( $words, 0, $num_words ) ) . $more : implode( ' ', $words );
}
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( string $url ): string {
	return $url;
}
function esc_url_raw( string $url, array $protocols = [ 'http', 'https' ] ): string {
	$scheme = parse_url( $url, PHP_URL_SCHEME );
	return ( $scheme && in_array( strtolower( $scheme ), $protocols, true ) ) ? $url : '';
}
function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}
function sanitize_text_field( string $str ): string {
	return trim( strip_tags( $str ) );
}
function sanitize_key( string $key ): string {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $key ) );
}
function wp_unslash( $val ) {
	return $val;
}
function wp_json_encode( $data, int $flags = 0 ) {
	return json_encode( $data, $flags );
}
function current_time( string $type ): string {
	return '2026-12-15 17:00:00';
}
function apply_filters( string $hook, $value ) {
	return $value;
}
function add_action( string $hook, $cb, int $priority = 10, int $args = 1 ): void {}
function add_filter( string $hook, $cb, int $priority = 10, int $args = 1 ): void {}
function remove_action( string $hook, $cb, int $priority = 10 ): bool {
	$GLOBALS['test_removed_hooks'][] = [ 'hook' => $hook, 'cb' => $cb, 'priority' => $priority ];
	if ( isset( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] ) ) {
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] as $k => $entry ) {
			if ( $entry['function'] === $cb ) {
				unset( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ][ $k ] );
			}
		}
	}
	return true;
}
function wp_sitemaps_get_server(): object {
	return new class {
		public function sitemaps_enabled(): bool { return true; }
	};
}
function is_admin(): bool { return (bool) $GLOBALS['test_flags']['is_admin']; }
function wp_doing_ajax(): bool { return false; }
function wp_doing_cron(): bool { return false; }
function is_singular(): bool { return (bool) $GLOBALS['test_flags']['is_singular']; }
function is_front_page(): bool { return (bool) $GLOBALS['test_flags']['is_front_page']; }
function is_shop(): bool { return (bool) $GLOBALS['test_flags']['is_shop']; }
function is_product_taxonomy(): bool { return (bool) $GLOBALS['test_flags']['is_product_taxonomy']; }
function is_cart(): bool { return (bool) $GLOBALS['test_flags']['is_cart']; }
function is_checkout(): bool { return (bool) $GLOBALS['test_flags']['is_checkout']; }
function is_account_page(): bool { return (bool) $GLOBALS['test_flags']['is_account_page']; }
function get_queried_object() { return $GLOBALS['test_flags']['queried_object']; }
function get_query_var( string $var, $default = '' ) { return $default; }

$compass_core = dirname( __DIR__, 3 ) . '/xophz-compass/includes/core/';
require_once $compass_core . 'class-compass-ai-detector.php';
require_once $compass_core . 'class-compass-markdown.php';

$pegasus_inc = dirname( __DIR__, 2 ) . '/includes/';
require_once $pegasus_inc . 'class-pegasus-boots-commerce.php';
require_once $pegasus_inc . 'class-pegasus-boots-robots.php';
require_once $pegasus_inc . 'class-pegasus-boots-llms.php';
require_once $pegasus_inc . 'class-pegasus-boots-negotiator.php';
require_once $pegasus_inc . 'class-pegasus-boots-schema.php';
require_once $pegasus_inc . 'class-pegasus-boots-telemetry.php';

$failures = 0;
function assert_true( string $label, bool $cond ): void {
	global $failures;
	if ( ! $cond ) {
		$failures++;
		fwrite( STDERR, "FAIL: {$label}\n" );
		return;
	}
	echo "PASS: {$label}\n";
}

// Seed store fixtures
$GLOBALS['test_options'] = [
	'woocommerce_store_address'          => '1800 Garrett Way Suite #31',
	'woocommerce_store_city'             => 'Pocatello',
	'woocommerce_store_postcode'         => '83201',
	'woocommerce_default_country'        => 'US:ID',
	'woocommerce_pickup_location_settings' => [ 'enabled' => 'yes', 'cost' => '' ],
	'pickup_location_pickup_locations'   => [
		[
			'name'    => 'Main Store',
			'address' => [ 'address_1' => '1800 Garrett Way Suite #31', 'city' => 'Pocatello', 'state' => 'ID', 'postcode' => '83201', 'country' => 'US' ],
			'details' => 'Mon-Sat 10:00 AM - 6:00 PM',
			'enabled' => true,
		],
	],
	'xophz_pegasus_boots_settings'       => [
		'llms_enabled'                 => true,
		'llms_notes'                   => 'Family discount & closeout outlet.',
		'llms_post_types'              => [ 'page', 'post', 'product' ],
		'markdown_negotiation_enabled' => true,
		'markdown_auto_for_ai'         => true,
		'schema_entities_enabled'      => true,
		'same_as_links'                => [ 'https://www.google.com/maps/place/?q=place_id:test' ],
	],
];

$GLOBALS['test_zones'] = [
	1 => new class {
		public int $id = 1;
		public function get_zone_name(): string { return 'Local Delivery'; }
		public function get_shipping_methods( bool $enabled_only = false ): array {
			return [
				new class {
					public string $id = 'flat_rate';
					public function get_title(): string { return 'Local Delivery'; }
					public function get_instance_option( string $k, $d = '' ) { return 'cost' === $k ? '5.00' : $d; }
				},
				new class {
					public string $id = 'free_shipping';
					public function get_title(): string { return 'Free Local Delivery'; }
					public function get_instance_option( string $k, $d = '' ) {
						return 'requires' === $k ? 'min_amount' : ( 'min_amount' === $k ? '35.00' : $d );
					}
				},
			];
		}
	},
];

$cat_beauty = new WP_Term( [ 'term_id' => 11, 'name' => 'Beauty & Bath', 'slug' => 'beauty-bath', 'count' => 12 ] );
$cat_makeup = new WP_Term( [ 'term_id' => 12, 'name' => 'Makeup', 'slug' => 'makeup', 'count' => 5 ] );
$GLOBALS['test_terms']['product_cat'] = [ $cat_beauty, $cat_makeup ];

$home_page = new WP_Post( [ 'ID' => 14, 'post_type' => 'page', 'post_name' => 'home', 'post_title' => 'Home', 'post_content' => '<p>Welcome &amp; Save</p>[westwood_departments]' ] );
$shop_page = new WP_Post( [ 'ID' => 5, 'post_type' => 'page', 'post_name' => 'shop', 'post_title' => 'Shop', 'post_content' => '' ] );
$cart_page = new WP_Post( [ 'ID' => 6, 'post_type' => 'page', 'post_name' => 'cart', 'post_title' => 'Cart', 'post_content' => 'Cart contents' ] );
$chk_page  = new WP_Post( [ 'ID' => 7, 'post_type' => 'page', 'post_name' => 'checkout', 'post_title' => 'Checkout', 'post_content' => 'Checkout' ] );
$acct_page = new WP_Post( [ 'ID' => 8, 'post_type' => 'page', 'post_name' => 'my-account', 'post_title' => 'My account', 'post_content' => '[woocommerce_my_account]' ] );
$pick_page = new WP_Post( [ 'ID' => 17, 'post_type' => 'page', 'post_name' => 'pickup-delivery', 'post_title' => 'Pickup &amp; Delivery', 'post_content' => '<p>Order online &ldquo;easy&rdquo; pickup.</p>' ] );
$prod_post = new WP_Post( [ 'ID' => 101, 'post_type' => 'product', 'post_name' => 'makeup-brush', 'post_title' => 'Makeup Brush & Set', 'post_content' => '<p>Soft bristles for blending.</p>' ] );

$GLOBALS['test_posts'] = [
	14 => $home_page, 5 => $shop_page, 6 => $cart_page, 7 => $chk_page, 8 => $acct_page, 17 => $pick_page, 101 => $prod_post,
];
$GLOBALS['test_post_terms'][101]['product_cat'] = [ $cat_beauty, $cat_makeup ];

$GLOBALS['test_products'][101] = new class {
	public function get_name(): string { return 'Makeup Brush &amp; Set'; }
	public function get_sku(): string { return 'QA-00033'; }
	public function get_global_unique_id(): string { return '012345678905'; }
	public function get_price(): string { return '0.39'; }
	public function get_regular_price(): string { return '0.99'; }
	public function get_sale_price(): string { return '0.39'; }
	public function is_on_sale(): bool { return true; }
	public function get_stock_status(): string { return 'instock'; }
	public function is_in_stock(): bool { return true; }
	public function managing_stock(): bool { return true; }
	public function get_stock_quantity(): int { return 8; }
	public function get_short_description(): string { return 'Compact brush.'; }
	public function get_description(): string { return '<p>Ideal for <strong>powder</strong> application.</p>'; }
	public function get_attributes(): array {
		return [
			new class {
				public function get_visible(): bool { return true; }
				public function get_name(): string { return 'Color'; }
				public function is_taxonomy(): bool { return false; }
				public function get_options(): array { return [ 'Black' ]; }
			},
		];
	}
};

// 1. Product Markdown rendering
$prod_md = Xophz_Compass_Pegasus_Boots_Commerce::render_product_markdown( $prod_post );
assert_true( '1a. Product MD has YAML type: Product', strpos( $prod_md, 'type: Product' ) !== false );
assert_true( '1b. Product MD includes price & sale details', strpos( $prod_md, 'price: 0.39' ) !== false && strpos( $prod_md, 'regular_price: 0.99' ) !== false && strpos( $prod_md, 'USD $0.39 (Regular $0.99)' ) !== false );
assert_true( '1c. Product MD includes SKU, GTIN, InStock, Categories, Attributes, Image', strpos( $prod_md, 'QA-00033' ) !== false && strpos( $prod_md, '012345678905' ) !== false && strpos( $prod_md, 'InStock (8 in stock)' ) !== false && strpos( $prod_md, 'Beauty & Bath, Makeup' ) !== false && strpos( $prod_md, '**Color:** Black' ) !== false && strpos( $prod_md, 'item-101.jpg' ) !== false );
assert_true( '1d. Product MD decodes &amp; and includes live pickup/shipping', strpos( $prod_md, '# Makeup Brush & Set' ) !== false && strpos( $prod_md, 'In-Store Pickup (Main Store)' ) !== false && strpos( $prod_md, 'Local Delivery ($5.00)' ) !== false );

// 2. Catalog archive Markdown (/shop/ & category)
$GLOBALS['test_flags']['is_shop'] = true;
$shop_md = Xophz_Compass_Pegasus_Boots_Commerce::render_catalog_archive_markdown();
assert_true( '2a. Shop MD has ProductCatalog type and lists products', strpos( $shop_md, 'type: ProductCatalog' ) !== false && strpos( $shop_md, '[Makeup Brush & Set]' ) !== false && strpos( $shop_md, 'USD $0.39' ) !== false );
$GLOBALS['test_flags']['is_shop']             = false;
$GLOBALS['test_flags']['is_product_taxonomy'] = true;
$GLOBALS['test_flags']['queried_object']      = $cat_makeup;
$cat_md = Xophz_Compass_Pegasus_Boots_Commerce::render_catalog_archive_markdown();
assert_true( '2b. Category archive MD renders term title and products', strpos( $cat_md, '# Makeup' ) !== false && strpos( $cat_md, 'QA-00033' ) !== false );
$GLOBALS['test_flags']['is_product_taxonomy'] = false;
$GLOBALS['test_flags']['queried_object']      = null;

// 3. /llms.txt with 0 blog posts and ['page', 'post', 'product']
$llms     = new Xophz_Compass_Pegasus_Boots_LLMS();
$settings = $GLOBALS['test_options']['xophz_pegasus_boots_settings'];
$llms_txt = $llms->generate_standard_manifest( $settings );
assert_true( '3a. llms.txt includes Store, Pickup & Shipping + Departments + Product Catalog', strpos( $llms_txt, '## Store, Pickup & Shipping' ) !== false && strpos( $llms_txt, '## Product Departments' ) !== false && strpos( $llms_txt, '## Product Catalog' ) !== false && strpos( $llms_txt, 'QA-00033' ) !== false );
assert_true( '3b. llms.txt excludes Cart, Checkout, and My account', strpos( $llms_txt, '/cart/' ) === false && strpos( $llms_txt, '/checkout/' ) === false && strpos( $llms_txt, '/my-account/' ) === false );
assert_true( '3c. llms.txt decodes HTML entities and strips shortcodes', strpos( $llms_txt, 'Pickup & Delivery' ) !== false && strpos( $llms_txt, '&amp;' ) === false && strpos( $llms_txt, '[westwood_departments]' ) === false && strpos( $llms_txt, '[woocommerce_my_account]' ) === false );
assert_true( '3d. llms.txt omits empty Articles & Insights and includes XML Sitemap', strpos( $llms_txt, '## Articles & Insights' ) === false && strpos( $llms_txt, 'wp-sitemap.xml' ) !== false );

// 4. /llms-full.txt with 0 blog posts
$llms_full = $llms->generate_full_manifest( $settings );
assert_true( '4a. llms-full.txt non-empty with Store, Pages, and Product Catalog', strpos( $llms_full, '## Store, Pickup & Shipping' ) !== false && strpos( $llms_full, '## Pages' ) !== false && strpos( $llms_full, '## Product Catalog' ) !== false && strpos( $llms_full, 'Ideal for **powder** application.' ) !== false );
assert_true( '4b. llms-full.txt excludes transactional pages', strpos( $llms_full, '/cart/' ) === false && strpos( $llms_full, '/checkout/' ) === false );

// 5. Schema @graph + legacy Compass AEO suppression
$schema = new Xophz_Compass_Pegasus_Boots_Schema();
$legacy = new Xophz_Compass_Public();
$other  = fn() => null;
$GLOBALS['wp_filter']['wp_head'] = (object) [
	'callbacks' => [
		10 => [
			'a' => [ 'function' => [ $legacy, 'inject_aeo_json_ld' ] ],
			'b' => [ 'function' => [ $legacy, 'unrelated_callback' ] ],
			'c' => [ 'function' => $other ],
		],
	],
];
$schema->suppress_legacy_compass_schema();
assert_true( '5a. suppress_legacy_compass_schema unhooks inject_aeo_json_ld only', ! isset( $GLOBALS['wp_filter']['wp_head']->callbacks[10]['a'] ) && isset( $GLOBALS['wp_filter']['wp_head']->callbacks[10]['b'], $GLOBALS['wp_filter']['wp_head']->callbacks[10]['c'] ) );

$GLOBALS['test_flags']['is_singular']    = true;
$GLOBALS['test_flags']['queried_object'] = $prod_post;
$graph_prod = $schema->build_schema_graph( $settings );
$types_prod = array_map( fn( $n ) => $n['@type'], $graph_prod );
assert_true( '5b. Schema skips Article on product and emits Store PostalAddress + WebSite', ! in_array( 'Article', $types_prod, true ) && in_array( 'WebSite', $types_prod, true ) && [ 'Organization', 'Store' ] === $graph_prod[0]['@type'] && '83201' === ( $graph_prod[0]['address']['postalCode'] ?? '' ) );

$GLOBALS['test_flags']['is_front_page']  = true;
$GLOBALS['test_flags']['queried_object'] = $home_page;
$types_home = array_map( fn( $n ) => $n['@type'], $schema->build_schema_graph( $settings ) );
assert_true( '5c. Schema skips Article on front page', ! in_array( 'Article', $types_home, true ) );

$GLOBALS['test_flags']['is_front_page']  = false;
$GLOBALS['test_flags']['queried_object'] = $cart_page;
$types_cart = array_map( fn( $n ) => $n['@type'], $schema->build_schema_graph( $settings ) );
assert_true( '5d. Schema skips Article on transactional pages', ! in_array( 'Article', $types_cart, true ) );

$blog_post = new WP_Post( [ 'ID' => 202, 'post_type' => 'post', 'post_name' => 'bargain-guide', 'post_title' => 'Bargain Guide' ] );
$GLOBALS['test_posts'][202]              = $blog_post;
$GLOBALS['test_flags']['queried_object'] = $blog_post;
$types_post = array_map( fn( $n ) => $n['@type'], $schema->build_schema_graph( $settings ) );
assert_true( '5e. Schema emits Article with Speakable on blog posts', in_array( 'Article', $types_post, true ) );

// 6. Negotiator::should_serve_markdown() + Telemetry format accuracy
$telemetry = new Xophz_Compass_Pegasus_Boots_Telemetry();
$_SERVER['HTTP_USER_AGENT'] = 'GPTBot/1.2';
unset( $_SERVER['HTTP_ACCEPT'] );

$GLOBALS['test_flags']['is_singular']    = true;
$GLOBALS['test_flags']['queried_object'] = $prod_post;
$_SERVER['REQUEST_URI']                  = '/product/makeup-brush/';
assert_true( '6a. Negotiator serves Markdown for GPTBot on product', Xophz_Compass_Pegasus_Boots_Negotiator::should_serve_markdown() === true );
$telemetry->record_crawl();
$events = $GLOBALS['test_options']['xophz_pegasus_boots_telemetry']['recent_events'] ?? [];
assert_true( '6b. Telemetry logs format=markdown for auto-Markdown product crawl', 'markdown' === ( $events[0]['format'] ?? '' ) );

$GLOBALS['test_flags']['is_singular']    = false;
$GLOBALS['test_flags']['is_shop']        = true;
$GLOBALS['test_flags']['queried_object'] = null;
$_SERVER['REQUEST_URI']                  = '/shop/';
assert_true( '6c. Negotiator serves Markdown for GPTBot on /shop/ archive', Xophz_Compass_Pegasus_Boots_Negotiator::should_serve_markdown() === true );

$GLOBALS['test_flags']['is_shop']        = false;
$GLOBALS['test_flags']['is_singular']    = true;
$GLOBALS['test_flags']['is_cart']        = true;
$GLOBALS['test_flags']['queried_object'] = $cart_page;
$_SERVER['REQUEST_URI']                  = '/cart/';
assert_true( '6d. Negotiator skips Markdown on transactional cart page', Xophz_Compass_Pegasus_Boots_Negotiator::should_serve_markdown() === false );
$telemetry->record_crawl();
$events = $GLOBALS['test_options']['xophz_pegasus_boots_telemetry']['recent_events'] ?? [];
assert_true( '6e. Telemetry logs format=html on skipped cart page', 'html' === ( $events[0]['format'] ?? '' ) );

$GLOBALS['test_flags']['is_cart']        = false;
$GLOBALS['test_flags']['queried_object'] = $pick_page;
$_SERVER['HTTP_USER_AGENT']              = 'Mozilla/5.0';
$_SERVER['HTTP_ACCEPT']                  = 'text/markdown';
assert_true( '6f. Negotiator serves Markdown for Accept: text/markdown', Xophz_Compass_Pegasus_Boots_Negotiator::should_serve_markdown() === true );

exit( $failures > 0 ? 1 : 0 );
