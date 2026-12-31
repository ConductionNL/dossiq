---
status: done
retrofit: true
---

# Ops Observability Specification

## Purpose

@e2e exclude The health endpoint has no Playwright UI surface; each scenario below names the unit test that asserts it, and the response shape and status code are the OpenRegister AppHost engine's, tested in openregister.

Expose a single health-check endpoint that container orchestrators (k8s, docker-compose `healthcheck`) and external monitoring (Prometheus blackbox-exporter, uptime checks) can probe to determine whether dossiq is serving correctly. The endpoint reports an aggregate `status`, the running `version`, and per-component sub-checks (database, OpenRegister hard-dep, filesystem) so that a failing probe gives operators enough context to triage without needing a separate logs query.

## Requirements

### REQ-001: One public health endpoint, served by the AppHost engine

`HealthController::index` is a public, CSRF-exempt, rate-limited JSON endpoint (`GET /api/health`) that hands the request to the OpenRegister AppHost `GenericHealthController`, pinned to the `dossiq` app id. It builds no response itself: the `status`, `version` and `checks` fields and the HTTP status come from the engine, which reads the checks from the `observability.health` block of `src/manifest.json`.

#### Scenario: A probe needs no session

- WHEN an external probe calls `GET /api/health` without a Nextcloud session
- THEN the controller SHALL be marked `PublicPage` and `NoCSRFRequired`
- AND it SHALL be limited by `AnonRateLimit` to 240 requests per 60 seconds

@e2e exclude covered by tests/Unit/Controller/HealthControllerAttributesTest.php::testTheProbeNeedsNoSessionAndIsRateLimited (phpunit)

#### Scenario: Shape and status code come from the engine

- WHEN the endpoint answers
- THEN the body carries `status`, `version` and `checks`, and the HTTP status follows the manifest's `statusCodePolicy`

@e2e exclude the response shape and the status code are the OpenRegister AppHost engine's behaviour (GenericHealthController, HealthCheckExecutor) and are tested in openregister; dossiq pins the policy name in tests/Unit/Controller/HealthControllerAttributesTest.php::testTheManifestDeclaresThreeChecksWithTheirSeverity (phpunit)

### REQ-002: Three sub-checks with severity tiering, declared in the manifest

The `observability.health.checks` block declares three checks: `database` (type `database`, severity `critical`), `openregister` (type `appEnabled` for `openregister`, severity `critical`) and `filesystem` (type `filesystem`, severity `degraded`). A failing critical check makes the aggregate `error`; a failing degraded check alone makes it `degraded`.

#### Scenario: Severity tiering

- WHEN the manifest is read
- THEN the database and OpenRegister checks SHALL be `critical`
- AND the filesystem check SHALL be `degraded`

@e2e exclude covered by tests/Unit/Controller/HealthControllerAttributesTest.php::testTheManifestDeclaresThreeChecksWithTheirSeverity (phpunit); how the engine turns a failing check into the aggregate is tested in openregister

#### Scenario: OpenRegister hard-dep

- WHEN the OpenRegister check is read
- THEN it SHALL be an `appEnabled` check for the `openregister` app

@e2e exclude covered by tests/Unit/Controller/HealthControllerAttributesTest.php::testTheManifestDeclaresThreeChecksWithTheirSeverity (phpunit)
