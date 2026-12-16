# Changelog

All notable changes to Xophz PegaSEOus Boots are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2026-12-15]

### Added
- WooCommerce GEO adapter (`includes/class-pegasus-boots-commerce.php`) rendering `type: Product` and `type: ProductCatalog` Markdown with live price, SKU, GTIN, stock availability, categories, attributes, store pickup locations, and shipping zones.
- Product-aware `/llms.txt` and `/llms-full.txt` generation (`includes/class-pegasus-boots-llms.php`) honoring `llms_post_types` (`page`, `post`, `product`, and public CPTs), active XML sitemap links, transactional page exclusions, shortcode stripping, and entity decoding.
- `Store` `PostalAddress` + `WebSite` nodes and legacy `Xophz_Compass_Public::inject_aeo_json_ld` deduplication (`includes/class-pegasus-boots-schema.php`), skipping `Article` emission on `product`, front page, `shop`, and transactional pages.
- Standalone unit test suite (`tests/unit/geo-commerce-test.php`) covering product/archive Markdown, manifests, schema deduplication, negotiator routing, and telemetry format logging.

### Fixed
- Unified Markdown detection via `Xophz_Compass_Pegasus_Boots_Negotiator::should_serve_markdown()` (`includes/class-pegasus-boots-negotiator.php`, `includes/class-pegasus-boots-telemetry.php`) so auto-Markdown AI bot hits accurately record `format: markdown`.

## [2026-12-03]

### Added
- Multi-network `robots.txt` sitemap auto-detection, multiple `robots_extra_sitemaps` per blog, `robots_custom_rules`, and `robots_domain_overrides` per mapped hostname (`includes/class-pegasus-boots-robots.php`, `includes/class-pegasus-boots-rest.php`).
- Automatic `wp_head` removal of obsolete `rsd_link` (`strip_rsd_link`, default `true`) to eliminate crawler 403 responses against blocked `/xmlrpc.php?rsd`.
- Standalone CLI unit test suite for multi-network `robots.txt` and `/llms.txt` canonical redirect prevention (`tests/unit/robots-test.php`).

### Fixed
- Prevented WordPress `redirect_canonical` from 301-redirecting `/llms.txt` and `/llms-full.txt` to trailing-slash URLs (`includes/class-pegasus-boots-llms.php`).
