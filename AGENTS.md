# MageSuite_GoogleApi

## Overview

- Module: `MageSuite_GoogleApi`
- Namespace: `MageSuite\GoogleApi`
- Package: `creativestyle/magesuite-google-api`
- GitLab repo: `magesuite/google-api`
- Project: reusable MageSuite module
- Depends on:
  - `Magento_InventoryDistanceBasedSourceSelection` (MSI): parent classes of `Model/DistanceProvider/GoogleMap/*` and the `providers` arguments in `etc/di.xml`
  - `Magento_Quote`: backpressure config backend/source models in `system.xml`
  - `Magento_Store`, `Magento_Config`, framework backpressure (not declared)
- Admin config: section `google` (groups `api`, `geolocation_backpressure`), plus field `cataloginventory/source_selection_distance_based_google/http_proxy`
- Config reader: `Helper/Configuration.php`

## Summary

Central Google Maps Platform integration for MageSuite: stores the encrypted backend and frontend API keys, renders the Google Maps JavaScript API script tag (with optional consent gating and Map ID) on the frontend actions other modules register, and offers backend resolvers for the Geocoding and Place Autocomplete APIs with optional HTTP proxy. It also exposes a rate-limited storefront geolocation endpoint and routes MSI distance-based source selection geocoding through a configurable proxy.

## Features

### 1. Maps JavaScript API script tag (NKD-3898, SCAFA-1208, NKD-5423, NKD-5438, MGS-5714)

- Entry: `view/frontend/layout/default.xml`, block `google.api.script.tag` in `head.additional`, template `view/frontend/templates/head/script_tag.phtml`, view model `Model/ViewModel/ScriptTag.php`
- Config: `google/api/api_key_frontend` (obscure, encrypted), `google/api/consent_required` default `0`, `google/api/map_id` default `DEMO_MAP_ID`
- Logic:
  - renders only when the frontend key is set and the current full action name is in the `actionsWithScriptTag` constructor argument (empty here)
  - loads `maps/api/js?...&libraries=marker&v=quarterly` synchronously (no `async`: it caused `google.maps.Map is not a constructor` in store locator)
  - with consent required, the tag gets `type="text/html"` + `data-consent-service="googlemaps"` so the theme's Consent Managed Script Loader activates it after consent; also sets `window.googleApiConsentRequired`
- Gotchas:
  - `magesuite-store-locator` fills `actionsWithScriptTag` in its `etc/frontend/di.xml` and uses `getMapId()` in its template; theme-creativeshop's `store-locator.ts` reads `window.googleApiConsentRequired`
  - checkout was removed from the action list on purpose (MGS-5714): nothing there uses the `google` object
  - `head.additional` is referenced as a block, not a container
  - `map_id` and the keys are default-scope only (`showInDefault` only)

### 2. Backend Google API resolvers (MGS-5740, LOWA-916)

- Entry: `Service/AbstractGoogleApiResolver.php`, `Service/GeoLocationResolver.php` (Geocoding), `Service/PlaceAutocompleteResolver.php` (Place Autocomplete)
- Config: `google/api/api_key` (obscure, encrypted), `google/api/http_proxy` (empty)
- Logic:
  - params = API settings (`key`, `frontend_key`, `language`, `region` from the current locale) merged with caller params, then filtered to the resolver's allowed list
  - Guzzle, 10 s timeout, optional proxy; non-200 returns `null` and logs a warning; body decoded with `json_decode` to `stdClass`
- Gotchas:
  - used by `magesuite-store-locator` (`Model/AddressLocationManagement.php`, `Model/AddressAutocompleteManagement.php`)
  - the backend key is meant to be IP-restricted in Google Cloud; the proxy exists so calls leave from a whitelisted server
  - caller params override the configured `key`, `language` and `region`
  - the non-200 warning log implodes all params, including the backend API key (see Known inaccuracies)

### 3. Storefront geolocation endpoint with rate limiting (MGS-5897)

- Why: security report: the public endpoint called Google with the backend key without any throttling (cost risk)
- Entry: `Controller/Index/Geolocation.php` (POST `googleapi/index/geolocation`, route `etc/frontend/routes.xml`); `Model/Backpressure/GeolocationRequestTypeExtractor.php` and `GeolocationLimitConfigManager.php` added to the framework backpressure composites in `etc/di.xml` (global)
- Config: `google/geolocation_backpressure/enabled` default `1`, `limit` `20` (customer), `guest_limit` `20` (per IP), `period` `60` s
- Logic:
  - passes all request params to `GeoLocationResolver` and returns Google's response as JSON
  - limiting applies only when enabled and the backpressure logger is set in `app/etc/env.php` (`backpressure/logger`); otherwise silently unlimited
- Gotchas:
  - no caller of this endpoint found in `vendor/creativestyle` or `app/code` JS/templates (store locator uses its own services); may be used by projects

### 4. Proxy for MSI distance-based source selection geocoding (MGS-5779)

- Why: Pick-in-store "Select store" search failed where the backend key is IP-restricted
- Entry: `Model/DistanceProvider/GoogleMap/GetGeoCodesForAddress.php` (extends MSI class); `GetLatLngFromAddress.php` and `GetLatsLngsFromAddress.php` only inject it; replaced as `google` item of MSI `providers` arguments in `etc/di.xml` (global)
- Config: `cataloginventory/source_selection_distance_based_google/http_proxy` (default scope, empty)
- Logic:
  - empty proxy: parent MSI behaviour unchanged
  - with proxy: Guzzle call through the proxy, 10 s timeout; non-200 or status other than `OK` throws `LocalizedException`
- Gotchas:
  - uses MSI's own API key (`GetApiKey`), not `google/api/api_key`

### 5. Encrypted API keys (MGS-5678)

- Entry: `Setup/Patch/Data/EncryptSensitiveData.php`; fields `api_key` and `api_key_frontend` use `Magento\Config\Model\Config\Backend\Encrypted`
- Logic:
  - patch encrypts existing plaintext values in `core_config_data` once; `Helper/Configuration::getGoogleApiSettings()` decrypts
- Gotchas:
  - values set via `config:set` / `env.php` must be encrypted already, otherwise decryption returns garbage

## Dead code

- `Block/Head/ScriptTag.php` is an empty `Template` subclass used only as the layout block class
- `Helper/Configuration::isApiKeyConfigured()`: no caller found in `vendor/creativestyle` or `app/code`

## Known inaccuracies

- `Service/AbstractGoogleApiResolver.php` logs `implode(',', $params)` on non-200 responses; params contain the backend API key, so the key ends up in logs
- `Setup/Patch/Data/EncryptSensitiveData.php` uses the adapter's `getTableName()`, which does not add a table prefix
- `etc/changelog.xml` ends at 1.2.12 (MGS-5714); proxy, encryption, key exposure fix and rate limiting are not listed
- `README.md` only links to a Confluence page

## Tests

- `Test/Integration/Model/Backpressure/GeolocationBackpressureTest.php`: extractor on/off, without backpressure logger, guest vs customer limits
- `Test/Unit/Service/GeoLocationResolverTest.php`: parameter filtering and locale region (runs on the integration object manager)
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-google-api/Test/` (run as in `mgs-cli`)
- Not covered: script tag rendering, proxy paths, MSI geocoding, data patch
