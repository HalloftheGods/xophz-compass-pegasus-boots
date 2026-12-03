# Changelog

All notable changes to Xophz PegaSEOus Boots are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2026-12-03]

### Added
- Multi-network `robots.txt` sitemap auto-detection, multiple `robots_extra_sitemaps` per blog, `robots_custom_rules`, and `robots_domain_overrides` per mapped hostname (`includes/class-pegasus-boots-robots.php`, `includes/class-pegasus-boots-rest.php`).
- Automatic `wp_head` removal of obsolete `rsd_link` (`strip_rsd_link`, default `true`) to eliminate crawler 403 responses against blocked `/xmlrpc.php?rsd`.
- Standalone CLI unit test suite for multi-network `robots.txt` and `/llms.txt` canonical redirect prevention (`tests/unit/robots-test.php`).

### Fixed
- Prevented WordPress `redirect_canonical` from 301-redirecting `/llms.txt` and `/llms-full.txt` to trailing-slash URLs (`includes/class-pegasus-boots-llms.php`).
