<?php
/**
 * Pegasus Boots WooCommerce GEO Adapter.
 * Exposes live product, catalog, pickup, and shipping data for Markdown, llms.txt, and Schema.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Pegasus_Boots_Commerce {

	/** Determine whether WooCommerce core APIs are loaded on the active blog. */
	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/** Return non-zero WooCommerce transactional page IDs (cart, checkout, myaccount). */
	public static function get_transactional_page_ids(): array {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return [];
		}
		$ids = array_map( fn( string $s ): int => (int) wc_get_page_id( $s ), [ 'cart', 'checkout', 'myaccount' ] );
		return array_values( array_unique( array_filter( $ids, fn( int $id ): bool => $id > 0 ) ) );
	}

	/** Determine whether the current view or given post is a transactional WooCommerce page. */
	public static function is_transactional_page( ?WP_Post $post = null ): bool {
		$is_flag = ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() );
		return $is_flag || ( ( $post instanceof WP_Post ) && in_array( (int) $post->ID, self::get_transactional_page_ids(), true ) );
	}

	/** Determine whether the current request is a WooCommerce shop or taxonomy archive. */
	public static function is_catalog_archive(): bool {
		return self::is_woocommerce_active()
			&& ( ( function_exists( 'is_shop' ) && is_shop() ) || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) );
	}

	/** Determine whether the current view or post corresponds to the WooCommerce shop page. */
	public static function is_shop_page( ?WP_Post $post = null ): bool {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return true;
		}
		$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		return ( $post instanceof WP_Post ) && $shop_id > 0 && (int) $post->ID === $shop_id;
	}

	/** Strip shortcodes, HTML tags, and entities into single-spaced plain text. */
	public static function clean_plain_text( string $text ): string {
		if ( '' === $text ) {
			return '';
		}
		$text = function_exists( 'strip_shortcodes' ) ? strip_shortcodes( $text ) : $text;
		$text = preg_replace( '/\[\/?[a-z0-9_:-]+(?:\s+[^\]]*)?\]/i', '', $text );
		$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $text ) : strip_tags( $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** Read the WooCommerce store physical address if configured. */
	public static function get_store_address(): array {
		$street = trim( (string) get_option( 'woocommerce_store_address', '' ) );
		$city   = trim( (string) get_option( 'woocommerce_store_city', '' ) );
		if ( ! self::is_woocommerce_active() || '' === $street || '' === $city ) {
			return [];
		}
		$parts = explode( ':', trim( (string) get_option( 'woocommerce_default_country', '' ) ), 2 );
		return [
			'street' => $street, 'street_2' => trim( (string) get_option( 'woocommerce_store_address_2', '' ) ),
			'city' => $city, 'state' => isset( $parts[1] ) ? trim( $parts[1] ) : '',
			'postcode' => trim( (string) get_option( 'woocommerce_store_postcode', '' ) ), 'country' => trim( $parts[0] ),
		];
	}

	/** Collect live pickup locations, shipping zones, and store fulfillment summary. */
	public static function get_store_fulfillment_summary(): array {
		if ( ! self::is_woocommerce_active() ) {
			return [];
		}
		$currency  = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$symbol    = self::currency_symbol( $currency );
		$countries = ( function_exists( 'WC' ) && WC() && ! empty( WC()->countries ) )
			? array_values( array_map( 'strval', array_keys( (array) WC()->countries->get_shipping_countries() ) ) ) : [];
		return [
			'address' => self::get_store_address(), 'currency' => $currency, 'currency_symbol' => $symbol,
			'pickup_locations' => self::collect_pickup_locations( $symbol ),
			'shipping_zones' => self::collect_shipping_zones( $symbol ), 'shipping_countries' => $countries,
		];
	}

	/** Render live store address, pickup, and shipping zones as concise Markdown bullets. */
	public static function render_fulfillment_markdown(): string {
		$s = self::get_store_fulfillment_summary();
		if ( empty( $s ) ) {
			return '';
		}
		$lines = empty( $s['address'] ) ? [] : [ '- **Store Address:** ' . self::format_address_line( $s['address'] ) ];
		foreach ( $s['pickup_locations'] as $p ) {
			$lines[] = '- **In-Store Pickup (' . $p['name'] . '):** ' . implode( ' | ', array_values( array_filter( [ $p['address'], $p['cost_label'], $p['details'] ] ) ) );
		}
		if ( ! empty( $s['shipping_zones'] ) ) {
			$lines[] = '- **Shipping & Delivery Zones:**';
			foreach ( $s['shipping_zones'] as $z ) {
				$lines[] = '  - **' . $z['name'] . ':** ' . implode( '; ', $z['methods'] );
			}
		}
		if ( ! empty( $s['shipping_countries'] ) ) {
			$c       = $s['shipping_countries'];
			$lines[] = '- **Ships To Countries:** ' . ( count( $c ) <= 25 ? implode( ', ', $c ) : count( $c ) . ' countries' );
		}
		return implode( "\n", $lines );
	}

	/** Extract structured WooCommerce product data for Markdown and manifests. */
	public static function extract_product_data( WP_Post $post ): ?array {
		$product = ( self::is_woocommerce_active() && 'product' === $post->post_type ) ? wc_get_product( $post->ID ) : null;
		if ( ! $product || ! is_object( $product ) ) {
			return null;
		}
		$status_map = [ 'instock' => 'InStock', 'outofstock' => 'OutOfStock', 'onbackorder' => 'PreOrder' ];
		$status_key = method_exists( $product, 'get_stock_status' ) ? (string) $product->get_stock_status() : '';
		$avail      = $status_map[ $status_key ] ?? ( ( method_exists( $product, 'is_in_stock' ) && $product->is_in_stock() ) ? 'InStock' : 'OutOfStock' );
		return [
			'id' => (int) $post->ID, 'name' => self::clean_plain_text( (string) $product->get_name() ),
			'url' => (string) get_permalink( $post ), 'sku' => trim( (string) $product->get_sku() ),
			'gtin' => method_exists( $product, 'get_global_unique_id' ) ? trim( (string) $product->get_global_unique_id() ) : '',
			'price' => (string) $product->get_price(), 'regular_price' => (string) $product->get_regular_price(),
			'sale_price' => (string) $product->get_sale_price(), 'on_sale' => (bool) $product->is_on_sale(),
			'currency' => function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD',
			'availability' => $avail, 'stock_quantity' => $product->managing_stock() ? $product->get_stock_quantity() : null,
			'categories' => self::get_term_names( $post->ID, 'product_cat' ), 'tags' => self::get_term_names( $post->ID, 'product_tag' ),
			'image' => function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( $post->ID, 'full' ) : '',
			'short_description' => (string) $product->get_short_description(), 'description' => (string) $product->get_description(),
			'attributes' => self::collect_product_attributes( $product, $post->ID ),
			'published' => (string) get_the_date( 'c', $post ), 'modified' => (string) get_the_modified_date( 'c', $post ),
		];
	}

	/** Render a single WooCommerce product as structured Markdown with YAML frontmatter. */
	public static function render_product_markdown( WP_Post $post ): string {
		$d = self::extract_product_data( $post );
		if ( null === $d ) {
			return class_exists( 'Xophz_Compass_Markdown' ) ? Xophz_Compass_Markdown::from_post( $post ) : '# ' . self::clean_plain_text( $post->post_title ) . "\n";
		}
		$fm   = [ 'type' => 'Product', 'title' => $d['name'], 'url' => $d['url'], 'currency' => $d['currency'], 'availability' => $d['availability'] ];
		$keys = array_merge( [ 'price' ], $d['on_sale'] ? [ 'regular_price', 'sale_price' ] : [], [ 'sku', 'gtin', 'stock_quantity', 'categories', 'tags', 'image' ] );
		foreach ( $keys as $k ) {
			if ( null !== $d[ $k ] && '' !== $d[ $k ] && [] !== $d[ $k ] ) {
				$fm[ $k ] = $d[ $k ];
			}
		}
		$fm += [ 'published' => $d['published'], 'modified' => $d['modified'] ];

		$stock_note = null !== $d['stock_quantity'] ? " ({$d['stock_quantity']} in stock)" : '';
		$lines = [ self::render_frontmatter( $fm ), '', '# ' . $d['name'], '', '- **Price:** ' . self::format_price_summary( $d ), '- **Availability:** ' . $d['availability'] . $stock_note ];
		foreach ( array_merge( [ 'SKU' => $d['sku'], 'GTIN' => $d['gtin'], 'Categories' => implode( ', ', $d['categories'] ) ], $d['attributes'], [ 'Image' => $d['image'] ] ) as $label => $val ) {
			if ( '' !== $val ) {
				$lines[] = "- **{$label}:** {$val}";
			}
		}
		foreach ( [ 'Description' => self::render_description_blocks( $d ), 'Pickup, Delivery & Shipping' => self::render_fulfillment_markdown() ] as $sec => $body ) {
			if ( '' !== $body ) {
				array_push( $lines, '', "## {$sec}", '', $body );
			}
		}
		return implode( "\n", $lines ) . "\n";
	}

	/** Render the active shop or product taxonomy archive as structured Markdown. */
	public static function render_catalog_archive_markdown(): string {
		$ctx   = self::resolve_archive_context();
		$lines = [ self::render_frontmatter( [ 'type' => 'ProductCatalog', 'title' => $ctx['title'], 'url' => $ctx['url'], 'total_products' => $ctx['total_products'] ] ), '', '# ' . $ctx['title'] ];
		if ( '' !== $ctx['description'] ) {
			array_push( $lines, '', $ctx['description'] );
		}
		if ( ! empty( $ctx['categories'] ) ) {
			$lines = array_merge( $lines, [ '', '## Categories', '' ], array_map( fn( array $c ): string => "- [{$c['name']}]({$c['url']}) ({$c['count']} items)", $ctx['categories'] ) );
		}
		if ( ! empty( $ctx['products'] ) ) {
			$lines = array_merge( $lines, [ '', '## Products', '' ], array_map( fn( array $p ): string => self::format_product_line( $p, ' | ' ), $ctx['products'] ) );
		}
		if ( '' !== ( $fulfillment = self::render_fulfillment_markdown() ) ) {
			array_push( $lines, '', '## Pickup, Delivery & Shipping', '', $fulfillment );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/** Render store fulfillment, departments, and product catalog sections for /llms.txt. */
	public static function render_llms_catalog_sections( int $max_products = 50 ): string {
		if ( ! self::is_woocommerce_active() ) {
			return '';
		}
		$sections = [];
		if ( '' !== ( $fulfillment = self::render_fulfillment_markdown() ) ) {
			$sections[] = "## Store, Pickup & Shipping\n\n" . $fulfillment;
		}
		if ( ! empty( $depts = self::get_product_departments( 0, 40 ) ) ) {
			$sections[] = implode( "\n", array_merge( [ '## Product Departments', '' ], array_map( fn( array $d ): string => "- [{$d['name']}]({$d['url']}) ({$d['count']} items)", $depts ) ) );
		}
		if ( ! empty( $products = self::query_products_data( $max_products ) ) ) {
			$sections[] = implode( "\n", array_merge( [ '## Product Catalog', '' ], array_map( fn( array $p ): string => self::format_product_line( $p, ': ' ), $products ) ) );
		}
		return empty( $sections ) ? '' : implode( "\n\n", $sections ) . "\n";
	}

	/** Render compact structured product entries for /llms-full.txt. */
	public static function render_llms_full_products( int $max_products = 200 ): string {
		$products = self::is_woocommerce_active() ? self::query_products_data( $max_products ) : [];
		if ( empty( $products ) ) {
			return '';
		}
		$blocks = [ '## Product Catalog', '' ];
		foreach ( $products as $item ) {
			$entry = [ '---', '### ' . $item['name'], 'URL: ' . $item['url'], '- Price: ' . self::format_price_summary( $item ), '- Availability: ' . $item['availability'] ];
			if ( '' !== $item['sku'] ) {
				$entry[] = '- SKU: ' . $item['sku'];
			}
			if ( ! empty( $item['categories'] ) ) {
				$entry[] = '- Categories: ' . implode( ', ', $item['categories'] );
			}
			if ( '' !== ( $desc = self::render_description_blocks( $item ) ) ) {
				array_push( $entry, '', $desc );
			}
			$blocks[] = implode( "\n", $entry );
		}
		return implode( "\n\n", $blocks ) . "\n";
	}

	protected static function collect_pickup_locations( string $symbol ): array {
		$settings = get_option( 'woocommerce_pickup_location_settings', [] );
		$raw_locs = get_option( 'pickup_location_pickup_locations', [] );
		if ( ! is_array( $settings ) || 'yes' !== ( $settings['enabled'] ?? 'no' ) || ! is_array( $raw_locs ) ) {
			return [];
		}
		$raw_cost   = trim( (string) ( $settings['cost'] ?? '' ) );
		$cost_label = ( '' === $raw_cost || '0' === $raw_cost ) ? 'Free' : $symbol . $raw_cost;
		$results    = [];
		foreach ( $raw_locs as $loc ) {
			if ( is_array( $loc ) && ! empty( $loc['enabled'] ) ) {
				$results[] = [
					'name' => self::clean_plain_text( (string) ( $loc['name'] ?? 'Store Pickup' ) ), 'cost_label' => $cost_label,
					'address' => self::format_address_line( is_array( $loc['address'] ?? null ) ? $loc['address'] : [] ),
					'details' => self::clean_plain_text( (string) ( $loc['details'] ?? '' ) ),
				];
			}
		}
		return $results;
	}

	protected static function collect_shipping_zones( string $symbol ): array {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return [];
		}
		$zones_out = [];
		foreach ( (array) WC_Shipping_Zones::get_zones() as $zone_row ) {
			$zone = WC_Shipping_Zones::get_zone( (int) ( $zone_row['id'] ?? 0 ) );
			if ( ! $zone ) {
				continue;
			}
			$labels = [];
			foreach ( $zone->get_shipping_methods( true ) as $m ) {
				$title = self::clean_plain_text( (string) $m->get_title() );
				if ( 'flat_rate' === $m->id && '' !== ( $c = trim( (string) $m->get_instance_option( 'cost', '' ) ) ) ) {
					$labels[] = "{$title} ({$symbol}{$c})";
				} elseif ( 'free_shipping' === $m->id && in_array( (string) $m->get_instance_option( 'requires', '' ), [ 'min_amount', 'either', 'both' ], true ) && '' !== ( $min = trim( (string) $m->get_instance_option( 'min_amount', '' ) ) ) ) {
					$labels[] = "{$title} (orders {$symbol}{$min}+)";
				} else {
					$labels[] = $title;
				}
			}
			if ( ! empty( $labels ) ) {
				$zones_out[] = [ 'name' => self::clean_plain_text( (string) $zone->get_zone_name() ), 'methods' => $labels ];
			}
		}
		return $zones_out;
	}

	protected static function resolve_archive_context(): array {
		$title = 'Shop';
		$url   = function_exists( 'get_post_type_archive_link' ) ? (string) get_post_type_archive_link( 'product' ) : home_url( '/shop/' );
		$desc  = '';
		$tax_q = [];
		$pid   = 0;
		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() && ( $term = get_queried_object() ) instanceof WP_Term ) {
			$title = self::clean_plain_text( $term->name );
			$tlink = get_term_link( $term );
			$url   = is_wp_error( $tlink ) ? $url : (string) $tlink;
			$desc  = self::clean_plain_text( (string) $term->description );
			$pid   = 'product_cat' === $term->taxonomy ? (int) $term->term_id : -1;
			$tax_q = [ [ 'taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => [ (int) $term->term_id ] ] ];
		} elseif ( function_exists( 'wc_get_page_id' ) && ( $sid = (int) wc_get_page_id( 'shop' ) ) > 0 && ( $sp = get_post( $sid ) ) instanceof WP_Post ) {
			$title = self::clean_plain_text( $sp->post_title );
			$url   = (string) get_permalink( $sp );
			$desc  = self::clean_plain_text( $sp->post_excerpt ?: $sp->post_content );
		}
		$total    = 0;
		$products = self::query_products_data( 50, $tax_q, $total );
		return [ 'title' => '' !== $title ? $title : 'Shop', 'url' => $url, 'description' => $desc, 'categories' => $pid >= 0 ? self::get_product_departments( $pid, 40 ) : [], 'products' => $products, 'total_products' => $total > 0 ? $total : count( $products ) ];
	}

	protected static function query_products_data( int $limit, array $tax_query = [], ?int &$found_posts = null ): array {
		$args = [ 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => $limit, 'orderby' => 'date', 'order' => 'DESC' ] + ( ! empty( $tax_query ) ? [ 'tax_query' => $tax_query ] : [] );
		if ( class_exists( 'WP_Query' ) ) {
			$q           = new WP_Query( $args );
			$posts       = is_array( $q->posts ) ? $q->posts : [];
			$found_posts = isset( $q->found_posts ) ? (int) $q->found_posts : count( $posts );
		} else {
			$posts       = (array) get_posts( $args + [ 'numberposts' => $limit ] );
			$found_posts = count( $posts );
		}
		return array_values( array_filter( array_map( fn( $p ) => ( $p instanceof WP_Post ) ? self::extract_product_data( $p ) : null, $posts ) ) );
	}

	protected static function get_product_departments( int $parent_id = 0, int $limit = 40 ): array {
		$args  = [ 'taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => $limit ] + ( $parent_id > 0 ? [ 'parent' => $parent_id ] : [] );
		$terms = function_exists( 'get_terms' ) ? get_terms( $args ) : [];
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return [];
		}
		$out = [];
		foreach ( $terms as $term ) {
			$link = ( $term instanceof WP_Term ) ? get_term_link( $term ) : '';
			if ( $term instanceof WP_Term && ! is_wp_error( $link ) ) {
				$out[] = [ 'name' => self::clean_plain_text( $term->name ), 'url' => (string) $link, 'count' => (int) $term->count ];
			}
		}
		return $out;
	}

	protected static function get_term_names( int $post_id, string $taxonomy ): array {
		$names = function_exists( 'wp_get_post_terms' ) ? wp_get_post_terms( $post_id, $taxonomy, [ 'fields' => 'names' ] ) : [];
		return ( is_wp_error( $names ) || ! is_array( $names ) ) ? [] : array_values( array_filter( array_map( [ __CLASS__, 'clean_plain_text' ], $names ) ) );
	}

	protected static function collect_product_attributes( object $product, int $post_id ): array {
		if ( ! method_exists( $product, 'get_attributes' ) ) {
			return [];
		}
		$out = [];
		foreach ( (array) $product->get_attributes() as $attr ) {
			if ( ! is_object( $attr ) || ( method_exists( $attr, 'get_visible' ) && ! $attr->get_visible() ) ) {
				continue;
			}
			$raw   = method_exists( $attr, 'get_name' ) ? (string) $attr->get_name() : '';
			$label = function_exists( 'wc_attribute_label' ) ? self::clean_plain_text( (string) wc_attribute_label( $raw, $product ) ) : self::clean_plain_text( $raw );
			$vals  = ( method_exists( $attr, 'is_taxonomy' ) && $attr->is_taxonomy() ) ? self::get_term_names( $post_id, $raw ) : array_map( [ __CLASS__, 'clean_plain_text' ], (array) ( method_exists( $attr, 'get_options' ) ? $attr->get_options() : [] ) );
			if ( '' !== $label && ! empty( $vals = array_values( array_filter( $vals ) ) ) ) {
				$out[ $label ] = implode( ', ', $vals );
			}
		}
		return $out;
	}

	protected static function currency_symbol( string $currency ): string {
		$raw = function_exists( 'get_woocommerce_currency_symbol' ) ? self::clean_plain_text( (string) get_woocommerce_currency_symbol( $currency ) ) : '$';
		return '' !== $raw ? $raw : '$';
	}

	protected static function format_address_line( array $addr ): string {
		$street = trim( ( $addr['street'] ?? $addr['address_1'] ?? '' ) . ( ! empty( $addr['street_2'] ?? $addr['address_2'] ?? '' ) ? ' ' . ( $addr['street_2'] ?? $addr['address_2'] ?? '' ) : '' ) );
		$region = trim( ( $addr['state'] ?? '' ) . ' ' . ( $addr['postcode'] ?? '' ) );
		return implode( ', ', array_values( array_filter( [ $street, $addr['city'] ?? '', $region, $addr['country'] ?? '' ] ) ) );
	}

	protected static function format_price_summary( array $data ): string {
		if ( '' === $data['price'] ) {
			return 'Unavailable';
		}
		$sym   = self::currency_symbol( $data['currency'] );
		$price = "{$data['currency']} {$sym}{$data['price']}";
		return ( ! empty( $data['on_sale'] ) && '' !== $data['regular_price'] ) ? "{$price} (Regular {$sym}{$data['regular_price']})" : $price;
	}

	protected static function render_description_blocks( array $data ): string {
		$parts = [];
		foreach ( [ $data['short_description'] ?? '', $data['description'] ?? '' ] as $raw ) {
			if ( '' !== trim( (string) $raw ) && '' !== ( $md = class_exists( 'Xophz_Compass_Markdown' ) ? trim( Xophz_Compass_Markdown::from_html( (string) $raw ) ) : self::clean_plain_text( (string) $raw ) ) ) {
				$parts[] = $md;
			}
		}
		return implode( "\n\n", array_unique( $parts ) );
	}

	protected static function format_product_line( array $item, string $lead_sep = ' | ' ): string {
		$meta = array_values( array_filter( [ self::format_price_summary( $item ), $item['availability'], '' !== $item['sku'] ? 'SKU: ' . $item['sku'] : '', ! empty( $item['categories'] ) ? implode( ' > ', $item['categories'] ) : '' ] ) );
		$tail = ' | ' === $lead_sep ? implode( ' | ', $meta ) : $meta[0] . ' (' . implode( ', ', array_slice( $meta, 1 ) ) . ')';
		return "- [{$item['name']}]({$item['url']}){$lead_sep}{$tail}";
	}

	protected static function render_frontmatter( array $data ): string {
		if ( class_exists( 'Xophz_Compass_Markdown' ) ) {
			return Xophz_Compass_Markdown::render_yaml_frontmatter( $data );
		}
		$esc = fn( string $v ): string => ( false !== strpos( $v, "\n" ) || false !== strpos( $v, ':' ) || false !== strpos( $v, '#' ) || false !== strpos( $v, '"' ) ) ? '"' . str_replace( '"', '\\"', $v ) . '"' : $v;
		$out = array_map( fn( string $k, $v ): string => is_array( $v ) ? $k . ":\n" . implode( "\n", array_map( fn( $i ) => '  - ' . $esc( (string) $i ), $v ) ) : "{$k}: " . $esc( (string) $v ), array_keys( $data ), $data );
		return "---\n" . implode( "\n", $out ) . "\n---";
	}
}
