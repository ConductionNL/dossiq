# Tasks: resident-overview-meets-the-portaliq-board-keys

- [x] 1 First start tile on the overview declares `groupHeading` "Wat kan ik regelen" and `groupLead` "Dit kunt u meteen online regelen." (REQ-ROD-002) — `lib/Portal/PortalPages.php`; PHPUnit `PortalContributionProviderTest`, `ResidentStartPointsTest`, golden `resident-overview-blocks.json`
- [x] 2 The overview ends with `{type: inbox, collection: berichten, display: recent, label: Recent}` (REQ-ROD-002) — same files
- [x] 3 The `berichten` inbox declares `recordField: caseId` and `recordCollection: mijnZaken` (REQ-ROD-003) — `lib/Portal/PortalContributionProvider.php`; PHPUnit `testTheInboxNamesItsMessageFields`, goldens `citizen-manifest.json`, `portal-contribution-manifests.json`
- [x] 4 Cross-check: the citizen manifest fed through portaliq development's own `CtaBlockNormaliser`, `BoardKeys::inboxKeys` and `InboxMessageFields::normalise` / `withRecordLink` keeps all three keys and links a message with `caseId` to `{app: dossiq, collection: mijnZaken, id}`, the collection of the `mijnZaken` record page
