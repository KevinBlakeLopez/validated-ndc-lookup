# Hard edges

Read the section for every layer a change touches and cite its relevant IDs in the PR. The owner's shared register is private. The [local LLMTDD scope](llmtdd/this-repo.md) covers the NDC parser, cache, permissions and API key boundaries.

| Layer | Where it runs | Page | Shared register |
| --- | --- | --- | --- |
| JavaScript | WordPress editor sidebar and the npm test entry point | [JavaScript](typescript-hard-edges.md) | `~/private/typescript-hard-edges.md` |
| PHP | NDC parser, REST controller, settings and client | [PHP](#php) | Repository-specific |
| WordPress and MySQL | REST permissions, editor script registration, option and transient lifecycle | [WordPress and MySQL](#wordpress-and-mysql) | Repository-specific |
| openFDA HTTP contract | Outbound lookup, response mapping and result caching | [openFDA](#openfda) | Repository-specific |

Run `uv run --no-project python -I ~/private/hard-edges-check/check.py .` to check shared ID coverage. **Read** identifies source inspected. **Observed** identifies a local run. **Guarded** requires a local check that fails on the named behavior. **Handled** means code avoids the edge. **Applies** marks an open edge. **N/A** gives the reason the edge is outside the current code.

## Checks run on 2026-12-14

| Local check | Observed result |
| --- | --- |
| `node --check assets/editor.js` on Node.js 25.9.0 | Exit 0. |
| PHPCS on PHP 8.4.20 | Exit 0, 16 files checked. |
| PHPUnit on PHP 8.4.20, WordPress 7.1.5 and MySQL 8.4.8 | 43 tests passed, 211 assertions. The live openFDA case was skipped by configuration. |
| Synthetic editor state callbacks in a Node VM | A late response from the older request overwrote the newer response. The probe directly submitted two callbacks and did not exercise browser event timing. |
| Synthetic HTTP and cache stand-ins on PHP 8.5.6 | An empty 200 record became `found` and reached the cache writer. An impossible date was formatted as a date string and the string `"false"` was mapped to Boolean true. |

## PHP

### Hard edges

| Edge | Status | Evidence |
| --- | --- | --- |
| NDC identifiers stay strings with leading zeroes. The parser distinguishes labeled package shapes, hyphenated product shapes and ambiguous bare forms, and rejects non-ASCII digits. | Guarded | Observed by hand (`tests/NdcParserTest.php`, package and product variants, ambiguous bare inputs and exact ASCII-only errors). |
| The server separates absent strings and empty collections when mapping upstream results. Its date formatter checks digits and shape only. Boolean mapping checks presence and then coerces the value without a type check. | Applies | Observed by hand with the real PHP client and synthetic HTTP/cache stand-ins. `20261340` was emitted as `2026-13-40` and the string `"false"` became Boolean true. |

### Our rules

- Keep NDC inputs and canonical forms as strings. Run the parser cases by hand for changes to accepted formats or normalization.
- Validate upstream fields against the contract before treating a record as found and placing it in the cache. Preserve the distinction between absent and false values.

### Version notes

| Date | Version | Decision | Note |
| --- | --- | --- | --- |
| 2026-12-14 | PHP 8.2 minimum | adopt | The plugin header and Composer platform declare 8.2. |

### Gaps in closing order

1. Validate calendar dates and require actual Booleans before exposing mapped upstream values. Cover invalid and absent fields in replay fixtures.

## WordPress and MySQL

### Hard edges

| Edge | Status | Evidence |
| --- | --- | --- |
| The REST callback requires login and either editing capability before the HTTP client runs. The editor script is enqueued for enabled screens and its inline config contains a REST path. | Guarded | Observed by hand (`tests/RestLookupTest.php`, denied roles make no HTTP call and users with either edit capability reach lookup; `tests/EditorEnqueueTest.php`, allowed screens and safe inline config). |
| The saved API key stays server-side. Settings preserve it on blank input and support explicit removal, and the public source URL is built before credentials are added to the outbound request. | Guarded | Observed by hand (`tests/SettingsTest.php` key preservation, removal and display; `tests/OpenFdaClientTest.php::test_api_key_sent_outbound_never_in_source_url`). |
| Uninstall discovers transient names through the SQL options table and deletes them through the WordPress API. The database fixture pins the affected prefix. Cache entries absent from that SQL table are outside the discovery query. | Applies | Observed by hand (`tests/UninstallTest.php` checks database-backed plugin entries and another namespace). Read (`uninstall.php` for discovery). No external object cache was exercised. |

### Our rules

- Verify permissions at REST dispatch before starting an upstream lookup. Keep secret handling in PHP and pass only public configuration to the editor.
- Run the cache and uninstall checks by hand with a disposable database. Keep the transient namespace specific to the plugin.

### Version notes

| Date | Version or configuration | Decision | Note |
| --- | --- | --- | --- |
| 2026-12-14 | WordPress 6.8 minimum | adopt | The plugin header declares 6.8. |
| 2026-12-14 | Persistent object cache | wait | Verify cache entry discovery and deletion with a real external object cache before expanding cleanup claims. |

### Gaps in closing order

1. Verify the uninstall lifecycle when plugin entries live only in a persistent object cache. Decide how to find and evict those entries.

## openFDA

### Hard edges

| Edge | Status | Evidence |
| --- | --- | --- |
| The HTTP client distinguishes confirmed not-found responses, rate limits, invalid keys, timeouts and unexpected upstream errors. | Guarded | Observed by hand (`tests/OpenFdaClientTest.php`, outcome and cache-reuse cases). |
| Found results use the configured cache duration. Confirmed misses use the smaller of that duration and 15 minutes. | Handled | Read (`src/class-validated-ndc-client.php::lookup`). The fixtures check reuse and do not measure expiration. |
| HTTP 200 with a present first result array is enough to report success. The client does not require a product identifier or an appropriately matched package before caching. | Applies | Observed by hand with the real client and synthetic HTTP/cache stand-ins. A 200 response containing `{"results":[{}]}` returned `found`, a null product NDC and one call to the cache writer. |

### Our rules

- Replay committed openFDA HTTP fixtures through the WordPress boundary in local tests. Keep the live opt-in disabled in ordinary verification.
- Cache confirmed positive or negative results. Keep throttling, transport errors and unknown payloads visible to the editor.

### Version notes

| Date | Version or configuration | Decision | Note |
| --- | --- | --- | --- |
| 2026-12-14 | NDC Directory endpoint and dated fixtures | adopt | Use the endpoint and fixture set identified in the README for offline regression checks. |
| 2026-12-14 | Live response compatibility | wait | Verify independently before claiming the behavior of a newer upstream response. This audit used synthetic replies and committed fixture replay. |

### Gaps in closing order

1. Require result identity and a usable shape before returning or caching a found response. Add replay cases for partial and empty success envelopes.
