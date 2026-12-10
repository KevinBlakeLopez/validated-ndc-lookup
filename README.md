# Validated NDC Lookup

An editor-only WordPress plugin that lets content editors look up FDA National Drug Codes (NDC) from the block editor sidebar against the [openFDA NDC Directory API](https://open.fda.gov/apis/drug/ndc/) — brand and generic name, labeler, dosage form, active ingredients, package sizes, and marketing/listing dates — so they can verify product copy without leaving the editor.

Nothing is written to post content, post meta, or the published front end.

> **Disclaimer:** Validated NDC Lookup is **not affiliated with or endorsed by the U.S. Food and Drug Administration (FDA)**. Data comes from openFDA, may lag or be incomplete, and must not be relied upon for clinical or medical decisions.

## Screenshots

| Block-editor sidebar panel (live openFDA lookup) | Settings page |
| --- | --- |
| ![Editor sidebar panel](docs/screenshots/editor-panel-found.png) | ![Settings page](docs/screenshots/settings-page.png) |

## Key Design Choices

- **Settings API (`src/class-validated-ndc-settings.php`):** Registered under **Settings -> Validated NDC Lookup** (`manage_options`).
  - Optional openFDA API key stored in `validated_ndc_api_key` with `autoload` disabled (`off`), never echoed back in HTML, never passed to JavaScript, and never returned in REST responses or `source_url`.
  - Configurable found-result cache TTL (`validated_ndc_cache_ttl`, default `86400`s / 24h, clamped to `300`–`604800`s).
  - Configurable block-editor post types (`validated_ndc_post_types`, default `['page', 'post']`).
- **Strict ASCII NDC parser (`src/class-validated-ndc-parser.php`):**
  - Accepts FDA 10-digit hyphenated formats (`4-4-2`, `5-3-2`, `5-4-1`), 11-digit HIPAA `5-4-2` billing codes (with or without hyphens, deriving every valid 10-digit FDA candidate by dropping a single leading zero from eligible segments), and hyphenated product NDCs (`4-4`, `5-3`, `5-4`).
  - Enforces ASCII digits `0–9` only (never regex `\d`, rejecting Unicode digits such as full-width or Arabic-Indic numerals).
  - Rejects unhyphenated 10-digit codes as ambiguous (`4-4-2` vs `5-3-2` vs `5-4-1`) with an explicit message showing the three hyphenated possibilities.
- **openFDA client & caching (`src/class-validated-ndc-client.php`):**
  - Queries `https://api.fda.gov/drug/ndc.json` using `wp_remote_get()` with a 10-second timeout and exact quoted clauses (`packaging.package_ndc:"..."` or `product_ndc:"..."`, joined by `+` OR for multi-candidate 11-digit/5-4 queries).
  - Distinct, honest outcomes: `found`, `not_found` (only when HTTP 404 carries openFDA `error.code === "NOT_FOUND"`), `rate_limited` (HTTP 429), `invalid_api_key` (only when HTTP 403 carries openFDA `error.code === "API_KEY_INVALID"`; the message tells editors to have an administrator update or clear the key), `timeout`, and `upstream_error`. Never invents data on failure.
  - Transients keyed by normalized NDC (`validated_ndc_pkg_<11digits>` / `validated_ndc_prod_<9digits>`): found listings use the configured TTL; confirmed `not_found` responses use `min(900s, configured TTL)`; errors (`rate_limited`, `invalid_api_key`, `timeout`, `upstream_error`) are never cached.
- **REST route (`src/class-validated-ndc-rest-controller.php`):**
  - `GET /wp-json/validated-ndc/v1/lookup?ndc=...`
  - `permission_callback` returns `401` when logged out and `403` when the user lacks `edit_posts` / `edit_pages`.
  - Returns mapped product/packaging data plus `meta.last_updated`, `meta.source_url` (stripped of `api_key`), `meta.fetched_at`, and `meta.cached`, with `Cache-Control: private, no-store`.
- **Zero-build block-editor sidebar (`src/class-validated-ndc-editor.php`, `assets/editor.js`, `assets/editor.css`):**
  - Plain JavaScript using WordPress core globals (`wp.plugins`, `wp.editor`, `wp.components`, `wp.apiFetch`, `wp.i18n`, `wp.url`) — no webpack/bundling step required.
  - `wp.apiFetch` sends the WordPress REST nonce automatically.
- **Clean uninstall (`uninstall.php`):** Deletes all three options and all `validated_ndc_*` transients when uninstalled.

## Verified openFDA Reference Facts

Each fact below was checked on 2026-12-09 against the linked openFDA documentation or a live `api.fda.gov` request:

- **Endpoint & fields** ([open.fda.gov/apis/drug/ndc/](https://open.fda.gov/apis/drug/ndc/)): `https://api.fda.gov/drug/ndc.json`; `product_ndc` holds 2-segment FDA product NDCs (e.g. `0069-3150`, `70069-161`) and `packaging.package_ndc` holds 3-segment 10-digit FDA package NDCs (e.g. `0069-3150-83`, `70069-161-10`). Observed live: 11-digit HIPAA spellings (e.g. `70069-0161-10`) return HTTP 404 `NOT_FOUND` unless converted back to 10-digit FDA candidate(s).
- **Query syntax** ([open.fda.gov/apis/query-syntax/](https://open.fda.gov/apis/query-syntax/)): Double quotes match exact values (`packaging.package_ndc:"70069-161-10"`), and `+` separates OR clauses (`packaging.package_ndc:"..."+packaging.package_ndc:"..."`).
- **Authentication & rate limits** ([open.fda.gov/apis/authentication/](https://open.fda.gov/apis/authentication/)):
  - Without an API key: **240 requests/minute** and **1,000 requests/day** per IP.
  - With a free `api_key`: **240 requests/minute** and **120,000 requests/day** per key.
- **Terms & attribution** ([open.fda.gov/terms/](https://open.fda.gov/terms/)): Public domain (CC0 1.0) with requested attribution and explicit disclaimer that openFDA data must not be relied upon for medical care decisions.

Dated API responses are committed under `tests/fixtures/` and replayed through WordPress's `pre_http_request` filter in PHPUnit. The `2026-12-08-openfda-*.json` responses were recorded from `api.fda.gov` and re-checked byte-for-byte against live responses on 2026-12-09; `2026-12-09-openfda-invalid-api-key-403.json` is openFDA's live answer to a made-up `api_key`. The undated 429 and 500 fixtures are not dated recordings and have not been checked against openFDA. `npm run test:live` checks two lookups against live openFDA.

## Development & Testing

Requirements: Node 24+, Docker, Composer 2.8+, PHP 8.2+.

```sh
composer install
npm install
npm run env:start   # Boots WordPress on http://localhost:8888 (PHP 8.2 via .wp-env.json)
npm test            # Runs PHPUnit inside wp-env's tests-cli container
npm run test:live   # Runs PHPUnit including the opt-in live openFDA test
composer lint       # Runs PHPCS with WordPress Coding Standards
```

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
