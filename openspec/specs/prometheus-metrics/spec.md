---
status: done
retrofit_extensions:
  - REQ-PROM-011
---

# Prometheus Metrics Endpoint

## Purpose

@e2e exclude Pure metrics endpoint covered by health/integration tests; no Playwright UI surface.

Expose application metrics in Prometheus text exposition format for monitoring, alerting, and operational dashboards. Case management systems require operational visibility into case volumes, SLA compliance, processing times, and system health for both IT operations and management reporting.

**Tender demand**: 22% of tenders (15/69) require monitoring and observability capabilities. Prometheus/Grafana is the standard stack in Dutch government IT infrastructure. SLA compliance dashboards are a key requirement for contract monitoring.
**Standards**: Prometheus text exposition format, OpenMetrics, RED method (Rate, Errors, Duration)
**Feature tier**: V1 (standard metrics + health check), V2 (SLA metrics + case analytics)

## Requirements

---

### Requirement: REQ-PROM-001: Metrics Endpoint

The system MUST expose a Prometheus-compatible metrics endpoint that can be scraped by Prometheus for monitoring and alerting.

**Feature tier**: V1


#### Scenario PROM-001a: Metrics endpoint returns valid Prometheus format
@e2e exclude partly covered by tests/Unit/Controller/MetricsControllerTest.php::testAnAllowedRequestGetsTheMetrics (phpunit: an allowed request gets status 200, a text/plain content type, a body that starts with `# HELP` and contains dossiq_info). Not asserted: the exact `version=0.0.4; charset=utf-8` content type, a `# TYPE` and value line for every metric, and a run of the body through a Prometheus parser

- GIVEN the Dossiq app is installed and running
- WHEN a Prometheus scraper sends `GET /index.php/apps/dossiq/api/metrics`
- THEN the response MUST have status code 200
- AND the response MUST have `Content-Type: text/plain; version=0.0.4; charset=utf-8`
- AND every metric MUST have a `# HELP` line, a `# TYPE` line, and one or more value lines
- AND the response body MUST be parseable by the Prometheus text format parser

#### Scenario PROM-001b: Metrics endpoint requires admin authentication
@e2e exclude covered by tests/Unit/Controller/MetricsControllerTest.php::testARefusedRequestGetsNoMetrics and MetricsControllerTest::testTheEndpointIsNeitherOpenToSignedInUsersNorPublic (phpunit: a refused request gets 403 and no metric data; the action carries no attribute that lets a non-admin or an anonymous caller in)

- GIVEN a non-admin user "medewerker1" authenticated via Nextcloud
- WHEN the user sends `GET /index.php/apps/dossiq/api/metrics`
- THEN the response MUST have status code 403 (Forbidden)
- AND no metric data MUST be exposed

#### Scenario PROM-001c: Metrics endpoint supports basic auth for scraping

- GIVEN a Prometheus scraper configured with Basic Auth credentials (admin:admin)
- WHEN the scraper sends `GET /index.php/apps/dossiq/api/metrics` with the `Authorization: Basic` header
- THEN the response MUST have status code 200
- AND the full metrics payload MUST be returned

#### Scenario PROM-001d: Metrics endpoint response time
@e2e exclude the 5 second bound needs 10,000 cases and 25,000 tasks in a live OpenRegister and has no test; the caching half is covered by tests/Unit/Controller/ObservabilityManifestTest.php::testCaseCountsAreCachedSoAScrapeDoesNotRecountEveryTime (phpunit: the case counts declare a 30 second cacheTtl). The task count named in the scenario is no longer a dossiq metric

- GIVEN the system has 10,000 cases and 25,000 tasks in OpenRegister
- WHEN the metrics endpoint is scraped
- THEN the response MUST be returned within 5 seconds
- AND expensive queries (case counts by status) SHOULD be cached for 30 seconds to avoid overloading OpenRegister

#### Scenario PROM-001e: Metrics scrape interval compatibility

- GIVEN a Prometheus scraper configured with a 15-second scrape interval
- WHEN the scraper sends requests every 15 seconds
- THEN the metrics endpoint MUST handle concurrent scrape requests without error
- AND counter metrics MUST be monotonically increasing (never reset between scrapes except on app restart)

---

### REQ-PROM-002: Standard Application Metrics

The system MUST expose standard application metrics following the RED method (Rate, Errors, Duration) and Prometheus naming conventions.

**Feature tier**: V1


#### Scenario PROM-002a: App info gauge
@e2e exclude partly covered by tests/Unit/Controller/MetricsControllerTest.php::testAnAllowedRequestGetsTheMetrics (phpunit: the served text contains dossiq_info). The engine emits the gauge, and its version, php_version and nextcloud_version labels are not asserted here

- GIVEN the Dossiq app version is "1.2.3" running on PHP 8.2.15 and Nextcloud 30.0.0
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_info Application information
  # TYPE dossiq_info gauge
  dossiq_info{version="1.2.3",php_version="8.2.15",nextcloud_version="30.0.0"} 1
  ```

#### Scenario PROM-002b: App up gauge reflects health status

- GIVEN the system is healthy (database reachable, dependencies available)
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_up Whether the application is healthy
  # TYPE dossiq_up gauge
  dossiq_up 1
  ```
- AND when the database is unreachable, `dossiq_up` MUST be `0`

#### Scenario PROM-002c: HTTP request counter
@e2e exclude spec drift, not built: the HTTP request counter metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN the system has processed 1,500 GET requests to `/api/v1/zaken` with status 200 and 23 with status 500
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_requests_total Total HTTP requests
  # TYPE dossiq_requests_total counter
  dossiq_requests_total{method="GET",endpoint="/api/v1/zaken",status="200"} 1500
  dossiq_requests_total{method="GET",endpoint="/api/v1/zaken",status="500"} 23
  ```

#### Scenario PROM-002d: HTTP request duration histogram
@e2e exclude spec drift, not built: the HTTP request duration histogram metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN the system has processed requests to `/api/v1/zaken`
- WHEN the metrics endpoint is scraped
- THEN the response MUST include a histogram with buckets:
  ```
  # HELP dossiq_request_duration_seconds HTTP request duration in seconds
  # TYPE dossiq_request_duration_seconds histogram
  dossiq_request_duration_seconds_bucket{method="GET",endpoint="/api/v1/zaken",le="0.01"} 450
  dossiq_request_duration_seconds_bucket{method="GET",endpoint="/api/v1/zaken",le="0.05"} 1100
  dossiq_request_duration_seconds_bucket{method="GET",endpoint="/api/v1/zaken",le="0.1"} 1350
  dossiq_request_duration_seconds_bucket{method="GET",endpoint="/api/v1/zaken",le="0.5"} 1490
  dossiq_request_duration_seconds_bucket{method="GET",endpoint="/api/v1/zaken",le="1.0"} 1520
  dossiq_request_duration_seconds_bucket{method="GET",endpoint="/api/v1/zaken",le="+Inf"} 1523
  dossiq_request_duration_seconds_sum{method="GET",endpoint="/api/v1/zaken"} 87.432
  dossiq_request_duration_seconds_count{method="GET",endpoint="/api/v1/zaken"} 1523
  ```

#### Scenario PROM-002e: Error counter by type
@e2e exclude spec drift, not built: the error counter metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN the system has encountered 5 validation errors, 2 database errors, and 1 timeout error
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_errors_total Total errors by type
  # TYPE dossiq_errors_total counter
  dossiq_errors_total{type="validation"} 5
  dossiq_errors_total{type="database"} 2
  dossiq_errors_total{type="timeout"} 1
  ```

---

### REQ-PROM-003: Case Management Metrics

The system MUST expose case management specific metrics reflecting the current state of cases and tasks in the system.

**Feature tier**: V1


#### Scenario PROM-003a: Cases total by status and case type
@e2e exclude the manifest declares the cases_total gauge with its help text, source and status and case type grouping, which the engine turns into the scraped lines; covered by tests/Unit/Controller/ObservabilityManifestTest.php::testCasesAreCountedByStatusAndCaseType (phpunit: the engine serves exactly what the manifest declares; the engine's own output is tested in OpenRegister)

- GIVEN the system contains:
  - 45 "Omgevingsvergunning" cases with status "In behandeling"
  - 12 "Omgevingsvergunning" cases with status "Afgerond"
  - 8 "Bezwaar" cases with status "Ontvangen"
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_cases_total Total cases by status and case_type
  # TYPE dossiq_cases_total gauge
  dossiq_cases_total{status="In behandeling",case_type="Omgevingsvergunning"} 45
  dossiq_cases_total{status="Afgerond",case_type="Omgevingsvergunning"} 12
  dossiq_cases_total{status="Ontvangen",case_type="Bezwaar"} 8
  ```

#### Scenario PROM-003b: Overdue cases total
@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testOverdueCasesAreTheOnesPastTheirDeadline (phpunit: the manifest declares the cases_overdue_total gauge counting cases whose deadline lies before now; the "not yet closed" part of the scenario is not declared in the filter, so the closed cases are counted too)

- GIVEN 7 cases have `uiterlijkeEinddatumAfdoening` before today's date and are not yet closed
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_cases_overdue_total Cases past their deadline
  # TYPE dossiq_cases_overdue_total gauge
  dossiq_cases_overdue_total 7
  ```

#### Scenario PROM-003c: Tasks total by status
@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testNoMetricCountsAnObjectSchemaThatDoesNotExist (phpunit: dossiq_tasks_total is no longer declared, the caseTask schema it counted was removed and task counts are now exported by OpenRegister, so this scenario describes behaviour that moved out of dossiq)

- GIVEN the system contains 30 tasks with status "open", 15 with "in_progress", and 85 with "completed"
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_tasks_total Total tasks by status
  # TYPE dossiq_tasks_total gauge
  dossiq_tasks_total{status="open"} 30
  dossiq_tasks_total{status="in_progress"} 15
  dossiq_tasks_total{status="completed"} 85
  ```

#### Scenario PROM-003d: Overdue tasks total
@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testNoMetricCountsAnObjectSchemaThatDoesNotExist (phpunit: dossiq_tasks_overdue_total is no longer declared, task counts are now exported by OpenRegister, so this scenario describes behaviour that moved out of dossiq)

- GIVEN 4 tasks have `deadline` before today's date and status is not "completed"
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_tasks_overdue_total Tasks past their deadline
  # TYPE dossiq_tasks_overdue_total gauge
  dossiq_tasks_overdue_total 4
  ```

#### Scenario PROM-003e: Cases created today counter
@e2e exclude the manifest declares the cases_created_today gauge counting cases from the start of today; covered by tests/Unit/Controller/ObservabilityManifestTest.php::testCasesCreatedTodayCountsFromTheStartOfToday (phpunit: the engine serves exactly what the manifest declares; the engine's own output is tested in OpenRegister)

- GIVEN 12 new cases were created today
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_cases_created_today Cases created today
  # TYPE dossiq_cases_created_today gauge
  dossiq_cases_created_today 12
  ```

---

### REQ-PROM-004: Health Check Endpoint

The system MUST expose a health check endpoint for container orchestration (Kubernetes liveness/readiness probes) and monitoring dashboards.

**Feature tier**: V1


#### Scenario PROM-004a: Healthy system response

- GIVEN the database is reachable and filesystem is writable
- WHEN a probe sends `GET /index.php/apps/dossiq/api/health`
- THEN the response MUST have status code 200
- AND the response body MUST be:
  ```json
  {
    "status": "ok",
    "version": "1.2.3",
    "checks": {
      "database": "ok",
      "filesystem": "ok"
    }
  }
  ```

#### Scenario PROM-004b: Degraded system response
@e2e exclude the filesystem check is declared with degraded severity, so its failure degrades the health instead of failing it; covered by tests/Unit/Controller/ObservabilityManifestTest.php::testAnUnwritableFilesystemOnlyDegradesTheHealth (phpunit: the engine serves exactly what the manifest declares; the engine's own output is tested in OpenRegister)

- GIVEN the database is reachable but the filesystem temp directory is not writable
- WHEN a probe sends `GET /index.php/apps/dossiq/api/health`
- THEN the response MUST have status code 503 (Service Unavailable)
- AND the response body MUST be:
  ```json
  {
    "status": "degraded",
    "version": "1.2.3",
    "checks": {
      "database": "ok",
      "filesystem": "failed: cannot write to temp directory"
    }
  }
  ```

#### Scenario PROM-004c: Error system response
@e2e exclude the database check is declared with critical severity, so its failure is the error status; covered by tests/Unit/Controller/ObservabilityManifestTest.php::testAnUnreachableDatabaseIsACriticalFailure (phpunit: the engine serves exactly what the manifest declares; the engine's own output is tested in OpenRegister)

- GIVEN the database is unreachable
- WHEN a probe sends `GET /index.php/apps/dossiq/api/health`
- THEN the response MUST have status code 503
- AND `status` MUST be "error"
- AND `checks.database` MUST contain the error message

#### Scenario PROM-004d: OpenRegister dependency check
@e2e exclude the openregister appEnabled check is declared with critical severity, so a disabled OpenRegister is the error status; covered by tests/Unit/Controller/ObservabilityManifestTest.php::testADisabledOpenRegisterIsACriticalFailure (phpunit: the engine serves exactly what the manifest declares; the engine's own output is tested in OpenRegister)

- GIVEN the OpenRegister app is disabled or not installed
- WHEN a probe sends `GET /index.php/apps/dossiq/api/health`
- THEN `checks` MUST include `"openregister": "failed: app not enabled"`
- AND the overall status MUST be "error" (OpenRegister is a hard dependency)

#### Scenario PROM-004e: Health check response time

- GIVEN the system is under normal load
- WHEN a health check probe is sent
- THEN the response MUST be returned within 2 seconds
- AND the health check MUST NOT perform expensive database queries (simple connectivity test only)

---

### REQ-PROM-005: ZGW API Metrics

The system MUST expose metrics for ZGW API operations, enabling monitoring of the ZGW compliance layer that wraps OpenRegister.

**Feature tier**: V1


#### Scenario PROM-005a: ZGW API request counter
@e2e exclude spec drift, not built: the ZGW request counter metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN the system has processed ZGW API requests across all 4 controllers
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_zgw_requests_total ZGW API requests
  # TYPE dossiq_zgw_requests_total counter
  dossiq_zgw_requests_total{api="zrc",method="POST",status="201"} 150
  dossiq_zgw_requests_total{api="zrc",method="GET",status="200"} 2340
  dossiq_zgw_requests_total{api="ztc",method="GET",status="200"} 890
  dossiq_zgw_requests_total{api="drc",method="POST",status="201"} 67
  dossiq_zgw_requests_total{api="brc",method="POST",status="201"} 23
  ```

#### Scenario PROM-005b: ZGW API latency histogram
@e2e exclude spec drift, not built: the ZGW latency histogram metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN the system has processed ZGW API requests
- WHEN the metrics endpoint is scraped
- THEN the response MUST include histogram metrics for each API:
  ```
  # HELP dossiq_zgw_request_duration_seconds ZGW API request duration
  # TYPE dossiq_zgw_request_duration_seconds histogram
  ```
- AND buckets MUST be: 0.01, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, +Inf

#### Scenario PROM-005c: ZGW validation error counter
@e2e exclude spec drift, not built: the ZGW validation error counter metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN 15 ZGW API requests were rejected by `ZgwZrcRulesService` validation
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_zgw_validation_errors_total ZGW validation errors by rule
  # TYPE dossiq_zgw_validation_errors_total counter
  dossiq_zgw_validation_errors_total{api="zrc",rule="missing_required_field"} 8
  dossiq_zgw_validation_errors_total{api="zrc",rule="invalid_status_transition"} 5
  dossiq_zgw_validation_errors_total{api="zrc",rule="case_closed"} 2
  ```

---

### REQ-PROM-006: SLA Compliance Metrics

The system MUST expose SLA compliance metrics for management dashboards and tender contract monitoring.

**Feature tier**: V2


#### Scenario PROM-006a: SLA compliance percentage by case type
@e2e exclude spec drift, not built: the SLA compliance percentage metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN case type "Omgevingsvergunning" has a 56-day SLA (uiterlijkeEinddatumAfdoening)
- AND 40 of 45 active cases are within SLA, 5 are overdue
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_sla_compliance_ratio SLA compliance ratio by case_type (0.0-1.0)
  # TYPE dossiq_sla_compliance_ratio gauge
  dossiq_sla_compliance_ratio{case_type="Omgevingsvergunning"} 0.889
  ```

#### Scenario PROM-006b: Average case processing time
@e2e exclude spec drift, not built: the average processing time metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN 50 "Omgevingsvergunning" cases have been closed in the last 30 days
- AND the average time from startDate to endDate is 32.5 days
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_case_processing_days Average case processing time in days
  # TYPE dossiq_case_processing_days gauge
  dossiq_case_processing_days{case_type="Omgevingsvergunning"} 32.5
  ```

#### Scenario PROM-006c: Cases approaching deadline
@e2e exclude spec drift, not built: the cases approaching deadline metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN 3 cases have their `uiterlijkeEinddatumAfdoening` within the next 7 days and are not yet closed
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_cases_approaching_deadline Cases with deadline within 7 days
  # TYPE dossiq_cases_approaching_deadline gauge
  dossiq_cases_approaching_deadline 3
  ```

#### Scenario PROM-006d: Case volume trend (created vs closed)
@e2e exclude spec drift, not built: the created versus closed trend metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN 12 cases were created today and 8 cases were closed today
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_cases_created_total Total cases created (cumulative counter)
  # TYPE dossiq_cases_created_total counter
  dossiq_cases_created_total 1234
  # HELP dossiq_cases_closed_total Total cases closed (cumulative counter)
  # TYPE dossiq_cases_closed_total counter
  dossiq_cases_closed_total 1180
  ```

---

### REQ-PROM-007: Metric Collection Infrastructure

The system MUST provide infrastructure for collecting request-level metrics (counters, histograms) throughout the application lifecycle.

**Feature tier**: V1


#### Scenario PROM-007a: Middleware-based request instrumentation
@e2e exclude spec drift, not built: no request metric is declared, so the middleware records no counter or histogram; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, none with http in its name)

- GIVEN the `ZgwAuthMiddleware` processes every ZGW API request
- WHEN a request passes through the middleware
- THEN the middleware MUST record: start time, HTTP method, endpoint path, and response status code
- AND on response completion, it MUST calculate the duration and increment the appropriate counter/histogram
- AND metrics MUST be stored in APCu for cross-request persistence

#### Scenario PROM-007b: Metrics survive Apache graceful restart

- GIVEN metrics have been collected over the past hour
- WHEN an Apache graceful restart occurs (e.g., `docker exec nextcloud apache2ctl graceful`)
- THEN counter metrics MUST be preserved via APCu (persists across graceful restarts)
- AND histogram bucket counts MUST be preserved
- AND if APCu is cleared, counters MUST restart from 0 (Prometheus handles counter resets)

#### Scenario PROM-007c: Metric label cardinality control
@e2e exclude spec drift, not built: no request metric with an endpoint label is declared, so there is no label to normalise; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only the three case metrics)

- GIVEN the system tracks request metrics with labels (method, endpoint, status)
- WHEN a request has a unique URL path (e.g., `/api/v1/zaken/{uuid}`)
- THEN the endpoint label MUST be normalized to the route pattern: `/api/v1/zaken/{id}`
- AND individual UUIDs MUST NOT appear as label values (prevents label explosion)
- AND the total number of unique label combinations MUST be <=500

---

### REQ-PROM-008: Grafana Dashboard Compatibility

The system SHALL provide a Grafana dashboard definition (JSON) that visualizes the exposed metrics for immediate deployment in municipal monitoring infrastructure.

**Feature tier**: V2


#### Scenario PROM-008a: Dashboard JSON export
@e2e exclude spec drift, not built: the repository has no docs/monitoring directory, so the dashboard file the scenario names does not exist, and most of its panels would need metrics that are not declared (see PROM-002c to PROM-006d)

- GIVEN all Prometheus metrics are exposed
- WHEN an admin exports the Grafana dashboard definition
- THEN a JSON file MUST be provided in `dossiq/docs/monitoring/grafana-dashboard.json`
- AND the dashboard MUST include panels for: case volume over time, SLA compliance gauge, overdue cases alert, ZGW API latency, error rate, system health

#### Scenario PROM-008b: Alert rules definition
@e2e exclude spec drift, not built: the repository has no docs/monitoring directory, so the alert rules file the scenario names does not exist

- GIVEN Prometheus Alertmanager is configured
- WHEN alert rules are loaded
- THEN a rules file MUST be provided in `dossiq/docs/monitoring/prometheus-alerts.yml`
- AND the rules MUST include alerts for:
  - `DossiqDown` (dossiq_up == 0 for >1 minute)
  - `DossiqHighErrorRate` (error rate >5% for >5 minutes)
  - `DossiqSlaBreachRisk` (cases_approaching_deadline > 10)
  - `DossiqHighLatency` (p95 request duration >2s for >5 minutes)

#### Scenario PROM-008c: Dashboard supports multi-instance

- GIVEN a municipality running 3 Dossiq instances (production, staging, test)
- WHEN the Grafana dashboard is loaded
- THEN the dashboard MUST support an `instance` variable selector
- AND all panels MUST filter by the selected instance
- AND the SLA compliance panel MUST support comparison across instances

---

### REQ-PROM-009: Metric Caching and Performance

The system MUST ensure that metric collection does not degrade application performance and that expensive queries are cached.

**Feature tier**: V1


#### Scenario PROM-009a: Case count query caching
@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testCaseCountsAreCachedSoAScrapeDoesNotRecountEveryTime (phpunit: cases_total and cases_created_today declare a 30 second cacheTtl; the engine applies it, tested in OpenRegister)

- GIVEN the `getCaseCounts()` method queries OpenRegister objects with JSON extraction
- WHEN the metrics endpoint is scraped twice within 30 seconds
- THEN the second scrape MUST use cached results from APCu
- AND the cache key MUST be `dossiq_metrics_case_counts`
- AND the cache TTL MUST be 30 seconds

#### Scenario PROM-009b: Overdue case count caching
@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testCaseCountsAreCachedSoAScrapeDoesNotRecountEveryTime (phpunit: cases_overdue_total declares a 60 second cacheTtl; the engine applies it, tested in OpenRegister)

- GIVEN the `getOverdueCasesCount()` method compares dates on all open cases
- WHEN the metrics endpoint is scraped
- THEN the result MUST be cached for 60 seconds (overdue counts change less frequently)
- AND the cache MUST be invalidated when a case status changes to "Afgerond"

#### Scenario PROM-009c: Request counter zero-overhead recording

- GIVEN the request counter is incremented on every request
- WHEN a request is processed
- THEN the counter increment MUST use APCu `apcu_inc()` (atomic, no locks)
- AND the overhead MUST be <1ms per request
- AND if APCu is unavailable, counter recording MUST be silently skipped (no errors)

---

### REQ-PROM-010: StUF Protocol Metrics

When StUF support is implemented (see `../stuf-support/spec.md`), the system MUST expose StUF-specific metrics for monitoring legacy integration health.

**Feature tier**: V2


#### Scenario PROM-010a: StUF message counter
@e2e exclude spec drift, not built: the StUF message counter metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN the system has processed inbound and outbound StUF messages
- WHEN the metrics endpoint is scraped
- THEN the response MUST include:
  ```
  # HELP dossiq_stuf_messages_total StUF messages processed
  # TYPE dossiq_stuf_messages_total counter
  dossiq_stuf_messages_total{direction="inbound",type="zakLk01",result="success"} 45
  dossiq_stuf_messages_total{direction="inbound",type="zakLv01",result="success"} 120
  dossiq_stuf_messages_total{direction="outbound",type="npsLv01",result="success"} 89
  dossiq_stuf_messages_total{direction="outbound",type="npsLv01",result="fault"} 3
  ```

#### Scenario PROM-010b: StUF latency histogram
@e2e exclude spec drift, not built: the StUF latency histogram metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN outbound StUF calls to BRP typically take 200-500ms
- WHEN the metrics endpoint is scraped
- THEN the response MUST include a histogram for StUF call duration:
  ```
  # HELP dossiq_stuf_duration_seconds StUF message processing duration
  # TYPE dossiq_stuf_duration_seconds histogram
  ```
- AND buckets MUST be: 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0, +Inf

#### Scenario PROM-010c: StUF endpoint availability
@e2e exclude spec drift, not built: the StUF endpoint availability metric is not declared; tests/Unit/Controller/ObservabilityManifestTest.php::testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse (phpunit: the manifest declares only cases_total, cases_overdue_total and cases_created_today, so the scenario has no behaviour to run)

- GIVEN 3 StUF endpoints are configured (BRP, legacy zaaksysteem, DMS)
- WHEN the health check runs
- THEN the response MUST include StUF endpoint status:
  ```
  # HELP dossiq_stuf_endpoint_up StUF endpoint availability
  # TYPE dossiq_stuf_endpoint_up gauge
  dossiq_stuf_endpoint_up{endpoint="brp",type="stuf-bg"} 1
  dossiq_stuf_endpoint_up{endpoint="legacy-zaak",type="stuf-zkn"} 1
  dossiq_stuf_endpoint_up{endpoint="dms",type="stuf-zkn"} 0
  ```

---

## Dependencies

- **OpenRegister**: Case and task data queried via direct database queries (JSON extraction from `openregister_objects` table).
- **APCu**: PHP in-memory cache for request counters, histogram buckets, and query result caching.
- **Nextcloud IAppManager**: For retrieving app version information.
- **Nextcloud IDBConnection**: For database connectivity check and data queries.
- **ZgwAuthMiddleware**: For intercepting requests and recording metrics.
- **Prometheus**: External monitoring system that scrapes the metrics endpoint.
- **Grafana** (optional): Visualization dashboard for the exposed metrics.

## Current Implementation Status

**Partially implemented.** `MetricsController` and `HealthController` exist with basic functionality:

- `MetricsController.index()` returns Prometheus-formatted text with: `dossiq_info`, `dossiq_up`, `dossiq_cases_total` (by status and case_type), `dossiq_cases_overdue_total`, `dossiq_tasks_total` (by status), `dossiq_tasks_overdue_total`.
- `HealthController.index()` returns JSON with database and filesystem checks.
- **NOT implemented**: Request counters (`dossiq_requests_total`), request duration histograms, error counters, ZGW-specific metrics, SLA compliance metrics, StUF metrics, caching, middleware instrumentation, Grafana dashboard, alert rules, OpenRegister dependency check.

## Standards & References

- **Prometheus text exposition format**: https://prometheus.io/docs/instrumenting/exposition_formats/ -- The wire format for metrics scraping.
- **OpenMetrics specification**: https://openmetrics.io/ -- Successor to Prometheus format, adds metadata and exemplars.
- **RED method**: Rate, Errors, Duration -- standard approach for service monitoring.
- **USE method**: Utilization, Saturation, Errors -- for infrastructure monitoring.
- **Grafana dashboards**: https://grafana.com/docs/grafana/latest/dashboards/ -- JSON model for dashboard definitions.
- **Prometheus Alertmanager**: https://prometheus.io/docs/alerting/latest/alertmanager/ -- Alert rules and notification routing.
- **OpenRegister MetricsService**: Reference implementation in the OpenRegister app.
- **Nextcloud server monitoring**: Nextcloud's built-in monitoring endpoints at `/ocs/v2.php/apps/serverinfo/api/v1/info`.
- **ISO 27001 A.12.4**: Logging and monitoring requirements for information security.
- **BIO (Baseline Informatiebeveiliging Overheid)**: Dutch government security baseline requiring logging and monitoring.

## Specificity Assessment

The spec defines 10 requirements with 3-5 scenarios each, covering the full monitoring lifecycle from basic metrics through SLA dashboards. The existing `MetricsController` and `HealthController` provide a foundation.

**Competitive context**: Dimpact ZAC uses OpenTelemetry with Prometheus, Grafana, and Tempo for observability. Flowable exposes JMX and REST metrics. Dossiq's native Prometheus endpoint provides equivalent monitoring capability without requiring a separate APM agent.

---

### REQ-PROM-011: MetricsController::index SHALL be the single Prometheus exposition surface and SHALL honor the observed cache + header contract

`OCA\Dossiq\Controller\MetricsController` SHALL expose a single action method `index()` that returns a `TextPlainResponse` containing the full metric set defined in REQ-PROM-001..010. The controller SHALL:
- Be annotated `#[NoCSRFRequired]` so Prometheus scrape jobs can poll without a CSRF token.
- Emit `Content-Type: text/plain; version=0.0.4; charset=utf-8` exactly (the Prometheus 0.0.4 text exposition version is part of the wire contract — scrapers reject anything else).
- Cache individual metric queries with `CACHE_TTL_DEFAULT = 30` seconds for most series and `CACHE_TTL_OVERDUE = 60` seconds for the overdue-case series (which change less often and are expensive to compute).
- Delegate metric collection to a private `collectMetrics(): string` helper that concatenates app-info / case-management / ZGW / SLA / StUF sections into the canonical exposition format.

#### Scenario: Response Content-Type carries the 0.0.4 version
@e2e exclude the header is set by OpenRegister's GenericMetricsController, which dossiq holds and does not change, and it is asserted there by ConductionNL/openregister tests/Service/ProductionObservabilityIntegrationTest.php (Content-Type contains text/plain and version=0.0.4); dossiq's own unit tests run against a stub engine that sets no header, so a test here would assert the stub
- **WHEN** a Prometheus scraper hits `/apps/dossiq/metrics`
- **THEN** the response SHALL have status 200
- **AND** the `Content-Type` header SHALL be `text/plain; version=0.0.4; charset=utf-8`

#### Scenario: Endpoint is reachable without CSRF token
@e2e exclude covered by tests/Unit/Controller/MetricsControllerTest.php::testTheEndpointNeedsNoCsrfToken (phpunit)
- **GIVEN** a Prometheus scrape job with no CSRF token
- **WHEN** it requests `/apps/dossiq/metrics`
- **THEN** the request SHALL succeed (Nextcloud CSRF middleware is bypassed via `#[NoCSRFRequired]`)

#### Scenario: Overdue-case metric uses longer cache TTL
@e2e exclude covered in part by tests/Unit/Controller/ObservabilityManifestTest.php::testCaseCountsAreCachedSoAScrapeDoesNotRecountEveryTime (phpunit: cases_overdue_total declares a 60 second cacheTtl and the other metrics 30; the engine applies it, tested in OpenRegister). Not asserted: serving the cached value at t=45
- **GIVEN** the overdue-case metric was computed and cached at t=0
- **WHEN** `/metrics` is hit again at t=45
- **THEN** the cached value SHALL still be served (TTL = 60s, not expired)

#### Notes
- This REQ does NOT replace REQ-PROM-001..010 — those define the metric set; this REQ defines the controller-level transport contract that exposes them.
- The `CACHE_TTL_*` constants live as `private const` on the controller; if a future REQ requires longer/shorter TTLs, both this REQ and the constants must move together.
