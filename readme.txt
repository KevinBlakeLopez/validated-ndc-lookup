=== Validated NDC Lookup ===
Contributors: validatedwebstudio
Tags: ndc, openfda, pharma, life-sciences, block-editor
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Editor-only block-editor sidebar panel to look up FDA National Drug Codes (NDC) against the openFDA NDC Directory API.

== Description ==

Validated NDC Lookup adds a read-only **FDA NDC Lookup** panel to the WordPress block editor sidebar. While editing a page or post, an editor can enter a National Drug Code (NDC) and view the FDA NDC Directory listing returned by openFDA — brand and generic name, labeler, dosage form, route, active ingredients, package sizes, and marketing/listing dates — to compare against page copy.

Nothing looked up in the panel is written to post content, post meta, or the published front end.

= Features =

* **Strict NDC input handling:** Accepts FDA 10-digit hyphenated formats (`4-4-2`, `5-3-2`, `5-4-1`), 11-digit HIPAA `5-4-2` billing codes (with or without hyphens), and hyphenated product NDCs (`4-4`, `5-3`, `5-4`). Enforces ASCII digits only and explicitly flags ambiguous unhyphenated 10-digit codes.
* **Authenticated REST proxy:** Calls openFDA server-side via `GET /wp-json/validated-ndc/v1/lookup?ndc=...`, gated to users with `edit_posts` or `edit_pages` capability and authenticated with WordPress REST nonces via `wp.apiFetch`.
* **Optional API key privacy:** Store an optional openFDA API key under **Settings -> Validated NDC Lookup** with option autoload disabled. The key is never echoed in HTML, never passed to JavaScript, and never returned in REST responses or `source_url`.
* **Transient caching:** Caches found listings for the configured TTL (default 24 hours) and confirmed not-found answers for up to 15 minutes. Upstream errors, rate limits, and timeouts are never cached and never fabricate data.
* **Zero-build editor script:** Plain JavaScript against WordPress's built-in editor globals (`wp.plugins`, `wp.editor`, `wp.components`, `wp.apiFetch`).

= Disclaimer =

Validated NDC Lookup is **not affiliated with or endorsed by the U.S. Food and Drug Administration (FDA)**. Data is retrieved from the public [openFDA NDC Directory API](https://open.fda.gov/apis/drug/ndc/) under its [terms of service](https://open.fda.gov/terms/). openFDA data may lag or be incomplete and must not be relied upon for clinical or medical decisions.

== Installation ==

1. Upload the `validated-ndc-lookup` folder to `/wp-content/plugins/`, or install the plugin ZIP through **Plugins -> Add New**.
2. Activate **Validated NDC Lookup** in **Plugins**.
3. (Optional) Configure an openFDA API key, cache lifetime, and enabled post types under **Settings -> Validated NDC Lookup**.
4. Open a Page or Post in the block editor and expand **FDA NDC Lookup** in the document settings sidebar.

== Frequently Asked Questions ==

= Does this plugin modify my published pages or posts? =

No. Lookups happen on demand inside the block editor and are never saved to post content or post meta.

= Do I need an openFDA API key? =

No. Without a key, openFDA allows 240 requests per minute and 1,000 requests per day per IP address. Adding a free API key from openFDA increases the limit to 120,000 requests per day.

= Why are unhyphenated 10-digit NDCs rejected? =

An unhyphenated 10-digit string can be segmented three different ways (`4-4-2`, `5-3-2`, or `5-4-1`). Requiring hyphens for 10-digit NDCs — or accepting the unambiguous 11-digit HIPAA `5-4-2` format — avoids silent mismatches.

= What if openFDA rejects my API key? =

Lookups that are not already cached fail with a message asking an administrator to update or clear the key in Settings -> Validated NDC Lookup. Clearing the key falls back to openFDA's keyless limits.

= What happens when I uninstall the plugin? =

Deleting the plugin through WordPress runs `uninstall.php`, which removes all plugin options and cached openFDA transients.

== Screenshots ==

1. The FDA NDC Lookup panel in the block editor sidebar displaying a matched openFDA listing.
2. Settings -> Validated NDC Lookup configuration page.

== Changelog ==

= Unreleased =
* A rejected openFDA API key (HTTP 403 `API_KEY_INVALID`) now gets its own outcome and a message pointing to Settings, instead of a generic "try again later" error.
* Tests cover product-NDC lookups through the client and the REST endpoint.

= 0.1.0 =
* Initial release: Settings API page, strict ASCII NDC parser, openFDA NDC Directory client with transient caching, authenticated REST endpoint, zero-build block-editor sidebar panel, and uninstall cleanup.
