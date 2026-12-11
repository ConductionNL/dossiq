# case-page Specification

## Purpose
What dossiq does for case page. The requirements were first written by the change `screens-round12-domain-case-cards` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-screens-round12-domain-case-cards/`) and cover: The case page shows the cards of its case type's domain (REQ-DCC-1); A case type picks the side cards of its cases; The decision stage of a domain case shows the What now? card; The LHS advice page shows the next act; and 4 more.

## Requirements

### Requirement: The case page shows the cards of its case type's domain (REQ-DCC-1)

`CaseDetail` in the simple profile SHALL show the Hearing, Advice of the
committee and Appeal cards only for a case whose case type category is
"Bezwaar en beroep", the Grant application card only for "Subsidies", the
Consent card only for the social domain or a case naming a family plan, and
the Bids card only for "Inkoop en leveranciers". Each card SHALL list only
records that name this case.

#### Scenario: A permit case shows no objection cards
@e2e exclude measured against boards DqBezwaar and DqCase by the round 12 pixel check, not an e2e flow

- **GIVEN** a case whose case type category is Vergunningen
- **WHEN** you open the case
- **THEN** the side column SHALL show none of the six domain cards

### Requirement: A case type picks the side cards of its cases

A case type MAY list `sideCards`, ids of the case page's side cards. A case of
a type that lists cards SHALL show those cards, in that order, each still
following its own condition. A case of a type that lists none SHALL show the
default column: deadline, requester, handling and work instruction, then the
domain cards whose conditions hold.

#### Scenario: A case type without the setting
- GIVEN a case of a case type with no `sideCards`
- WHEN the case page opens
- THEN the side column starts with deadline, requester, handling and work instruction

#### Scenario: A case type with the setting
- GIVEN a Melding Jeugdwet case, whose case type lists the banner stack, consent and who
- WHEN the case page opens
- THEN the side column shows those cards in that order and no generic card

### Requirement: The decision stage of a domain case shows the What now? card

The status a domain case type uses for weighing and deciding SHALL carry the
`review` role, and a case type SHALL NOT give one role to two statuses.

#### Scenario: An objection after the committee's advice
- GIVEN an objection case in status "Advies uitgebracht"
- WHEN the case page opens
- THEN the What now? card for the review stage shows

### Requirement: The LHS advice page shows the next act

The LHS advice page SHALL show a What now? card for the intervention the
advice settles on.

#### Scenario: A penalty order
- GIVEN an advice whose final intervention is a penalty order
- WHEN the page opens
- THEN the card asks for the pre-announcement and the two-week period for a view

### Requirement: A case type keeps its own What now? texts

A case type MAY declare `nextStep` with its own stages (title, checklist and what follows per stage). The case page
SHALL read them through `nextStep.stagesFrom` and SHALL keep its own stages for a case type that declares none.

#### Scenario: An objection with its own wording
- GIVEN the Bezwaar case type declares its own text for the review stage
- WHEN an objection in that stage opens
- THEN the What now? card reads the case type's text, and a permit case still reads the page's

### Requirement: The stage action stands aside where the what-now card does

The case page SHALL not draw the stage's primary action in the header beside a tab where the what-now card stands aside; the action SHALL stay under More.

#### Scenario: the AI oversight tab
@e2e exclude config pinned by tests/vitest/stageActionAsideOnAiTab.spec.js; behaviour tested in nextcloud-vue

- **GIVEN** a case in progress
- **WHEN** the handler opens the AI oversight tab
- **THEN** the header SHALL show Bericht, Bewerken, the layers button and Meer, and no Volgende stap

### Requirement: The case plan's note sits beside its title

The simple case page's Zaakplan card SHALL carry its line about the plan as the card's note at the right of the title
row, and no line under the title.

#### Scenario: Zaakplan on a Woo case
- **GIVEN** a case with an adaptive plan, opened on the simple case page
- **THEN** the Zaakplan title row ends with "Mijlpalen en onderdelen van deze zaak"
- **AND** the first plan row follows the title row

### Requirement: The social and enforcement Historie cards draw compact rows

The side card Historie of a social-domain case and of an enforcement advice SHALL draw its stacked rows compact, 10px
above and below, the first row 10px under the title, as DqSocialDomain and DqEnforcement draw them.

#### Scenario: DqSocialDomain Historie

- **GIVEN** a Melding Jeugdwet case in the board look
- **WHEN** its Historie card lists "Inzage medisch verslag" with "Fatma Kaya · doel onderzoek · 6 okt"
- **THEN** the action starts 21px under the card title and the row is padded 10px above and below

#### Scenario: DqEnforcement Historie

- **GIVEN** an enforcement advice in the board look
- **WHEN** its Historie card lists "Advies berekend" with "Systeem · 24 okt 13:37"
- **THEN** the row is padded 10px above and below

### Requirement: The social domain side column reads like its board

A Melding Jeugdwet case SHALL show its side cards in the order notice,
Consent, Who, Status. Consent SHALL show the newest consent on the case as
label-left facts (purpose, given by, recorded with date and channel, valid
until), and Who SHALL show each person on the case behind their initials with
their name and role on one line.

#### Scenario: the Oosthaven case
- GIVEN the Melding Jeugdwet case of the Oosthaven family with a written consent by both parents for "Onderzoek naar jeugdhulp" and no end date
- WHEN the case page opens
- THEN the side column reads Bijzondere persoonsgegevens, Toestemming, Wie, Status in that order
- AND Toestemming reads "Doel: Onderzoek naar jeugdhulp", "Gegeven door: Beide ouders", "Geldig tot: Tot intrekking"
- AND Wie reads "FK Fatma Kaya, regisseur, jeugdteam"

### Requirement: A consent can be withdrawn from its card

The Consent card SHALL carry "Withdraw consent" while the newest consent may be
withdrawn and is not withdrawn yet. Confirmed, it SHALL mark the consent
withdrawn and end it today, changing no other field.

#### Scenario: the parents withdraw their consent
- GIVEN the Oosthaven consent, withdrawable and not withdrawn
- WHEN the handler chooses "Toestemming intrekken" and confirms
- THEN the consent is PATCHed with `withdrawn: true` and `validTo` today

### Requirement: The social domain side column ends with the case's history

On a case type that holds special categories of personal data the side column
SHALL show, before Status, the case's latest audit events without reads, and
an access purpose SHALL read as the purpose the reader gave.

#### Scenario: Fatma opened the case for handling
- GIVEN Fatma Kaya opened the Oosthaven case stating the purpose "handling"
- WHEN the case page opens
- THEN Historie lists "Zaak ingezien, doel behandeling" by Fatma Kaya

### Requirement: A social domain case offers to plan a case meeting

A social domain case that is not archived SHALL offer "Plan a case meeting",
which asks the meeting's date and agenda and files the meeting on this case.
Melding Jeugdwet SHALL list it as its quick action, above the case.

#### Scenario: Overleg plannen on the Oosthaven case
- GIVEN the Melding Jeugdwet case of the Oosthaven family
- WHEN the case page opens
- THEN "Overleg plannen" stands above the case and opens a form for the date and agenda of a meeting on this case

### Requirement: The household reads as a table

"Andere zaken van dit huishouden" SHALL list its rows as a table with the
columns Zaak, Zaaktype, Status and Zichtbaar voor u. A case the reader may open
SHALL show its number and title, type, status and "Ja"; an other-domain
existence SHALL show its domain, its contact and "Alleen dat hij bestaat", and
nothing more.

#### Scenario: one case the reader may open and one other-domain existence
- GIVEN the Oosthaven household with a Wmo case the reader may open and a case in another domain the reader may not open
- WHEN the case page opens
- THEN "Andere zaken van dit huishouden" shows a table with the columns Zaak, Zaaktype, Status and Zichtbaar voor u
- AND the Wmo case row shows its number and title, its case type, its status and "Ja"
- AND the other-domain row shows only its domain, its contact and "Alleen dat hij bestaat"

### Requirement: The seats card reads as the board

The case's Zetels card SHALL show the subtitle "Wie het werk doet en wie ervoor staat", one column of pairs, and "Nee" /
"Niemand" for a hand-over that is not pending.

#### Scenario: no hand-over
- **GIVEN** a case with a handler and no hand-over
- **THEN** the card shows the label "Wacht op oppakken" with the value "Nee", and the label "Doorgegeven aan" with the value "Niemand", label and value apart as the board draws them

### Requirement: The case's next actions are ruled rows

The Taken tab's "Wat hierna komt" SHALL list the planned actions as rows under a rule, each with a calendar tile, the
action, its owner and its planned date at the end, and SHALL say how many are planned in its title row.

#### Scenario: two planned actions
- **GIVEN** a case with two planned actions
- **THEN** the card reads "2 gepland" and lists them by planned date, first the soonest

### Requirement: The sub-cases table names status and handler

The sub-cases table SHALL show each sub-case's status by name as a toned pill and its handler as a person under "Behandelaar", with the board's footnote under the table.

#### Scenario: two sub-cases
- **THEN** the rows read "In behandeling" / "Ontvangen" and "Lars de Koning" / "Pieter Jansen", never a uuid or a uid

### Requirement: A case type declares its Overview cards
A case type MAY list `overviewSections`. A case of that type SHALL show one card per section on the Overview tab. A row SHALL read the named case property, then the case field, and SHALL show a dash when neither holds a text or a number. A case type without sections SHALL keep its Overview as it was.

#### Scenario: A complaint
- GIVEN a case of type Klacht behandeling with a hearing date in its properties
- WHEN the Overview tab opens
- THEN the Hoorgesprek card shows that date, and the priority and locations cards are left out

#### Scenario: A case type without sections
- GIVEN a case type with no `overviewSections`
- WHEN the Overview tab opens
- THEN no section card is drawn

### Requirement: A grant passes through its advances
The Subsidie case type SHALL hold the status Voorschotten between In behandeling and Beschikt, reachable from In behandeling and leading to Beschikt. Beschikt SHALL stay a closed status.

#### Scenario: A granted case with advances
- GIVEN a grant in In behandeling
- WHEN the handler starts the advances
- THEN the case stands at Voorschotten and can still move to Beschikt

### Requirement: The case's incidents are rows on the Taken tab

The Taken tab's Incidents card SHALL list a case's incidents as rows ordered by `eventDate` ascending. Each row SHALL show
the description, the event date, the reporter, the owner and the recording date, plus the state as a toned pill. Add
SHALL open the incident form for this case.

#### Scenario: an incident reported late
- **GIVEN** an incident on 5 Oct, recorded on 15 Oct
- **WHEN** the Taken tab opens
- **THEN** its row reads the description, then "5 okt · gemeld door … · vastgelegd 15 okt", with an amber "Open" pill

### Requirement: The priority card explains the priority

The Overview's priority card SHALL show the case's priority as a pill in its
title row and, as label-left rows, the derived priority with the impact and
urgency it came from, whether it was overridden ("No" when it was not) and the
floor a rule raised it to. It SHALL end with the line on how the priority is set.

#### Scenario: a case nobody overrode
- GIVEN a case with priority `high`, derived `high` from impact `medium` and urgency `high`, and no override
- WHEN the Overview tab shows
- THEN the Priority card's title row carries the pill "High"
- AND its rows read "Derived: High, from impact medium and urgency high" and "Overridden: No"

### Requirement: The priority can be overridden from its card

The priority card SHALL carry an "Override priority" action on a case that is
not archived. It SHALL open a form asking the override and its reason and SHALL
save only those two fields on the case.

#### Scenario: a handler overrides the priority
- GIVEN an open case
- WHEN the handler chooses "Override priority", picks Urgent and gives a reason
- THEN the case is PATCHed with `priorityOverride` and `priorityOverrideReason` only

### Requirement: The Locaties card is a short map with zoom and fit

The case's Locaties card SHALL draw its map 120px high with zoom and fit-all
buttons and without locate or fullscreen buttons.

#### Scenario: The card's map
@e2e exclude The map's controls are asserted in the change's vitest (task 1.2); the example location of task 2.1 is example data, checked by ZuiddrechtLindelaanLocationTest.

- **GIVEN** a case with a location
- **WHEN** the Locaties card renders
- **THEN** its map SHALL be 120px high with zoom and fit-all buttons
- **AND** it SHALL show no locate and no fullscreen button

### Requirement: The simple People tab lists the case's access links

The simple profile's People tab SHALL end with a Toegang card that lists the case's access links from the link list the Sharing tab reads. Each row SHALL show the holder's initials in a 32px circle, "Link for {label}", what the holder may do, and a pill for a revoked, expired or paused link or the date a live link expires. A live or paused link SHALL end in an icon button that revokes it. The card's Share button SHALL open the sidebar Sharing tab.

#### Scenario: a live link with an end date

- GIVEN a case with a read-only link for "Sanne de Vries" that expires on 15 November
- WHEN a handler the case is assigned to opens the Betrokkenen tab
- THEN the Toegang card shows "Link voor Sanne de Vries" with SV at 32px, "Alleen lezen, zonder account · de link kan eindigen", the pill "Verloopt 15 nov" and the button "Link intrekken"

#### Scenario: a reader the case is not assigned to

- GIVEN a colleague the case is not assigned to
- THEN the Toegang card says only the people the case is assigned to can see its links

#### Scenario: Share

- WHEN the handler clicks "Delen"
- THEN the case's sidebar opens on the Delen tab

### Requirement: A case type can replace the generic Overview cards

A case type MAY list `overviewCards`. A case of a type that lists cards SHALL
show no generic Overview card (request, case data, priority, locations, plan,
term and payment, flows, hours); a case of a type that lists none SHALL show
them as before. A domain card SHALL follow its own condition either way.

#### Scenario: A case type without the setting
- GIVEN a case of a case type with no `overviewCards`
- WHEN the Overview tab opens
- THEN it shows the request and case data cards as before

#### Scenario: A case type with the setting
- GIVEN a Melding Jeugdwet case, whose case type lists `case-summary`
- WHEN the Overview tab opens
- THEN it shows the summary card and no generic card

### Requirement: The case tabs in the Acties menu carry icons

Every case tab that sits in the Acties menu (an `overflow` tab) SHALL declare
an icon that dossiq registers, so the menu draws it in front of the label.

#### Scenario: Notities in the menu
- GIVEN the case page in the simple profile
- WHEN the Acties menu lists the Notes tab
- THEN the tab declares a registered icon (NoteTextOutline)

### Requirement: The report card names the handler

The report card of a case SHALL show the handler by display name and team, not by user id, under the case type's
handler label (`case-type-handler-label`: "Behandelaar" when the case type declares none).

#### Scenario: DqSocialDomain

- **GIVEN** a youth case of the Melding Jeugdwet case type, whose handler label is "Regisseur", handled by Fatma Kaya of the jeugdteam
- **THEN** De melding's field Regisseur reads "Fatma Kaya, jeugdteam", as board DqSocialDomain draws it

### Requirement: The report card lays its facts out in three columns

The report card SHALL lay its facts out in three columns, as board DqSocialDomain draws De melding.

#### Scenario: DqSocialDomain De melding

- **THEN** Zaaktype, Grondslag and Gemeld door share the first row, Onderzoek klaar, Regisseur and Gezinsplan the second

### Requirement: A social domain case lists its investigation steps

Melding Jeugdwet SHALL carry a sensitive list-of-records field
`onderzoeksstappen`. The case page SHALL show an "Onderzoek" tab that lists
those steps from the case as the reader received it, and counts them; a reader
who does not receive sensitive answers SHALL see no steps.

#### Scenario: the Oosthaven case
- GIVEN the Oosthaven example case with two investigation steps
- WHEN a dossiq-sensitive reader opens it
- THEN the tab reads "Onderzoek 2" and lists "Gesprek met de ouders..." and "Informatie opgevraagd bij school..."

### Requirement: The social history shows what people did and which documents they viewed

The case page's social side history SHALL leave out entries by the System actor, and SHALL label a document view with the
document's name.

#### Scenario: Fatma Kaya opens the medical report

- **WHEN** Fatma Kaya opens "Medisch verslag" on the case
- **THEN** the Historie card shows "Inzage Medisch verslag" with her name and the date

### Requirement: The note form is its own card under the history

The case Historie tab SHALL show the history card and, under it, a "Notitie
toevoegen" card holding the note form. The history card's "Notitie toevoegen"
button SHALL bring that card into view.

#### Scenario: writing a note
- GIVEN the Historie tab of a case
- WHEN the handler writes a note in the "Notitie toevoegen" card and adds it
- THEN the history card above lists the note

#### Scenario: both cards framed and titled
- GIVEN the Historie tab of a case
- WHEN it opens
- THEN the history and the note form each stand in a card, the note card titled "Notitie toevoegen" with "Komt op de tijdlijn hierboven, intern tenzij u hem zichtbaar maakt" under it

### Requirement: The Who card is a short unruled list

The case page's side card "Who" SHALL list its people as a stacked list (`density: "stacked"`), with no rule above a row.

#### Scenario: DqSocialDomain

- **GIVEN** the case "Melding Jeugdwet gezin Oosthaven"
- **THEN** "Wie" lists Fatma Kaya and Pieter Jansen 10px apart, with no rule between them

### Requirement: The case's hours card reads like the board

The case page SHALL place humaniq's hours leaf with the case named in its week
line, a compact header that keeps the timer reachable, and the note that the
hours come through humaniq.

#### Scenario: a case with hours this week
- GIVEN a case with 11.5 hours booked this week
- WHEN the Overview shows "Uren registreren"
- THEN the week line ends "11,5 uur op deze zaak" and "Timer starten" stands under the form

### Requirement: A case type picks the tabs of its cases

A case type MAY list `tabs`, ids of the case page's tabs. A case of a type that lists tabs SHALL show those tabs, in that order, and no others; each listed tab SHALL still follow its own condition. A case of a type that lists none, or lists only ids the page does not have, SHALL show every tab as before. Every tab of the case page SHALL carry an id a case type can name.

#### Scenario: An inschrijving shows its own tabs
- **GIVEN** a case type Inschrijving eenmanszaak with `tabs` ["overview", "case-files", "case-tasks-card", "case-timeline-panel"]
- **WHEN** a handler opens a case of that type
- **THEN** the tab strip reads Overview, Files, Tasks, History, in that order, and no other tab

#### Scenario: A case type without tabs
- **GIVEN** a case type that lists no `tabs`
- **WHEN** a handler opens a case of that type
- **THEN** the case shows every tab, as before

### Requirement: The case type editor offers the case page keys

The case type page SHALL offer a Case page card whose edit dialog holds exactly `tabs`, `sideCards`, `headerActions` and `primaryAction`, in both the full and the simple structure.

#### Scenario: An administrator sets the tabs
- **WHEN** an administrator opens a case type and its Case page card
- **THEN** they can set the tabs, side cards, header buttons and primary button of its cases there

### Requirement: An overview card can look the case up in another register

A case type's overview section SHALL be able to declare a `lookup` naming a register, a schema and a `match` of filter
keys to case properties. The case page SHALL read the objects of that register and schema that match the case's values
and draw one row per found object from the section's `label` and `value` templates. When nothing matches it SHALL show
the `notFoundPill` and `notFound` texts; when the case lacks a matched value, or the read fails, it SHALL show the
`unknown` text and SHALL NOT read.

#### Scenario: The address exists

- **GIVEN** a case with postcode 3811KX and house number 12
- **AND** a section whose lookup matches bag/nummeraanduiding on `postcode` and `huisnummer`
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL show the address found with its `found` pill

#### Scenario: Other objects reference the same value in an array

- **GIVEN** a section whose lookup matches kvk/vestiging on `_element[adressen][postcode]` and `_element[adressen][huisnummer]`
- **AND** three branches registered at that address
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL list the three branches

#### Scenario: Nothing matches

- **GIVEN** a case whose address is in no object of the looked-up schema
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL show its `notFoundPill` and `notFound` texts and no rows

#### Scenario: The case lacks the data

- **GIVEN** a case without a house number
- **WHEN** the reader opens the case's overview
- **THEN** the card SHALL show its `unknown` text and SHALL NOT read the other register

### Requirement: The sole proprietorship registration checks its visiting address

The shipped sole proprietorship registration case type SHALL carry the visiting address (street, house number, postcode,
place) and SHALL declare two lookup cards: the address in the BAG (bag/nummeraanduiding) and the other registrations at
that address (kvk/vestiging). The KVK example set SHALL fill the address of its counter case.

#### Scenario: The counter case shows the bakery's address and its neighbours

- **GIVEN** the KVK example set with the BAG addresses installed
- **WHEN** the clerk opens HR-2026-0412
- **THEN** "Adres in de BAG" SHALL show Broodmarkt 12, 3811KX Amersfoort as existing
- **AND** "Andere inschrijvingen op dit adres" SHALL list the three businesses registered at Broodmarkt 12

### Requirement: A case type declares its transition buttons

The caseType schema SHALL declare an optional `transitionActions` list of `{ id, label, to | transition, reason?, icon?, successMessage? }`. The case page SHALL read it through `transitionActionsFrom: "@context.caseType.transitionActions"`, so each entry becomes a header button of type `transition` that the case type's `headerActions` and `primaryAction` can name. A button SHALL move the case through OpenRegister's `/transition`, as a stage click does. It SHALL show only while its move is open from the case's status, and SHALL be disabled with the guard's sentence while a guard blocks it. A case type that declares none SHALL keep today's header.

#### Scenario: Confirming a registration

- **GIVEN** the case type Inschrijving eenmanszaak declares `confirm-registration` (to Ingeschreven) as its primary action
- **WHEN** a handler who claimed a case in Beoordeling with every guard met clicks "Inschrijving bevestigen"
- **THEN** the dialog asks for the result, and the case moves to Ingeschreven

#### Scenario: A required document is missing

- **WHEN** the Identiteitsbewijs document is missing
- **THEN** "Inschrijving bevestigen" is greyed out, with the guard's sentence

#### Scenario: Refusing asks for the ground

- **WHEN** the handler clicks "Weigeren (Hrb 5)"
- **THEN** a dialog asks for the ground (required) and the result, and the ground is the move's comment

#### Scenario: The editor offers the field

- **WHEN** an administrator opens a case type's Case page card
- **THEN** it lists `transitionActions` beside `tabs`, `sideCards`, `headerActions` and `primaryAction`

### Requirement: The Toegang card lists the teams and groups that can open the case

The Toegang card on the simple People tab SHALL list, before the case's access links, the
users and groups that hold access to the case, read from OpenRegister's grants list for the
case (`an-object-lists-its-grants-with-their-origin`). Each row SHALL show a group icon or
the user's initials at 32px, the display name, and a line saying where the access came from.
The service account SHALL NOT be shown. The card SHALL NOT decide who has access; it shows
what OpenRegister answers.

#### Scenario: a handling team through the case type
- GIVEN a case of a case type whose handling team is the group "Team Woo en informatie"
- WHEN the assignee opens the Betrokkenen tab
- THEN the Toegang card shows a row with a group icon, "Team Woo en informatie" and "via het zaaktype"

#### Scenario: a group a colleague shared the case with
- GIVEN Pieter Jansen shared the case with the group "Juridische zaken"
- WHEN the assignee opens the Betrokkenen tab
- THEN the Toegang card shows a row with a group icon, "Juridische zaken" and "gedeeld door Pieter Jansen"

#### Scenario: a share on the main case
- GIVEN a sub-case whose main case Pieter Jansen shared with Tom Visser
- WHEN the assignee of the sub-case opens its Betrokkenen tab
- THEN the Toegang card shows a row with TV at 32px, "Tom Visser" and "via de hoofdzaak, gedeeld door Pieter Jansen"

#### Scenario: English
- GIVEN the user's language is English
- THEN the rows read "via the case type" and "shared by Pieter Jansen"

#### Scenario: a colleague the case is not assigned to
- GIVEN a member of the handling team the case is not assigned to
- WHEN they open the Betrokkenen tab
- THEN the grant rows are replaced by "Alleen de mensen aan wie deze zaak is toegewezen zien wie toegang heeft"
- AND the link rows above keep their own answer

#### Scenario: the grants cannot be read
- GIVEN OpenRegister answers 500 for the case's grants
- THEN the grant rows show "Kon niet lezen wie toegang heeft" and never an empty list

#### Scenario: who can open the case comes before the links
- GIVEN case 710d44a4 has the group grants "Team Woo en informatie" and "Juridische zaken" and the access link "Link voor Sanne de Vries"
- WHEN the reader opens Betrokkenen
- THEN the Toegang card lists the two groups first and the link under them, as DqCaseParties draws it

### Requirement: The case page shows its task panel beside the tabs (REQ-CRS-17)

The case page SHALL show the case's tasks in a panel beside the tabs, not inside one of them. The panel SHALL stay in view while the reader switches tabs.

Rows: `3.18` (dossiq matrix).

#### Scenario: The panel stays while tabs change
@e2e exclude needs buildiq's page-layout leaf with a published layout; covered by tests/vitest/servedPageLayout.spec.js and tests/vitest/servedTaskPanelFolds.spec.js
- **GIVEN** a case with two open tasks
- **WHEN** you open the Documents tab and then the History tab
- **THEN** the task panel beside the tabs lists both tasks the whole time

### Requirement: A case type's page offers every widget kind the matrix names (REQ-CRS-46)

An administrator SHALL be able to place each of these widget kinds on a case type's page: fields, table, collection, form, highlight, image, map, metro line, person card, text, divider and a custom widget. Each kind SHALL render from the case's own data, and a kind whose data is absent SHALL show its empty state instead of an error.

#### Scenario: An administrator places a metro line and a person card
@e2e exclude needs buildiq's page layout editor; covered by tests/vitest/caseTypePageWidgetKinds.spec.js, verified live 3 Dec 2026 (tasks.md 2.19)
- **GIVEN** a case type whose page has one widget tab
- **WHEN** the administrator adds a metro line widget and a person card widget to that tab and publishes the case type
- **THEN** a case of that type SHALL show the metro line with its statuses and the person card of its requester

#### Scenario: A widget without data shows its empty state
@e2e exclude needs buildiq's page layout editor; covered by tests/vitest/caseTypePageWidgetKinds.spec.js
- **GIVEN** a case page with an image widget bound to a field the case leaves empty
- **WHEN** a handler opens the case
- **THEN** the image widget SHALL show its empty state and the other widgets SHALL render
