<?php
/**
 * Pegasus Boots AI Governance & Robots Engine.
 * Configures fine-grained access rules for AI retrieval bots, multi-sitemap injection,
 * and per-domain overrides across WordPress multisite / multi-network blogs.
 *
 * @package    Xophz_Compass_Pegasus_Boots
 * @subpackage Xophz_Compass_Pegasus_Boots/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Pegasus_Boots_Robots {

	/**
	 * Option name for per-blog Pegasus Boots settings.
	 */
	const OPTION_KEY = 'xophz_pegasus_boots_settings';

	/**
	 * Register hooks.
	 */
	public function init(): void {
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 99, 2 );
		add_action( 'init', array( $this, 'maybe_strip_rsd_link' ), 20 );
	}

	/**
	 * Remove obsolete RSD / XML-RPC discovery link from wp_head to prevent crawler 403s.
	 */
	public function maybe_strip_rsd_link(): void {
		$settings       = $this->get_blog_settings();
		$strip_rsd_link = isset( $settings['strip_rsd_link'] ) ? (bool) $settings['strip_rsd_link'] : true;
		if ( ! $strip_rsd_link ) {
			return;
		}

		remove_action( 'wp_head', 'rsd_link' );
	}

	/**
	 * Filter virtual robots.txt output per blog and per mapped domain.
	 *
	 * @param string $output Current robots.txt content.
	 * @param bool   $public Whether site is public.
	 * @return string
	 */
	public function filter_robots_txt( string $output, bool $public ): string {
		if ( ! $public ) {
			return $output;
		}

		$settings = $this->get_blog_settings();
		$override = $this->resolve_domain_override( $settings, $this->resolve_current_host() );
		if ( ! empty( $override['disallow_all'] ) ) {
			return "User-agent: *\nDisallow: /\n";
		}

		return $this->generate_directives( $settings, $output );
	}

	/**
	 * Assemble full robots.txt directives (custom rules, AI governance, and sitemaps).
	 *
	 * @param array<string, mixed> $settings
	 * @param string               $existing_output
	 * @return string
	 */
	public function generate_directives( array $settings = array(), string $existing_output = '' ): string {
		$override = $this->resolve_domain_override( $settings, $this->resolve_current_host() );
		$sections = array();

		$base_output = trim( $existing_output );
		if ( '' !== $base_output ) {
			$sections[] = $base_output;
		}

		$global_custom = isset( $settings['robots_custom_rules'] ) ? (string) $settings['robots_custom_rules'] : '';
		$formatted_global = $this->format_custom_rules_block( $global_custom );
		if ( '' !== $formatted_global ) {
			$sections[] = $formatted_global;
		}

		$host_custom    = isset( $override['custom_rules'] ) ? (string) $override['custom_rules'] : '';
		$formatted_host = $this->format_custom_rules_block( $host_custom );
		if ( '' !== $formatted_host ) {
			$sections[] = $formatted_host;
		}

		$is_governance_enabled = isset( $settings['robots_governance_enabled'] ) ? (bool) $settings['robots_governance_enabled'] : true;
		if ( $is_governance_enabled ) {
			$sections[] = $this->generate_ai_directives( $settings );
		}

		$sitemaps = $this->resolve_sitemaps( $settings, $override, $existing_output );
		if ( ! empty( $sitemaps ) ) {
			$sitemap_lines = array();
			foreach ( $sitemaps as $sitemap_url ) {
				$sitemap_lines[] = 'Sitemap: ' . $sitemap_url;
			}
			$sections[] = implode( "\n", $sitemap_lines );
		}

		if ( empty( $sections ) ) {
			return '';
		}

		return implode( "\n\n", $sections ) . "\n";
	}

	/**
	 * Resolve deduplicated sitemap URLs to append for the current blog and host.
	 *
	 * @param array<string, mixed>      $settings
	 * @param array<string, mixed>|null $override
	 * @param string                    $existing_output
	 * @return array<int, string>
	 */
	public function resolve_sitemaps( array $settings = array(), ?array $override = null, string $existing_output = '' ): array {
		if ( null === $override ) {
			$override = $this->resolve_domain_override( $settings, $this->resolve_current_host() );
		}

		$sitemaps_enabled      = isset( $settings['robots_sitemaps_enabled'] ) ? (bool) $settings['robots_sitemaps_enabled'] : true;
		$has_override_sitemaps = is_array( $override ) && ! empty( $override['sitemaps'] ) && is_array( $override['sitemaps'] );

		$candidates = array();
		if ( $has_override_sitemaps ) {
			$candidates = $override['sitemaps'];
		} elseif ( $sitemaps_enabled ) {
			$candidates = $this->detect_active_sitemaps();
			if ( ! empty( $settings['robots_extra_sitemaps'] ) && is_array( $settings['robots_extra_sitemaps'] ) ) {
				$candidates = array_merge( $candidates, $settings['robots_extra_sitemaps'] );
			}
		}

		if ( empty( $candidates ) ) {
			return array();
		}

		$seen = $this->extract_existing_sitemap_keys( $existing_output );
		$resolved = array();

		foreach ( $candidates as $candidate ) {
			if ( ! is_string( $candidate ) ) {
				continue;
			}
			$normalized = $this->normalize_sitemap_url( $candidate );
			if ( '' === $normalized ) {
				continue;
			}
			$key = strtolower( $normalized );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$resolved[]   = $normalized;
		}

		return $resolved;
	}

	/**
	 * Detect active XML sitemap index URLs for the current blog.
	 *
	 * @return array<int, string>
	 */
	public function detect_active_sitemaps(): array {
		$sitemaps = array();

		if ( class_exists( '\SmartCrawl\Settings' ) && method_exists( '\SmartCrawl\Settings', 'get_setting' ) && \SmartCrawl\Settings::get_setting( 'sitemap' ) ) {
			$sitemaps[] = home_url( '/sitemap.xml' );
		} elseif ( function_exists( 'wp_sitemaps_get_server' ) ) {
			$server = wp_sitemaps_get_server();
			if ( $server && method_exists( $server, 'sitemaps_enabled' ) && $server->sitemaps_enabled() ) {
				$sitemaps[] = home_url( '/wp-sitemap.xml' );
			}
		}

		$filtered = apply_filters( 'pegasus_boots_detected_sitemaps', $sitemaps );
		return is_array( $filtered ) ? $filtered : $sitemaps;
	}

	/**
	 * Normalize a sitemap URL or site-relative path into an absolute http/https URL.
	 *
	 * @param string $entry
	 * @return string
	 */
	public function normalize_sitemap_url( string $entry ): string {
		$clean = trim( $entry );
		if ( '' === $clean || preg_match( '/[\r\n\x00-\x1f]/', $clean ) ) {
			return '';
		}

		if ( 0 === strpos( $clean, '/' ) && 0 !== strpos( $clean, '//' ) ) {
			$clean = home_url( $clean );
		}

		$url    = esc_url_raw( $clean, array( 'http', 'https' ) );
		$scheme = $url ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
		if ( ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Build AI directives string.
	 *
	 * @param array<string, mixed> $settings
	 * @return string
	 */
	public function generate_ai_directives( array $settings = array() ): string {
		$rules = isset( $settings['robots_ai_rules'] ) && is_array( $settings['robots_ai_rules'] )
			? $settings['robots_ai_rules']
			: $this->get_default_rules();

		$lines = array(
			'# START Pegasus Boots AI Governance',
			'Allow: /llms.txt',
			'Allow: /llms-full.txt',
			'',
		);

		foreach ( $rules as $bot_slug => $action ) {
			$ua_name = $this->resolve_user_agent_name( $bot_slug );
			if ( empty( $ua_name ) ) {
				continue;
			}

			$lines[] = 'User-agent: ' . $ua_name;
			if ( 'disallow' === $action ) {
				$lines[] = 'Disallow: /';
			} else {
				$lines[] = 'Allow: /';
			}
			$lines[] = '';
		}

		$lines[] = '# END Pegasus Boots AI Governance';

		return implode( "\n", $lines );
	}

	/**
	 * Default governance rules: Allow citation retrieval bots, disallow heavy training scrapers.
	 *
	 * @return array<string, string>
	 */
	public function get_default_rules(): array {
		return array(
			'perplexitybot'      => 'allow',
			'gptbot'             => 'allow',
			'chatgpt-user'       => 'allow',
			'claudebot'          => 'allow',
			'google-extended'    => 'allow',
			'applebot-extended'  => 'allow',
			'amazonbot'          => 'allow',
			'meta-externalagent' => 'allow',
			'bytespider'         => 'disallow',
			'ccbot'              => 'disallow',
			'diffbot'            => 'disallow',
			'cohere-ai'          => 'disallow',
		);
	}

	/**
	 * Map slug to official User-Agent string.
	 *
	 * @param string $slug
	 * @return string
	 */
	protected function resolve_user_agent_name( string $slug ): string {
		if ( class_exists( 'Xophz_Compass_AI_Detector' ) ) {
			$catalog = Xophz_Compass_AI_Detector::get_known_bots();
			if ( isset( $catalog[ $slug ]['name'] ) ) {
				return $catalog[ $slug ]['name'];
			}
		}

		return ucfirst( $slug );
	}

	/**
	 * Read per-blog Pegasus Boots settings safely.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_blog_settings(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Resolve normalized current hostname without port.
	 *
	 * @return string
	 */
	protected function resolve_current_host(): string {
		$raw_host = isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '';
		$host     = strtolower( trim( (string) preg_replace( '/:\d+$/', '', $raw_host ) ) );
		if ( '' !== $host ) {
			return $host;
		}

		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Resolve host-specific override config if present.
	 *
	 * @param array<string, mixed> $settings
	 * @param string               $host
	 * @return array<string, mixed>
	 */
	protected function resolve_domain_override( array $settings, string $host ): array {
		if ( '' === $host || empty( $settings['robots_domain_overrides'] ) || ! is_array( $settings['robots_domain_overrides'] ) ) {
			return array();
		}

		$overrides = array_change_key_case( $settings['robots_domain_overrides'], CASE_LOWER );
		if ( isset( $overrides[ $host ] ) && is_array( $overrides[ $host ] ) ) {
			return $overrides[ $host ];
		}

		return array();
	}

	/**
	 * Format custom rules block, ensuring rules start under User-agent: * if omitted.
	 *
	 * @param string $raw_rules
	 * @return string
	 */
	protected function format_custom_rules_block( string $raw_rules ): string {
		$normalized = str_replace( array( "\r\n", "\r" ), "\n", $raw_rules );
		$trimmed    = trim( $normalized );
		if ( '' === $trimmed ) {
			return '';
		}

		$lines           = explode( "\n", $trimmed );
		$starts_with_ua  = false;
		foreach ( $lines as $line ) {
			$line_trimmed = trim( $line );
			if ( '' === $line_trimmed || 0 === strpos( $line_trimmed, '#' ) ) {
				continue;
			}
			$starts_with_ua = 1 === preg_match( '/^user-agent\s*:/i', $line_trimmed );
			break;
		}

		if ( ! $starts_with_ua ) {
			return "User-agent: *\n" . $trimmed;
		}

		return $trimmed;
	}

	/**
	 * Extract lowercase keys for any Sitemap: directives already present in output.
	 *
	 * @param string $existing_output
	 * @return array<string, bool>
	 */
	protected function extract_existing_sitemap_keys( string $existing_output ): array {
		if ( '' === $existing_output ) {
			return array();
		}

		$seen = array();
		if ( preg_match_all( '/^\s*Sitemap:\s*(\S+)/im', $existing_output, $matches ) ) {
			foreach ( $matches[1] as $existing_url ) {
				$seen[ strtolower( trim( $existing_url ) ) ] = true;
			}
		}

		return $seen;
	}
}
