# Tasks

- [x] 1. `OverviewWords::entriesSpoken()`; `caseTimeline()` speaks its entries
- [x] 2. `TimelineKindsInterface::TRANSLATIONS_FIELD`, declared on every kind by `DeclareTimelineKinds`
- [x] 3. voorbeeldzaken: English messages on MVZ-2026-1187's four public entries
- [x] 4. PHPUnit `CaseTimelineLanguageTest` (mutation-checked: 3 red without the call), `DeclareTimelineKindsTest::testEveryKindKeepsItsTranslations`
- [x] 5. Live: NC 34 + PostgreSQL 16, OpenRegister main, voorbeeldzaken installed: the four entries store `portalTranslations`; `caseTimeline` reads them in English with `en`, as written with `nl`, fields without the map
