## ADDED Requirements

### Requirement: The case timeline reads in the portal's language

A public timeline entry MAY carry its message in other languages in its field `portalTranslations` (`{"<language>": {"message": "<text>"}}`). Dossiq SHALL declare that field on every timeline kind it puts on an instance, so OpenRegister keeps it. The case timeline dossiq hands the portal (`caseTimeline`) SHALL read each entry's message in the language of the contribution call, by the full language code first and then its primary subtag; an entry without a message in that language SHALL keep the message as written. The translations map SHALL NOT be handed to the portal.

#### Scenario: Esther reads what happened on her case in English
- **GIVEN** MVZ-2026-1187's four public entries carry an English message in `portalTranslations.en`
- **WHEN** MijnOverheid (voorbeeld) asks for the case's timeline in English
- **THEN** the entries read "Request received. …", "Case assigned to Femke de Wit, Team Woo. …", "Documents gathered at directie Beleid: 14 documents found." and "The ministry extends the decision period by two weeks: …"
- **AND** in Dutch they read as written, and no entry's fields carry `portalTranslations`
- @e2e exclude a provider answer read by another app; covered by PHPUnit `CaseTimelineLanguageTest` and `DeclareTimelineKindsTest::testEveryKindKeepsItsTranslations`
