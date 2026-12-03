# Tasks: resident-overview-ends-with-recent

- [x] 1 The overview ends with `{type: inbox, collection: berichten, limit: 5, label: Recent, display: recent}` (REQ-ROD-002) — `lib/Portal/PortalPages.php`; PHPUnit `PortalContributionProviderTest::testACaseStillOpensOnItsPage`, `ResidentStartPointsTest`, goldens `resident-overview-blocks.json`, `portal-contribution-manifests.json`
- [x] 2 Cross-check: the citizen manifest fed through portaliq development's own `BoardKeys::inboxKeys` keeps `display: recent`, and `InboxMessageFields::withRecordLink` links a message with `caseId` to the `mijnZaken` record page, so the block has rows to list
