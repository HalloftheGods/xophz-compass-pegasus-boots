<?php
/**
 * Pegasus Boots Knowledge Graph & Schema.org Injector.
 * Generates rich JSON-LD graph schema for generative search engine indexing.
 *
 * @package    Xophz_Compass_Pegasus_Boots
 * @subpackage Xophz_Compass_Pegasus_Boots/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Pegasus_Boots_Schema {

	/**
	 * Register hooks.
	 */
	public function init(): void {
		add_action( 'wp_head', array( $this, 'suppress_legacy_compass_schema' ), 1 );
		add_action( 'wp_head', array( $this, 'inject_schema_graph' ), 2 );
	}

	/**
	 * Unhook legacy Xophz_Compass_Public::inject_aeo_json_ld when Pegasus entity graph is enabled.
	 */
	public function suppress_legacy_compass_schema(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$settings   = get_option( 'xophz_pegasus_boots_settings', array() );
		$is_enabled = isset( $settings['schema_entities_enabled'] ) ? (bool) $settings['schema_entities_enabled'] : true;
		if ( ! $is_enabled ) {
			return;
		}

		global $wp_filter;
		if ( empty( $wp_filter['wp_head'] ) || empty( $wp_filter['wp_head']->callbacks ) || ! is_array( $wp_filter['wp_head']->callbacks ) ) {
			return;
		}

		foreach ( $wp_filter['wp_head']->callbacks as $priority => $callbacks ) {
			if ( ! is_array( $callbacks ) ) {
				continue;
			}
			foreach ( $callbacks as $cb ) {
				$fn = $cb['function'] ?? null;
				if ( is_array( $fn ) && isset( $fn[0], $fn[1] ) && is_object( $fn[0] ) && is_a( $fn[0], 'Xophz_Compass_Public' ) && 'inject_aeo_json_ld' === $fn[1] ) {
					remove_action( 'wp_head', $fn, (int) $priority );
				}
			}
		}
	}

	/**
	 * Build Schema.org @graph nodes for the current request.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<int, array<string, mixed>>
	 */
	public function build_schema_graph( array $settings = array() ): array {
		$graph     = array();
		$site_url  = home_url( '/' );
		$site_name = get_bloginfo( 'name' );
		$same_as   = isset( $settings['same_as_links'] ) && is_array( $settings['same_as_links'] )
			? array_filter( array_map( 'esc_url_raw', $settings['same_as_links'] ) )
			: array();

		$has_commerce = class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' );
		$address      = $has_commerce ? Xophz_Compass_Pegasus_Boots_Commerce::get_store_address() : array();

		$org_id     = $site_url . '#organization';
		$org_schema = array(
			'@type' => ! empty( $address ) ? array( 'Organization', 'Store' ) : 'Organization',
			'@id'   => $org_id,
			'name'  => $site_name,
			'url'   => $site_url,
		);

		if ( ! empty( $address ) ) {
			$street = trim( ( $address['street'] ?? '' ) . ( ! empty( $address['street_2'] ) ? ' ' . $address['street_2'] : '' ) );
			$postal = array_filter( array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $street,
				'addressLocality' => $address['city'] ?? '',
				'addressRegion'   => $address['state'] ?? '',
				'postalCode'      => $address['postcode'] ?? '',
				'addressCountry'  => $address['country'] ?? '',
			) );
			if ( count( $postal ) > 1 ) {
				$org_schema['address'] = $postal;
			}
		}

		if ( ! empty( $same_as ) ) {
			$org_schema['sameAs'] = array_values( $same_as );
		}

		$graph[] = $org_schema;
		$graph[] = array(
			'@type'     => 'WebSite',
			'@id'       => $site_url . '#website',
			'url'       => $site_url,
			'name'      => $site_name,
			'publisher' => array( '@id' => $org_id ),
		);

		if ( is_singular() ) {
			$post         = get_queried_object();
			$is_front     = function_exists( 'is_front_page' ) && is_front_page();
			$is_product   = ( $post instanceof WP_Post ) && 'product' === $post->post_type;
			$is_wc_page   = ( $post instanceof WP_Post ) && $has_commerce && (
				Xophz_Compass_Pegasus_Boots_Commerce::is_transactional_page( $post ) ||
				Xophz_Compass_Pegasus_Boots_Commerce::is_shop_page( $post )
			);

			if ( $post instanceof WP_Post && ! $is_front && ! $is_product && ! $is_wc_page ) {
				$permalink   = get_permalink( $post );
				$author_name = (string) get_the_author_meta( 'display_name', $post->post_author );
				$author_url  = (string) get_author_posts_url( $post->post_author );

				$article_schema = array(
					'@type'            => 'Article',
					'@id'              => $permalink . '#article',
					'isPartOf'         => array( '@id' => $site_url . '#website' ),
					'headline'         => wp_strip_all_tags( $post->post_title ),
					'datePublished'    => get_the_date( 'c', $post ),
					'dateModified'     => get_the_modified_date( 'c', $post ),
					'mainEntityOfPage' => $permalink,
					'publisher'        => array( '@id' => $org_id ),
				);

				if ( '' !== trim( $author_name ) ) {
					$author_node = array(
						'@type' => 'Person',
						'name'  => $author_name,
					);
					if ( '' !== trim( $author_url ) ) {
						$author_node['url'] = $author_url;
					}
					$article_schema['author'] = $author_node;
				}

				if ( ! empty( $post->post_excerpt ) ) {
					$article_schema['description'] = wp_strip_all_tags( $post->post_excerpt );
				}

				$article_schema['speakable'] = array(
					'@type'       => 'SpeakableSpecification',
					'cssSelector' => array( 'h1', '.direct-answer', '.entry-summary', 'article p:first-of-type' ),
				);

				$graph[] = $article_schema;
			}
		}

		return $graph;
	}

	/**
	 * Render JSON-LD script block.
	 */
	public function inject_schema_graph(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$settings   = get_option( 'xophz_pegasus_boots_settings', array() );
		$is_enabled = isset( $settings['schema_entities_enabled'] ) ? (bool) $settings['schema_entities_enabled'] : true;
		if ( ! $is_enabled ) {
			return;
		}

		$graph = $this->build_schema_graph( is_array( $settings ) ? $settings : array() );
		if ( empty( $graph ) ) {
			return;
		}

		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		echo "\n<!-- Pegasus Boots GEO Knowledge Graph -->\n";
		echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . "</script>\n";
		echo "<!-- /Pegasus Boots GEO Knowledge Graph -->\n\n";
	}
}
