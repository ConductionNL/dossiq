# Tasks: portal-parking-theme-collections

- [x] **T01**: `86-portal-themes.json`: `portalTheme` on caseType, case and aanvullingsverzoek
- [x] **T02**: `CasePortalThemeListener`: every case save carries its type's theme (`portalTheme`, else `issuesPermit.theme`); PHPUnit `CasePortalThemeListenerTest`
- [x] **T03**: `AanvullingsverzoekService` copies the case's theme onto a new request; PHPUnit `AanvullingsverzoekServiceTest::testTheRequestCarriesItsCasesPortalTheme`
- [x] **T04**: `PortalThemes`: `parkerenZaken` and `parkerenTaken`, and the filings "Parkeervergunning aanvragen" and "Bezoekersuren kopen" through `portal_filing_case_types`; shipped case type `bezoekersuren-kopen`; the permit's address without a label; goldens regenerated; PHPUnit `PortalThemesTest`
