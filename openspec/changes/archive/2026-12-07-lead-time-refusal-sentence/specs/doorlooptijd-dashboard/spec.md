## ADDED Requirements

### Requirement: A reader outside the lead time audience is told who the page is for

The lead time reports (`GET /api/doorlooptijd/metrics`, `GET /api/reports/processing-time`) are for the reporting
audience (controllers, beheerders, admin). A reader outside it SHALL NOT get an empty page: the page SHALL state, at
the top, "Lead time covers every case, so it is for the controller and beheerder roles." (banner `lt-refused`, shown
when the visibility endpoint answers false for the monthly chart), and the Download header action SHALL show only to
the audience. The audience itself does not change (as the Procesanalyse page, decision 2026-12-06T23:35:28Z: a report
page never answers a refused reader with a blank page).

#### Scenario: A coordinator opens the lead time page
@e2e exclude a role-refusal sentence on a manifest banner; the banner and the Download gate are the same visibleWhen pair as Procesanalyse's pm-refused, verified live on the Zuiddrecht set as pieter (dossiq-coordinators) and as admin
- **GIVEN** a user in `dossiq-coordinators` and not in controllers, beheerders or admin
- **WHEN** they open the lead time page
- **THEN** the page SHALL show the sentence naming the controller and beheerder roles
- **AND** it SHALL NOT offer Download
- **AND** a controller SHALL see the page's figures and Download, and no such sentence

