<?php
/**
 * Pegasus Boots Markdown Content Negotiator.
 * Dynamically streams clean Markdown directly to AI engines and markdown-enabled user agents.
 *
 * @package    Xophz_Compass_Pegasus_Boots
 * @subpackage Xophz_Compass_Pegasus_Boots/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Pegasus_Boots_Negotiator {

	/**
	 * Register hooks.
	 */
	public function init(): void {
		add_action( 'template_redirect', array( $this, 'negotiate_content' ), 5 );
	}

	/**
	 * Determine whether the active request should stream Markdown instead of HTML.
	 *
	 * @param array<string, mixed>|null $settings Optional preloaded settings array.
	 */
	public static function should_serve_markdown( ?array $settings = null ): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}

		if ( null === $settings ) {
			$raw      = get_option( 'xophz_pegasus_boots_settings', array() );
			$settings = is_array( $raw ) ? $raw : array();
		}

		$is_negotiation_enabled = isset( $settings['markdown_negotiation_enabled'] ) ? (bool) $settings['markdown_negotiation_enabled'] : true;
		if ( ! $is_negotiation_enabled ) {
			return false;
		}

		$has_commerce     = class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' );
		$is_archive       = $has_commerce && Xophz_Compass_Pegasus_Boots_Commerce::is_catalog_archive();
		$post             = is_singular() ? get_queried_object() : null;
		$is_transactional = ( $post instanceof WP_Post ) && $has_commerce && Xophz_Compass_Pegasus_Boots_Commerce::is_transactional_page( $post );
		$is_negotiable    = $is_archive || ( is_singular() && ( $post instanceof WP_Post ) && ! $is_transactional );
		if ( ! $is_negotiable ) {
			return false;
		}

		$auto_for_ai = isset( $settings['markdown_auto_for_ai'] ) ? (bool) $settings['markdown_auto_for_ai'] : true;
		$is_ai_bot   = class_exists( 'Xophz_Compass_AI_Detector' ) && Xophz_Compass_AI_Detector::is_ai_bot();
		$wants_md    = class_exists( 'Xophz_Compass_AI_Detector' ) && Xophz_Compass_AI_Detector::wants_markdown();

		return $wants_md || ( $auto_for_ai && $is_ai_bot );
	}

	/**
	 * Evaluate incoming request for Markdown content delivery.
	 */
	public function negotiate_content(): void {
		$raw      = get_option( 'xophz_pegasus_boots_settings', array() );
		$settings = is_array( $raw ) ? $raw : array();
		if ( ! self::should_serve_markdown( $settings ) ) {
			return;
		}

		$has_commerce = class_exists( 'Xophz_Compass_Pegasus_Boots_Commerce' );
		if ( $has_commerce && Xophz_Compass_Pegasus_Boots_Commerce::is_catalog_archive() ) {
			$markdown = Xophz_Compass_Pegasus_Boots_Commerce::render_catalog_archive_markdown();
		} else {
			$post = get_queried_object();
			if ( ! ( $post instanceof WP_Post ) ) {
				return;
			}
			$is_wc_product = 'product' === $post->post_type && $has_commerce && Xophz_Compass_Pegasus_Boots_Commerce::is_woocommerce_active();
			if ( $is_wc_product ) {
				$markdown = Xophz_Compass_Pegasus_Boots_Commerce::render_product_markdown( $post );
			} elseif ( class_exists( 'Xophz_Compass_Markdown' ) ) {
				$markdown = Xophz_Compass_Markdown::from_post( $post );
			} else {
				$markdown = '# ' . wp_strip_all_tags( $post->post_title ) . "\n\n" . wp_strip_all_tags( $post->post_content ) . "\n";
			}
		}

		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Markdown-Stream: compass-pegasus-boots' );
		header( 'Vary: Accept, User-Agent' );
		echo $markdown;

		exit;
	}
}
