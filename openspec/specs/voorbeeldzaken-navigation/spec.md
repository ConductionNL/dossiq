# voorbeeldzaken-navigation Specification

## Purpose

How the Ministerie van Voorbeeldzaken example set lays the rijkshuisstijl boards over Dossiq's generic pages: its navigation, its saved views (Nota's, Kamervragen) and the case types its cases use, with configuration only.

## Requirements

### Requirement: The Kamervragen view draws the Kamervragen board
The `parliamentary-questions` default view of the voorbeeldzaken example set MUST lay the page config
of board `rijkshuisstijl/DqKamervragen` over the cases list while it is active, with configuration only.

#### Scenario: Header, figures and tabs
- GIVEN an instance with the voorbeeldzaken example set installed
- WHEN a user opens Kamervragen in Dossiq's navigation
- THEN the page MUST read the title Kamervragen with the line on the three-week term
- AND it MUST show Exporteren and Kamervragen registreren
- AND it MUST show four figures: open, termijn binnen 5 dagen, uitstelbericht verstuurd and op tijd beantwoord
- AND it MUST show the tabs Open, Termijn deze week, Uitstel gevraagd and Beantwoord with their counts

#### Scenario: Columns
- GIVEN the Kamervragen view is active
- THEN the table MUST read Nummer, Onderwerp, Ontvangen, Termijn, Stap and Behandelaar
- AND leaving the view MUST restore the page's own columns

### Requirement: The policy note's overview draws the DqNota board's note card
The beleidsnota case type MUST declare the overview sections of board `rijkshuisstijl/DqNota` and
MUST list only `case-overview-sections` and `case-documents-list` in its overview cards, with configuration only.

#### Scenario: The note's overview
- GIVEN an instance with the beleidsnota package and the voorbeeldzaken example set installed
- WHEN a user opens MVZ-2026-4021
- THEN the Overview tab MUST show Gevraagd besluit with the decision asked of the minister
- AND it MUST show Kerngegevens with Soort, Beleidsterrein, Dossier, Datum, Rubricering and Woo
- AND it MUST show Kern van de nota with its three points
- AND it MUST NOT show the generic case data, priority, locations, case plan, term and flows cards

#### Scenario: Other case types keep the generic Overview cards
@e2e exclude partly covered by tests/vitest/overviewCardsPerCaseType.spec.js ('shows every generic Overview card while the case type lists no cards of its own, or where it lists that card') (vitest: each generic card is visible while the case type lists no cards). Not asserted: a real case of another type opened in a browser
- GIVEN a case type that declares no overview cards
- WHEN a user opens a case of that type
- THEN its Overview tab MUST show the generic cards as before

### Requirement: The policy note's header offers the paraaf buttons in the reader's language
The case page MUST offer three generic header actions, Initial (`route-sign`), Initial with a remark
(`route-sign-with-remark`) and Back to the writer (`route-return`), translated through the app catalogue (Dutch: Paraaf
zetten, Paraaf met opmerking, Terug naar opsteller). They MUST show only while the reader is the person on an open step
of the route decidiq holds for the case (`yourTurn` on `GET /api/cases/{caseId}/approval-route`). The beleidsnota case
type MUST place Terug naar opsteller and Paraaf met opmerking in its header and Paraaf zetten as its primary action, and
MUST NOT declare paraaf `transitionActions`: a paraaf does not move the note's status.

#### Scenario: A Dutch reader on turn sees the board's buttons
@e2e exclude covered by tests/vitest/beleidsnotaParaafButtons.spec.js ('places paraaf as the primary action and the other two in the header', "reads the board's Dutch labels") (vitest)
- GIVEN the beleidsnota package and the voorbeeldzaken example set installed, and Annemiek, on turn at step 3, reading Dutch
- WHEN she opens MVZ-2026-4021
- THEN the header MUST show Terug naar opsteller and Paraaf met opmerking
- AND the primary button MUST read Paraaf zetten
- AND Paraaf met opmerking and Terug naar opsteller MUST ask for a remark before they act

#### Scenario: A reader who is not on turn sees no paraaf buttons
@e2e exclude covered by tests/vitest/beleidsnotaParaafButtons.spec.js ('shows the three acts only to the signer on turn') (vitest)
- GIVEN the same note and Wouter, its writer, whose step is done
- WHEN he opens MVZ-2026-4021
- THEN the header MUST NOT show the three paraaf buttons

#### Scenario: An English reader sees English labels
- GIVEN the same note and Annemiek reading English
- WHEN she opens it
- THEN the buttons MUST read Back to the writer, Initial with a remark and Initial

### Requirement: The signer on turn acts from the note's header
`POST /api/cases/{caseId}/approval-route/actions` with `act` `sign` or `return` and an optional `comment` MUST record the
reader's act on their own open step in decidiq: `sign` with the verb that completes the stage's type (endorsement:
endorsed, advisory: advised with the comment as advice, decisive and others: approved), `return` as returned with the
comment as its reason. It MUST refuse (400, with the reason) an unknown act, a return without a reason, and a reader who
is not the person on an open step, including a step whose stage names nobody but whose route step names someone else;
it MUST answer 404 for a case the reader may not read. The case MUST keep its status; the route walks on.

#### Scenario: The director initials the note
@e2e exclude partly covered by tests/Unit/Service/Cases/CaseApprovalRouteTest.php::testSignRecordsTheStagesVerb (phpunit: initialling an endorsement step records `endorsed` by the reader at that step and announces it). Not asserted: that Parafen then shows her step signed and the director-general's waiting, and that the note keeps its status
- GIVEN Annemiek on turn at step 3 (endorsement) of MVZ-2026-4021
- WHEN she presses Paraaf zetten
- THEN decidiq MUST record an endorsed action by her at step 3
- AND Parafen MUST show her step signed and the director-general's step waiting
- AND the note MUST stay in its status

#### Scenario: Somebody else cannot initial
@e2e exclude covered by tests/Unit/Service/Cases/CaseApprovalRouteTest.php::testRefusals and tests/Unit/Controller/CaseApprovalRouteControllerTest.php::testRefusalsAndFailures (phpunit)
- GIVEN Wouter, who may read MVZ-2026-4021 but is not on turn
- WHEN he posts `act: sign`
- THEN the endpoint MUST answer 400 and decidiq MUST record nothing

### Requirement: The policy note lists its documents in the body
The beleidsnota case type MUST list the generic Overview card `case-documents-list`, which draws the case's documents
as board `rijkshuisstijl/DqNota` draws Documenten. The card MUST read the dossier listing the Files tab reads, so a
reader sees only the documents that tab shows them.

#### Scenario: The Wdto note's documents
@e2e exclude covered by tests/vitest/beleidsnotaDocuments.spec.js ("gives the Wdto note the board's four documents, each with its file") (vitest)
- GIVEN an instance with the beleidsnota package and the voorbeeldzaken example set installed
- WHEN a user opens MVZ-2026-4021
- THEN the Overview tab MUST show Documenten with Nota hoofdlijnen Wdto v3.docx, Brief aan de Tweede Kamer, concept.docx,
  Advies toezichthouder over de Wdto.pdf and Consultatieverslag Wdto, concept.docx
- AND each row MUST show its document type (Nota, Brief, Advies, Verslag)

#### Scenario: Add document opens the Files tab
@e2e exclude covered by tests/vitest/beleidsnotaDocuments.spec.js ('offers Add document in its header, which opens the Files tab') (vitest)
- GIVEN a user on the Overview tab of MVZ-2026-4021
- WHEN the user presses Add document in the Documenten card
- THEN the Files tab MUST open

#### Scenario: Other case types show no Documenten card
@e2e exclude covered by tests/vitest/beleidsnotaDocuments.spec.js ('shows only on a case whose type lists it') (vitest)
- GIVEN a case type that does not list `case-documents-list`
- WHEN a user opens a case of that type
- THEN its Overview tab MUST NOT show the Documenten card

### Requirement: The policy note shows its sign-off route
The beleidsnota case type MUST list the generic Overview card `case-approval-route`, which draws the route the case
travels for sign-off as board `rijkshuisstijl/DqNota` draws Parafen: one row per step in order, with the signer's
name and role, when they signed or since when the step waits, the step's state, and the signer's remark. The route
MUST be read from decidiq (its route engine's stages for the case and its approval actions) and MUST NOT be stored on
the case. `GET /api/cases/{caseId}/approval-route` MUST answer `{routed, yourTurn, steps}` to a user who may read the case and
404 to one who may not.
The voorbeeldzaken example set MUST seed the Wdto note's route as optional decidiq objects: the approval route with the
board's five steps, the five decision stages (two decided, the director's active, the DG's and the minister's pending)
and Wouter's and Daan's approval actions; every one of them MUST be found after the install, also when dossiq was
enabled before decidiq (workspace-demo's ministry order).

#### Scenario: The Wdto note's route
@e2e exclude covered by tests/Unit/Service/Cases/CaseApprovalRouteTest.php::testTheRouteAsTheBoardReadsIt and tests/Unit/Service/Cases/CaseApprovalRouteTest.php::testAnotherReaderAndAReturnedStep (phpunit)
- GIVEN an instance with decidiq, the beleidsnota package and the voorbeeldzaken example set installed
- WHEN Annemiek opens MVZ-2026-4021
- THEN the Overview tab MUST show Parafen with Wouter Dijkstra (submitted), Daan Mulder (approved with a remark, and
  the remark under his row), Annemiek Vos (your turn), De directeur-generaal and De minister (not yet)
- AND the card header MUST read 2 of 5 signed
- AND another reader MUST see Annemiek's step as waiting, not as theirs

#### Scenario: No decidiq or no route
@e2e exclude partly covered by tests/Unit/Service/Cases/CaseApprovalRouteTest.php::testNotRouted (phpunit: without decidiq, or for a case decidiq holds no route for, the service answers not routed). Not asserted: the endpoint's `routed: false` body, the card's wording, and the example set installing without the route
- GIVEN an instance without decidiq, or a case decidiq holds no route for
- WHEN a user opens a case whose type lists `case-approval-route`
- THEN the endpoint MUST answer `routed: false` with no steps and the card MUST say the case is not on a sign-off route
- AND the voorbeeldzaken example set MUST install without the route on an instance without decidiq

#### Scenario: Other case types show no Parafen card
@e2e exclude covered by tests/vitest/beleidsnotaParafen.spec.js ('shows only on a case whose type lists it') (vitest)
- GIVEN a case type that does not list `case-approval-route`
- WHEN a user opens a case of that type
- THEN its Overview tab MUST NOT show the Parafen card

#### Scenario: The ministry builds with the stages
- GIVEN workspace-demo's ministry setup, dossiq enabled before decidiq, on PostgreSQL
- WHEN the voorbeeldzaken set is installed
- THEN the install MUST report the five decision stages found afterwards and every declared object on the instance
