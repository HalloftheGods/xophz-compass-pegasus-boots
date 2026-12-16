<?php
/**
 * Pegasus Boots LLMS.txt Protocol Engine.
 * Serves dynamic /llms.txt and /llms-full.txt manifests for AI search engines and LLM crawlers.
 *
 * @package    Xophz_Compass_Pegasus_Boots
 * @subpackage Xophz_Compass_Pegasus_Boots/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Pegasus_Boots_LLMS {

	/**
	 * Settings option name.
	 */
	const OPTION_KEY = 'xophz_pegasus_boots_settings';

	/**
	 * Register hooks.
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_filter( 'redirect_canonical', array( $this, 'prevent_canonical_redirect' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'handle_request' ), 5 );
	}

	/**
	 * Prevent WordPress canonical trailing-slash redirect on /llms.txt and /llms-full.txt.
	 *
	 * @param string|false $redirect_url  Proposed redirect URL or false.
	 * @param string       $requested_url Original requested URL.
	 * @return string|false
	 */
	public function prevent_canonical_redirect( $redirect_url, $requested_url ) {
		if ( ! empty( get_query_var( 'pegasus_boots_llms' ) ) || ! empty( get_query_var( 'pegasus_boots_llms_full' ) ) ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Add rewrite rules for /llms.txt and /llms-full.txt.
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?pegasus_boots_llms=1', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?pegasus_boots_llms_full=1', 'top' );
	}

	/**
	 * Register query variables with WordPress.
	 *
	 * @param array<string> $vars Existing query vars.
	 * @return array<string>
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = 'pegasus_boots_llms';
		$vars[] = 'pegasus_boots_llms_full';
		return $vars;
	}

	/**
	 * Intercept template redirection to serve llms manifests.
	 */
	public function handle_request(): void {
		$is_llms      = get_query_var( 'pegasus_boots_llms' );
		$is_llms_full = get_query_var( 'pegasus_boots_llms_full' );

		if ( empty( $is_llms ) && empty( $is_llms_full ) ) {
			return;
		}

		$settings = get_option( self::OPTION_KEY, array() );
		$is_enabled = isset( $settings['llms_enabled'] ) ? (bool) $settings['llms_enabled'] : true;

		if ( ! $is_enabled ) {
			status_header( 404 );
			nocache_headers();
			echo "# LLMS Manifest Disabled\n";
			exit;
		}

		// Set content type and cache headers
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );

		if ( ! empty( $is_llms_full ) ) {
			echo $this->generate_full_manifest( $settings );
		} else {
			echo $this->generate_standard_manifest( $settings );
		}
		exit;
	}

	/**
	 * Generate standard /llms.txt manifest.
	 *
	 * @param array<string, mixed> $settings
	 * @return string
	 */
	public function generate_standard_manifest( array $settings = array() ): string {
		$site_name = $this->clean_text( (string) get_bloginfo( 'name' ) );
		$site_desc = $this->clean_text( (string) get_bloginfo( 'description' ) );

		$output = '# ' . $site_name . "\n\n";
		if ( '' !== $site_desc ) {
			$output .= '> ' . $site_desc . "\n\n";
		}

		$notes = isset( $settings['llms_notes'] ) ? $this->clean_text( (string) $settings['llms_notes'] ) : '';
		if ( '' !== $notes ) {
			$output .= "## Information for LLMs\n\n";
			$output .= $notes . "\n\n";
		}

		$excluded_ids = $this->get_excluded_page_ids();
		$pages        = get_pages( array(
			'number'      => 25,
			'sort_column' => 'menu_order,post_title',
			'post_status' => 'publish',
		) );

		$core_lines = array();
		foreach ( (array) $pages as $page ) {
			if ( ! ( $page instanceof WP_Post ) || in_array( (int) $page->ID, $excluded_ids, true ) ) {
				continue;
			}
			$title    = $this->clean_text( (string) $page->post_title );
			$link     = esc_url_raw( (string) get_permalink( $page ) );
			$raw_desc = ! empty( $page->post_excerpt ) ? (string) $page->post_excerpt : (string) $page->post_content;
			$desc     = wp_trim_words( $this->clean_text( $raw_desc ), 20, '...' );
			$core_lines[] = '' !== $desc
				? "- [{$title}]({$link}): {$desc}"
				: "- [{$title}]({$link})";
			if ( count( $core_lines ) >= 15 ) {
				break;
			}
		}

		if ( ! empty( $core_lines ) ) {
			$output .= "## Core Navigation & Documents\n\n";
			$output .= implode( "\n", $core_lines ) . "\n\n";
		}

		$post_types = isset( $settings['llms_post_types'] ) && is_array( $settings['llms_post_types'] )
			? $settings['llms_post_types']
			: array( 'post' );

		$has_commerce = class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' ) && Xophz_Compass_Pegasus_Boots_Commerce::is_woocommerce_active();
		if ( $has_commerce && in_array( 'product', $post_types, true ) ) {
			$catalog_sections = Xophz_Compass_Pegasus_Boots_Commerce::render_llms_catalog_sections( 50 );
			if ( '' !== $catalog_sections ) {
				$output .= $catalog_sections . "\n";
			}
		}

		if ( in_array( 'post', $post_types, true ) ) {
			$posts = get_posts( array(
				'post_type'   => 'post',
				'numberposts' => 20,
				'post_status' => 'publish',
			) );
			if ( ! empty( $posts ) ) {
				$output .= "## Articles & Insights\n\n";
				foreach ( $posts as $post ) {
					$output .= $this->format_standard_post_line( $post ) . "\n";
				}
				$output .= "\n";
			}
		}

		foreach ( $post_types as $pt ) {
			if ( in_array( $pt, array( 'page', 'post', 'product' ), true ) ) {
				continue;
			}
			$cpt_posts = get_posts( array(
				'post_type'   => $pt,
				'numberposts' => 20,
				'post_status' => 'publish',
			) );
			if ( empty( $cpt_posts ) ) {
				continue;
			}
			$output .= '## ' . $this->resolve_post_type_heading( (string) $pt ) . "\n\n";
			foreach ( $cpt_posts as $cpt_post ) {
				$output .= $this->format_standard_post_line( $cpt_post ) . "\n";
			}
			$output .= "\n";
		}

		$output .= "## Full Content Manifest\n\n";
		$output .= '- [Full Deep Manifest](' . esc_url_raw( home_url( '/llms-full.txt' ) ) . "): Comprehensive plain text markdown feed.\n";
		if ( class_exists( 'Xophz_Compass_Pegasus_Boots_Robots' ) ) {
			$robots   = new Xophz_Compass_Pegasus_Boots_Robots();
			$sitemaps = $robots->detect_active_sitemaps();
			foreach ( $sitemaps as $sitemap_url ) {
				$output .= '- [XML Sitemap](' . esc_url_raw( $sitemap_url ) . "): Machine-readable sitemap index.\n";
			}
		}

		return $output;
	}

	/**
	 * Generate deep /llms-full.txt manifest.
	 *
	 * @param array<string, mixed> $settings
	 * @return string
	 */
	public function generate_full_manifest( array $settings = array() ): string {
		$site_name = $this->clean_text( (string) get_bloginfo( 'name' ) );
		$output    = '# ' . $site_name . " (Full Deep Manifest)\n\n";

		$notes = isset( $settings['llms_notes'] ) ? $this->clean_text( (string) $settings['llms_notes'] ) : '';
		if ( '' !== $notes ) {
			$output .= "## Information for LLMs\n\n" . $notes . "\n\n";
		}

		$has_commerce = class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' ) && Xophz_Compass_Pegasus_Boots_Commerce::is_woocommerce_active();
		if ( $has_commerce ) {
			$fulfillment = Xophz_Compass_Pegasus_Boots_Commerce::render_fulfillment_markdown();
			if ( '' !== $fulfillment ) {
				$output .= "## Store, Pickup & Shipping\n\n" . $fulfillment . "\n\n";
			}
		}

		$post_types   = isset( $settings['llms_post_types'] ) && is_array( $settings['llms_post_types'] )
			? $settings['llms_post_types']
			: array( 'post' );
		$excluded_ids = $this->get_excluded_page_ids();

		if ( in_array( 'page', $post_types, true ) ) {
			$pages = get_pages( array(
				'number'      => 30,
				'sort_column' => 'menu_order,post_title',
				'post_status' => 'publish',
			) );
			$rendered_pages = array();
			foreach ( (array) $pages as $page ) {
				if ( ! ( $page instanceof WP_Post ) || in_array( (int) $page->ID, $excluded_ids, true ) ) {
					continue;
				}
				$rendered_pages[] = $this->render_full_entry( $page );
			}
			if ( ! empty( $rendered_pages ) ) {
				$output .= "## Pages\n\n" . implode( "\n\n", $rendered_pages ) . "\n\n";
			}
		}

		if ( in_array( 'post', $post_types, true ) ) {
			$posts = get_posts( array(
				'post_type'   => 'post',
				'numberposts' => 30,
				'post_status' => 'publish',
			) );
			if ( ! empty( $posts ) ) {
				$output .= "## Articles & Insights\n\n";
				foreach ( $posts as $post ) {
					$output .= $this->render_full_entry( $post ) . "\n\n";
				}
			}
		}

		if ( $has_commerce && in_array( 'product', $post_types, true ) ) {
			$products_md = Xophz_Compass_Pegasus_Boots_Commerce::render_llms_full_products( 200 );
			if ( '' !== $products_md ) {
				$output .= $products_md . "\n";
			}
		}

		foreach ( $post_types as $pt ) {
			if ( in_array( $pt, array( 'page', 'post', 'product' ), true ) ) {
				continue;
			}
			$cpt_posts = get_posts( array(
				'post_type'   => $pt,
				'numberposts' => 30,
				'post_status' => 'publish',
			) );
			if ( empty( $cpt_posts ) ) {
				continue;
			}
			$output .= '## ' . $this->resolve_post_type_heading( (string) $pt ) . "\n\n";
			foreach ( $cpt_posts as $cpt_post ) {
				$output .= $this->render_full_entry( $cpt_post ) . "\n\n";
			}
		}

		return $output;
	}

	/**
	 * @return array<int, int>
	 */
	protected function get_excluded_page_ids(): array {
		if ( class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' ) ) {
			return Xophz_Compass_Pegasus_Boots_Commerce::get_transactional_page_ids();
		}

		return array();
	}

	protected function clean_text( string $text ): string {
		if ( class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' ) ) {
			return Xophz_Compass_Pegasus_Boots_Commerce::clean_plain_text( $text );
		}

		$plain = wp_strip_all_tags( $text );
		return trim( html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	protected function format_standard_post_line( WP_Post $post ): string {
		$title = $this->clean_text( (string) $post->post_title );
		$link  = esc_url_raw( (string) get_permalink( $post ) );
		$raw   = ! empty( $post->post_excerpt ) ? (string) $post->post_excerpt : (string) $post->post_content;
		$desc  = wp_trim_words( $this->clean_text( $raw ), 20, '...' );

		return '' !== $desc ? "- [{$title}]({$link}): {$desc}" : "- [{$title}]({$link})";
	}

	protected function render_full_entry( WP_Post $post ): string {
		$title = $this->clean_text( (string) $post->post_title );
		$link  = esc_url_raw( (string) get_permalink( $post ) );
		$body  = class_exists( 'Xophz_Compass_Markdown' )
			? Xophz_Compass_Markdown::from_post( $post )
			: $this->clean_text( (string) $post->post_content );

		return "---\n### {$title}\nURL: {$link}\n\n{$body}";
	}

	protected function resolve_post_type_heading( string $post_type ): string {
		if ( function_exists( 'get_post_type_object' ) ) {
			$obj = get_post_type_object( $post_type );
			if ( $obj && isset( $obj->labels->name ) && '' !== (string) $obj->labels->name ) {
				return $this->clean_text( (string) $obj->labels->name );
			}
		}

		return ucwords( str_replace( array( '-', '_' ), ' ', $post_type ) );
	}
}
