# This repository

This page wins when it and the method's Wagtail examples disagree about tools or databases.

## Test command

PHPUnit, as `composer.json` and the CI workflow describe. Do not set `VALIDATED_NDC_LIVE_TEST`. That flag calls openFDA.

## Database

The WordPress suite uses a throwaway MySQL database. Parser tests do not need the network. Fixture replay goes through `pre_http_request`.

## Levels

| Surface | Level | Why |
| --- | --- | --- |
| The NDC parser and the cache rules | V2 | A transform, and what is stored |
| The REST permission callback and the API key (never echoed, never sent to JavaScript) | V3 | Permissions and a secret |
| Uninstall deleting options and transients | V2 | A data delete |

## Running tests (LT-18)

- **One file:** `npx wp-env run tests-cli --env-cwd=wp-content/plugins/validated-ndc-lookup vendor/bin/phpunit --filter NdcParserTest`.
- **Whole suite:** `npm test`, and `npm run lint` for PHPCS.
- **CI** runs PHPCS and the whole PHPUnit suite on every push and pull request. A local whole run is rarely needed: offer it only when LT-18's step 4 applies and the answer is wanted before pushing.
