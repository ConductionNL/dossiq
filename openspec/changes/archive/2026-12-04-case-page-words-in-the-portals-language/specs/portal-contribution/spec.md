## MODIFIED Requirements

### Requirement: The applicant reads the case in the portal's language

The case keeps the words the applicant reads, `statusPublicLabel` and `termNote`, in Dutch. Dossiq SHALL write the same words in the other languages it has them in, on every save of the case, into the case field `portalTranslations` (`{"<language>": {"<field>": "<text>"}}`), and SHALL name that field among the citizen case fields so the portal receives it. The status label in a language SHALL come from the statusType's `publicLabel` in that language; only when the status declares no public label SHALL its `name` count, so a Dutch-only public label never lets the handler's name reach an English page. The term note SHALL be written in English with the same period and day; a reason the handler typed SHALL stay as typed. Language that has nothing to say SHALL be left out; a case with none carries no translations. The public steps dossiq hands the portal (`caseSteps`) SHALL read each status's public label and description in the language of the contribution call, folded on the Dutch label so a step is the same step in every language; a language the public label lacks SHALL read its Dutch, never the name. The column and detail labels of the resident's case collections (Zaaknummer, Onderwerp, Toelichting op de status, …) SHALL read in the language of the contribution call, as the page labels do; a label a deployment wrote itself SHALL stay as written. So SHALL the case page's own block labels (Uw taken bij deze zaak, Gegevens, Stukken, Bericht sturen) and the case list's name (Mijn zaken).

#### Scenario: A Woo requester reads her case in English
- **GIVEN** MVZ-2026-1187 sits in the status whose public label is `{"nl": "In behandeling", "en": "In progress"}` and its term was extended by four weeks
- **WHEN** the case is saved
- **THEN** `statusPublicLabel` reads "In behandeling" and `termNote` "Wij hebben de termijn met vier weken verlengd."
- **AND** `portalTranslations.en` reads `{"statusPublicLabel": "In progress", "termNote": "We extended the term by four weeks."}`
- **AND** portaliq's English case page shows the badge "In progress", the steps Received, In progress, Decision, Decision taken, Completed, and the English term note
- @e2e exclude a save-time field read by another app; covered by PHPUnit `ApplicantTermNoteListenerTest::testTheWordsAreWrittenInEnglishBesideTheDutch`, `testOnlyThePublicLabelsLanguagesCount`, `ApplicantTermNoteTest::testTheNoteReadsInEnglish` and `CaseStepsTest::testTheStepsReadInTheReadersLanguage`

#### Scenario: The case's labels read in English
- **GIVEN** MijnOverheid (voorbeeld) read in English
- **WHEN** Esther opens MVZ-2026-1187
- **THEN** the details read Case number, Subject, Status, About the status, Started on, Decision expected on, Ready by, Received on, Term runs from
- **AND** the page reads Your tasks for this case, Write a message and Back to My cases
- **AND** in Dutch they read Zaaknummer, Onderwerp, Status, Toelichting op de status, …
- @e2e exclude labels read by another app; covered by PHPUnit `OverviewWordsCollectionsTest`
