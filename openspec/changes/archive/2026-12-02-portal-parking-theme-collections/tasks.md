# Tasks: portal-parking-theme-collections

- [x] **T01**: `86-portal-themes.json`: `portalTheme` on caseType, case and aanvullingsverzoek
- [x] **T02**: `CasePortalThemeListener`: every case save carries its type's theme (`portalTheme`, else `issuesPermit.theme`); PHPUnit `CasePortalThemeListenerTest`
- [x] **T03**: `AanvullingsverzoekService` copies the case's theme onto a new request; PHPUnit `AanvullingsverzoekServiceTest::testTheRequestCarriesItsCasesPortalTheme`
- [x] **T04**: `PortalThemes`: `parkerenZaken` and `parkerenTaken`; the permit's address without a label; goldens regenerated; PHPUnit `PortalThemesTest`
- [x] **T05**: `portalStart` on caseType, `IntakeCaseTypes::startable()` (current versions only) and `PortalStarts`: one create action per startable case type; `portalStart` on `parkeervergunning-bewoners` and the new shipped type `bezoekersuren-kopen`; PHPUnit `PortalStartsTest`, `IntakeCaseTypesStartableTest`
