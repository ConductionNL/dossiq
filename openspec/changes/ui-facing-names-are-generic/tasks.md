# Tasks: ui-facing-names-are-generic

- [x] 1 Generic routes with alias routes for every old URL, each alias a `<method>LegacyPath()` delegate with the same
      auth posture (`tests/Unit/AppInfo/RenamedRouteAliasesTest.php`, `tests/e2e/renamed-api-aliases.spec.ts`).
- [x] 2 Generic report keys beside the old ones (`DeadlineReportingServiceTest`).
- [x] 3 Series under both keys (`ProcessingTimeSeriesPublisherTest`).
- [x] 4 Widget, page and menu ids renamed; `RewriteRenamedLayoutIds` rewrites stored arrangements
      (`RenamedLayoutIdsTest`, `RewriteRenamedLayoutIdsTest`).
- [x] 5 Report settings on generic keys with a fallback read and `CarryRenamedSettingKeys`
      (`DisclosureReportSwitchesTest`, `CarryRenamedSettingKeysTest`, `SettingsServiceTest`).
- [x] 6 Frontend callers, manifest URLs and the settings components renamed; `/woo-reports` redirects.
- [x] 7a One release later: drop the old report keys and the `procest-sla-*` series. 3 Dec 2026 (shipped 21 Oct, in
      every release since): the deadline reports and the annual statement go out under the generic keys only
      (`DeadlineReportingService::genericKeys()` now renames in place; `periode` and `jaar` beside `period` and `year`
      gone), the quarterly CSV and the dashboard's on-time chart read the generic keys (CSV header unchanged), and
      `ProcessingTimeSeriesPublisher` publishes `dossiq-sla-*` only. `RewriteRenamedLayoutIds` keeps rewriting stored
      `procest-sla-*` arrangement ids. No caller outside dossiq reads the old keys or series (org code search, 3 Dec).
      termijn-reporting REQ-TERM-009 and woo-request-intake REQ-WTO-003 MODIFIED to the generic key names.
- [x] 7b Moved to the change `drop-renamed-alias-routes` (story #10453), 26 Dec 2026. The deprecated alias routes
      (not the payment callback's) stay routed until the next major release, per the requirement "A renamed address
      keeps its old address". Decided 10 Dec 2026 (Ruben, RUBEN-DECISIONS 13, option a): no 1.0 date now, so that
      change waits, blocked, until a 1.0 release is planned.
