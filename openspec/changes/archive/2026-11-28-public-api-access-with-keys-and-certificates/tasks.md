# Tasks: public-api-access-with-keys-and-certificates

## 1. Resolver

- [x] 1.1 Add `lib/Service/Zgw/ApiCredentialResolver.php` with `resolve(IRequest $request): ?object` following design D1 (bearer JWT through `ZgwJwtValidator`, then `X-Api-Key`, then the trusted-proxy certificate header). First credential present decides.
  - Built and tested; not yet called (listed in `NoDarkCapabilityTest::DARK_TODAY` until 2.1 wires it). An `Authorization` header with another scheme is refused, not skipped.
- [x] 1.2 Move the consumer lookup and `bindConsumerUser` out of `ZgwJwtValidator` into the resolver so the user is bound once, whatever the credential; `ZgwJwtValidator` keeps token decoding, signature and timing only.
  - Binding lives only in the resolver, which remembers the consumer per request, so the middleware and `ZgwService::validateJwtAuth` resolve and bind once. `validate()` and the validator's user binding are gone. The issuer lookup stays inside `consumerFor()`: the signature cannot be checked without the issuer's shared secret.
- [x] 1.3 API key match: query OpenRegister's `ConsumerMapper` for consumers with `authorizationType` `apiKey`, compare with `hash_equals`.
- [x] 1.4 Certificate match: read the header named by the new config key `public_api_client_cert_header` (add to `lib/Service/Settings/ConfigKeys.php`, default empty = off) only when the remote address is in `trusted_proxies`; compare the SHA-256 fingerprint with `authorizationConfiguration.certificateFingerprint`, case-insensitive.
  - The connection address is the raw `REMOTE_ADDR`, not `IRequest::getRemoteAddress()` (which answers the forwarded client behind a trusted proxy); `trusted_proxies` entries are matched as addresses or ranges through `OCP\Security\Ip\IFactory`. Colons in a fingerprint are ignored.

## 2. Middleware

- [x] 2.1 `lib/Middleware/ZgwAuthMiddleware.php::beforeController` calls the resolver instead of `ZgwJwtValidator::validate`; no credential or no match answers 401, the existing applicatie scope check (REQ-PAA-03) runs unchanged afterwards.
- [x] 2.2 Error bodies name the failing credential kind (token expired, unknown key, untrusted certificate header) without echoing the credential.
  - `ApiCredentialResolver::refusalMessage()` maps each refusal to a fixed sentence; any token refusal other than expiry reads "The token is not valid.", so the answer does not reveal which issuers exist.

## 3. Admin link

- [x] 3.1 Dossiq's integrations tab (`src/manifest.json` page `Integrations`, board DqInstellingen) gets a link "API-sleutels beheren" to OpenRegister's key screen.
  - OpenRegister now ships the screen: manifest page `consumers` (`/consumers`, admin, component `ConsumersIndex`, scoped-api-tokens 3.1). The link is a second header action `manage-api-keys` ("Manage API keys", nl "API-sleutels beheren") through the handler `openOpenRegisterConsumers`, which leaves the app for `/apps/openregister/consumers` (OpenRegister is in history mode, so a path, not `#/`). Guarded in `tests/vitest/integrationsPage.spec.js`. Live check of the landing page follows in the change's live pass.

## 4. Tests

- [x] 4.1 `tests/Unit/Service/Zgw/ApiCredentialResolverTest.php`: JWT ok, API key ok, certificate ok from a trusted proxy, certificate ignored from an untrusted address, bad JWT does not fall through, revoked consumer refused.
- [x] 4.2 Update `tests/Unit/Middleware/ZgwAuthMiddlewareTest.php` and `tests/Unit/Service/ZgwJwtValidatorTest.php` for the moved lookup.
- [x] 4.3 Newman: add an API-key request and an out-of-scope API-key request (403) to `tests/integration/dossiq.postman_collection.json`.
  - Folder `5. Public API access with an API key`: creates an `apiKey` consumer scoped to `zaken.lezen` through OpenRegister's consumer API, then a ZRC list (200), a ZTC list (403, out of scope), an unknown key (401), and deletes the consumer. Not run against a live instance in this build.

## 5. Matrix

- [x] 5.1 Row 12.19 cites `openspec/changes/public-api-access-with-keys-and-certificates/specs/public-api-access` in `openspec/parity/capabilities.json`.
