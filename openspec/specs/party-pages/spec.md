# party-pages Specification

## Purpose
What dossiq does for party pages. The requirements were first written by the change `contacts-bsn-plain-head` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-contacts-bsn-plain-head/`) and cover: The contacts list neither sorts nor filters on the BSN; A party's list cards rule above their first row; A finished case's pill is green; A case pill takes its status type's colour; and 4 more. The contact and organisation states the pipelinq client boards gained (account owner, note templates, deletion and AVG requests, an ended relationship, BRP failures, mail from an unknown address, the relationship filter) follow decision 305.

## Requirements

### Requirement: The contacts list neither sorts nor filters on the BSN

The contacts list SHALL NOT offer sorting or a header filter on the BSN column.

#### Scenario: DqContacts BSN head
@e2e exclude covered by tests/vitest/contactsBsnPlainHead.spec.js (vitest: the BSN column of the Contacts list neither sorts nor filters, so its head is a plain label)
@e2e exclude covered by tests/vitest/contactsBsnPlainHead.spec.js ('neither sorts nor filters': the BSN column is neither sortable nor filterable, so its head renders as a plain label) (vitest)

- **THEN** the BSN head is a plain label

### Requirement: A party's list cards rule above their first row

The Zaken, Tickets and Laatste contactmomenten cards of a contact or organisation page SHALL draw a hairline above
their first row.

#### Scenario: DqContact cards rule above their first row
@e2e exclude covered in part by tests/vitest/partyCardsRuleAbove.spec.js (vitest: the Zaken, Tickets and Laatste contactmomenten widgets of both party pages declare ruleAbove). Not asserted: the rendered line
@e2e exclude covered by tests/vitest/partyCardsRuleAbove.spec.js ('rules above its first row': the Zaken, Tickets and Laatste contactmomenten widgets of both party pages set ruleAbove) (vitest); the drawn hairline itself is not measured

- **THEN** a line runs under "Zaken" above the first case

### Requirement: A finished case's pill is green

The contact and organisation pages' Zaken cards SHALL colour a finished case's status pill green and an open case's
purple.

#### Scenario: DqContact finished case pill is green
@e2e exclude covered in part by tests/vitest/partyCasesFinalGreen.spec.js (vitest: the Zaken card colours a case pill from its status type colour, status.colour). Not asserted: that Afgehandeld resolves to green
@e2e exclude covered in part by tests/vitest/partyCasesFinalGreen.spec.js ("colours a case by its status type's colour": the pill takes its colour from the status type, not from a hard-coded variant) (vitest); that the finished status type is configured green is seed data and has no test here

- **GIVEN** Sanne's finished case "Kapotte lantaarnpaal Lindelaan"
- **THEN** its "Afgehandeld" pill is green

### Requirement: A case pill takes its status type's colour

The contact and organisation pages' case pills SHALL take the colour of the case's status type.

#### Scenario: DqOrganisation case status pill colours
@e2e exclude covered in part by tests/vitest/partyCasesFinalGreen.spec.js (vitest: the Zaken card and the open case side card colour the pill from the status type colour, status.colour). Not asserted: the teal and green values
@e2e exclude covered in part by tests/vitest/partyCasesFinalGreen.spec.js (the Zaken card and the open case side card take the pill colour from the status type) (vitest); the teal and green values themselves are seed data and have no test here

- **THEN** "Besluitvorming" is teal and "Afgehandeld" green

### Requirement: The party lists show eight rows per page

The contacts and organisations lists SHALL show eight rows per page.

#### Scenario: DqOrganisations eight rows per page
@e2e exclude covered in part by tests/vitest/partyListsEightPerPage.spec.js (vitest: the Contacts and Organisations lists declare pagination limit 8). Not asserted: the pager position after the eighth row
@e2e exclude covered in part by tests/vitest/partyListsEightPerPage.spec.js ('pages by eight': the contacts and organisations lists are configured with a limit of 8) (vitest); the pager following the eighth row is the library's and has no test here

- **GIVEN** 23 organisations
- **THEN** the first page shows 8 and the pager follows the eighth row

### Requirement: Reachable via is one paragraph

The contact page's "Reachable via" card SHALL write the last contact and the registration note as one muted paragraph. Without a contact moment, it SHALL still show the note.

#### Scenario: Sanne
@e2e exclude covered in part by tests/vitest/reachableViaOneParagraph.spec.js ('writes the last contact as a muted line and joins the note to it') (vitest); the full Dutch sentence is assembled from catalogue strings and is not asserted as one

- **THEN** it reads "Laatst contact op 14 oktober, via e-mail. Telefoon en e-mail staan niet in de basisregistratie."

### Requirement: A party case row names its handler

The case rows on the contact and organisation pages SHALL end their meta line with the case's handler by display name, and drop that part when the case has no handler.

#### Scenario: DqContact Zaken card
@e2e exclude covered in part by tests/vitest/partyCaseRowsHandler.spec.js (vitest: the Zaken card reads number, case type and handler as parts and the Dutch label is "behandelaar"). Not asserted: the rendered row for case 2026-0110
@e2e exclude covered by tests/vitest/partyCaseRowsHandler.spec.js ('reads number, case type and handler as parts' and 'writes the handler part as "behandelaar"': the row is number, case type and handler, in Dutch) (vitest)

- **THEN** a row reads "2026-0110 · Woo-verzoek · behandelaar Pieter Jansen"

#### Scenario: DqOrganisation open case side card
@e2e exclude covered in part by tests/vitest/partyCaseRowsHandler.spec.js (vitest: the open case side card reads number and handler as parts). Not asserted: the rendered row
@e2e exclude covered by tests/vitest/partyCaseRowsHandler.spec.js ('reads number and handler as parts' and 'writes the handler part as "behandelaar"') (vitest)

- **THEN** the row reads "2026-4833 · behandelaar Mehmet Yıldız"

### Requirement: A party's address is two lines of one block

The contact and organisation side cards SHALL show the address as two lines of one block, and the map link SHALL carry a map pin.

#### Scenario: DqOrganisation KvK en adres
@e2e exclude covered in part by tests/vitest/partyAddressTwoLines.spec.js (vitest: the postcode line joins the street line with a break and the map link carries a map pin icon). Not asserted: the 22px distance

- **THEN** "Oosthavenweg 12" and "2999 AJ Zuiddrecht" are 22px apart, and "Zaken op de kaart" follows a map pin

### Requirement: A contact names the colleague who owns it

A contact page SHALL show the contact's account owner, the colleague who manages the contact, with the contact's other facts. It mirrors pipelinq `unify-client-contact` REQ-PUCC-008 (decision 305). Ownership SHALL NOT restrict who may read or edit the contact.

#### Scenario: DqContact Accounteigenaar names the managing colleague
@e2e exclude covered in part by tests/vitest/partyOverviewCardOrder.spec.js (vitest: the contact card declares the Account owner field from accountOwner as a user). Not asserted: the line "de collega die dit contact beheert"

- **GIVEN** Sanne de Vries, managed by Pieter Jansen
- **THEN** her facts read "Accounteigenaar" with "Pieter Jansen, de collega die dit contact beheert"

### Requirement: A contact's notes start from a template

A contact page SHALL carry a Notities card with "Notitie toevoegen" and a Sjablonen list the administrator keeps under Notitiesjablonen. It mirrors pipelinq `entity-notes` Note Templates (decision 305).

#### Scenario: DqContact with templates

- **GIVEN** the templates Eerste contact, Terugbelgesprek, Klachtafhandeling and Afspraak gemaakt
- **WHEN** a handler opens Sjablonen on the Notities card
- **THEN** the four templates are listed

#### Scenario: DqContact without notes

- **GIVEN** a contact without notes
- **THEN** the card reads "Nog geen notities bij dit contact."

### Requirement: Deleting a contact and the AVG requests sit under Meer

A contact page SHALL offer, under Meer, "Contact verwijderen", "Gegevens exporteren (inzage)", "Gegevens wissen (verwijderverzoek)" and "Relatie beëindigen". Deleting SHALL always ask for confirmation, and the AVG actions SHALL show only to whoever holds the right. It mirrors pipelinq `client-management` Client Deletion and GDPR Data Subject Rights (decision 305).

#### Scenario: DqContact deletion names what hangs on the contact
@e2e exclude covered by tests/vitest/contactDelete.spec.js ("deletes the person and leaves for the contact list", "always asks first, naming the cases and tickets that hang on the contact" and "speaks the board words in Dutch") (vitest)

- **GIVEN** Sanne de Vries with 8 cases and 4 tickets
- **WHEN** a handler chooses Contact verwijderen
- **THEN** the confirmation names both numbers ("Zaken met Sanne de Vries: 8. Tickets: 4.") and says the cases and tickets keep their data but no longer point to this contact
- **AND** "Toch verwijderen" deletes the contact and opens the contact list; "Annuleren" keeps it
- **AND** when a number cannot be read the confirmation asks "Dit contact verwijderen?" without numbers

The board's sentence "hangt aan 8 zaken en 4 tickets" reads wrong at one case or one ticket ("1 zaken"); the label-and-number form says the same for every count.

#### Scenario: DqContact access export
@e2e exclude covered in part by tests/vitest/contactAvgRequests.spec.js::'contact-avg-export files a inzage case for this contact' (the Meer action files an access-request case for the contact and is hidden from anyone who may not file a case) (vitest); the exported file, its CSV form and its contents belong to the case's own export and have no test here

- **WHEN** a handler with the right chooses Gegevens exporteren (inzage)
- **THEN** one file is offered with the data, the cases, the tickets, the contact moments and the notes, also as CSV

#### Scenario: DqContact erasure preview
@e2e exclude covered in part by tests/vitest/contactAvgRequests.spec.js::'contact-avg-erasure files a verwijdering case for this contact' (the Meer action files an erasure-request case for the contact and is hidden from anyone who may not file a case) (vitest); the preview text, the anonymised name and the logged reference belong to the case's own tab and have no test here

- **WHEN** a handler with the right chooses Gegevens wissen (verwijderverzoek)
- **THEN** the preview lists what is erased and that the cases and tickets stay with the name "Geanonimiseerd"
- **AND** it says erasure cannot be undone and is logged with a reference such as AVG-2026-0142

### Requirement: An ended relationship names its destruction date

A contact whose relationship has ended SHALL show the end date, who ended it, and the destruction date two years later. An active contact SHALL show no destruction date. It mirrors pipelinq `client-retention` REQ-PCR-001 (decision 305).

#### Scenario: DqContact after the relationship ended
@e2e exclude covered by tests/vitest/contactRelationEnded.spec.js ("computes the destruction date two years after the end, on save" and "shows the card only while the relationship has ended") (vitest)

- **GIVEN** the relationship was ended on 12 September 2026 by Pieter Jansen
- **THEN** the contact reads "Relatie beëindigd" with that date and name, and "Vernietiging 12 september 2028, twee jaar na het einde"

### Requirement: A failed BRP lookup says so and is logged

A contact's identity block SHALL show a BRP lookup that fails as one of two messages, keep the data editable without verification, and log the attempt with its correlation id and outcome. It mirrors pipelinq `bsn-validatie-en-brp-lookup` REQ-BSN-003 and REQ-BSN-005 (decision 305).

#### Scenario: DqContact when the BRP is unreachable

- **GIVEN** the BRP does not answer
- **THEN** the identity block reads "BRP momenteel niet bereikbaar, probeer over enkele minuten opnieuw."
- **AND** the attempt is in the audit log with its correlation id and the outcome fout (503)

#### Scenario: DqContact when the BSN is not found

- **GIVEN** the BRP knows no person with the BSN
- **THEN** the identity block reads "BSN niet aangetroffen in BRP, controleer invoer."

### Requirement: Mail from an unknown address offers a contact person

An organisation page SHALL offer to create a contact person when mail arrives from an address that belongs to the organisation but is no contact person yet. It mirrors pipelinq `email-calendar-sync` Email-to-contact matching rule (decision 305).

#### Scenario: DqOrganisation offers a contact person for an unknown address

- **GIVEN** mail today at 09:14 from info@buurtoost.nl, an address of Buurtvereniging Oost without a contact person
- **THEN** the organisation page asks "Contactpersoon aanmaken voor info@buurtoost.nl?" with Contactpersoon aanmaken and Negeren

### Requirement: The contacts list filters on relationship

The contacts list SHALL offer a filter on the contact's relationships. Only active relationships SHALL count, and "Zonder relaties" SHALL show the contacts that hang on no one. It mirrors pipelinq `contact-relationship-mapping` Relationship search and filtering (decision 305).

#### Scenario: DqContacts

- **WHEN** a handler opens Filteren op relatie
- **THEN** the choices include "Werknemer van Buurtvereniging Oost", "Heeft relatie werkgever" and "Zonder relaties (23)"
- **AND** a contact whose work relationship has ended is left out

### Requirement: A colleague can be a party on a case

dossiq SHALL declare a `colleague` party schema tied to a Nextcloud user. The case schema SHALL accept the `colleague`
kind, and every kind it accepts SHALL name its identity shapes, so that a colleague, a person and an organisation are
checked against pipelinq's role kinds in one vocabulary.

#### Scenario: Lars de Koning on a case
@e2e exclude covered in part by tests/vitest/colleaguePartySurface.spec.js (vitest: the case parties card adds colleagues from the dossiq colleague schema beside residents and organisations). Not asserted: that a colleague linked in the role Adviseur is accepted without "Soort niet geaccepteerd"

- **GIVEN** the colleague Lars de Koning (user `lars`) linked to a case in the role Adviseur
- **THEN** the case's parties show him without "Soort niet geaccepteerd"

### Requirement: The organisations list draws its cells as the board

The organisations list SHALL show a long trade name in full over lines, and SHALL read an organisation without open
cases as "Geen", as it reads one without open tickets.

#### Scenario: DqOrganisations long name and no cases

- **GIVEN** "Aannemersbedrijf Van Wijk B.V." and "Dagblad Drechtsteden B.V." without open cases
- **THEN** the first name wraps over two lines, and the second organisation's Lopende zaken reads "Geen"

### Requirement: A party's latest contact moments read moment, channel, direction and case

The latest contact moments card of a contact page and of an organisation page SHALL show for each moment a meta
line with the moment, the channel, the direction and the case number, and SHALL show the count at the right of the
card title.

#### Scenario: DqContact latest contact moments
@e2e exclude covered in part by tests/vitest/partyContactMomentsLines.spec.js (vitest: the meta line is built from moment, channel, direction and case, the Dutch words are e-mail, inkomend and zaak, and the count sits at the right of the title). Not asserted: the rendered line for case 2026-0082

- **GIVEN** Sanne de Vries wrote in through e-mail about case 2026-0082
- **THEN** the row's meta line reads "4 okt, 10:52 · e-mail · inkomend · zaak 2026-0082"
- **AND** the card title row reads "Laatste contactmomenten" with "3 in totaal" at the right

#### Scenario: A moment without a case
@e2e exclude covered in part by tests/vitest/partyContactMomentsLines.spec.js ('builds the meta line from moment, channel, direction and case') (vitest); the case part being left out when the moment names no case is the library's and has no test here

- **GIVEN** a contact moment that names no case
- **THEN** its meta line ends at the direction, without "zaak"

### Requirement: An organisation's contact persons have their own tab

The organisation page SHALL show the board's six tabs in its strip: Overview, Cases, Contact moments, Contact persons,
Files and Record history. The main contact card's link SHALL open the Contact persons tab.

#### Scenario: DqOrganisation six tabs
@e2e exclude covered in part by tests/vitest/contactPersonsTabInActions.spec.js (vitest: the strip holds the six board tabs, cases, contact moments, contact persons, files and history, with the overview first, and the main contact card's link opens the contact persons tab). Not asserted: the Dutch tab labels, the "Alle 2 contactpersonen" count and the rendered strip

- **GIVEN** Buurtvereniging Oost with two contact persons
- **THEN** the strip reads Overzicht, Zaken, Contactmomenten, Contactpersonen, Bestanden, Historie
- **AND** "Alle 2 contactpersonen" opens the Contact persons tab

### Requirement: The organisation's side lists are short stacked lists

The OrganisationDetail side cards "Open cases" and "Open tickets" SHALL draw their rows as a stacked list
(`density: "stacked"`), with no rule above the row.

#### Scenario: DqOrganisation Lopende zaken

- **GIVEN** an organisation with one open case
- **THEN** the case starts 10px under the "Lopende zaken" title, with no hairline above it

### Requirement: The contacts list sizes its columns as the board

The contacts list SHALL give its name column room for the resident's address under the name, size BSN and place of
residence to their values, leave the rest of the width to the description, and let the description sort.

#### Scenario: DqContacts address under the name
@e2e exclude covered in part by tests/vitest/contactsColumnWidths.spec.js ('wraps the name cell, so the address under the name reads in full') (vitest); the address text itself is the library's cell and is not asserted here

- **GIVEN** Henk Bakker, Kerkplein 3, Zuiddrecht
- **THEN** his row reads "Kerkplein 3, Zuiddrecht" in full under his name

### Requirement: A longer address under a resident's name wraps rather than being cut

The contacts list's name column SHALL wrap (`cellClass: "cn-cell--wrap"`), so an address longer than the column reads in full over two lines instead of ending in an ellipsis. The avatar widget wraps its secondary line in such a cell from nextcloud-vue `avatar-cell-wraps` on.

#### Scenario: Ans Bos on Oosthavenweg
@e2e exclude covered in part by tests/vitest/contactsColumnWidths.spec.js (the name column is 250px and its cell wraps, so the address reads in full) (vitest)


- **GIVEN** Ans Bos, Oosthavenweg 12, Zuiddrecht, in a 250px name column
- **THEN** her row reads "Oosthavenweg 12, Zuiddrecht" in full

### Requirement: The organisations list shows counts as pills and none as text

The organisations list SHALL show a count of open cases or open tickets as a purple pill and an empty count as the
muted text "Geen", in columns wide enough for their headers.

#### Scenario: DqOrganisations count pill and zero text
@e2e exclude covered in part by tests/vitest/organisationsCountPills.spec.js ('is a purple pill with "None" as text': both count columns are purple badges and an empty count is text) (vitest); the Dutch "Geen" comes from the catalogue and has no test here

- **GIVEN** Buurtvereniging Oost with 1 open case and Sportclub Zuiddrecht with none
- **THEN** Buurtvereniging Oost's Lopende zaken reads a purple "1" pill and Sportclub's the muted "Geen"

### Requirement: The organisations list draws its icon on a teal tile

The organisations list SHALL draw each row's building icon on a teal tile.

#### Scenario: DqOrganisations teal tile
@e2e exclude covered in part by tests/vitest/organisationsIconTile.spec.js ('is a building on a teal tile': the row icon is the building and its tone is teal) (vitest); the 12px gap to the name is not measured

- **THEN** "Buurtvereniging Oost" has its building icon on a teal tile, the name 12px after it

### Requirement: The organisations list abbreviates the legal form as the board does

The organisations list SHALL show "BV", "NV", "VOF" and "CV" for those legal forms and other legal forms as stored.

#### Scenario: DqOrganisations legal form abbreviation
@e2e exclude covered by tests/vitest/organisationsLegalFormShort.spec.js ('maps the KvK words to the board abbreviations': Besloten Vennootschap reads BV, other forms stay as they are) (vitest)

- **GIVEN** Aannemersbedrijf Van Wijk B.V. with legal form "Besloten Vennootschap"
- **THEN** its Rechtsvorm reads "BV"

### Requirement: People in lists are initials chips as the boards draw them

The task list SHALL draw the handler as a 28px initials chip, and the contacts list SHALL draw each person as a 36px
grey initials chip.

#### Scenario: DqContacts initials chip

- **THEN** "Sanne de Vries" has an "SV" chip, 36px and grey

### Requirement: A party's side cards spell the month out

The Historie, Identiteit and Bereikbaar via cards of a contact or organisation page SHALL write dates as day and full
month, with the year only outside the current year.

#### Scenario: DqContact Historie last changed
@e2e exclude covered in part by tests/vitest/partyDatesLongdate.spec.js ('Historie spells the month out': the updated date is formatted longdate on both party pages) (vitest); the Dutch month name comes from the date formatter and is not asserted

- **GIVEN** Sanne's record was last changed on 3 October of this year
- **THEN** Historie reads "Laatst gewijzigd op 3 oktober"

### Requirement: The side history card opens the full history

The side "Historie" card on a contact page and on an organisation page SHALL end with "Historie bekijken", which
opens the page's sidebar on its History tab.

#### Scenario: DqContact Historie bekijken
@e2e exclude covered by tests/vitest/partyHistoryLink.spec.js (vitest: the side Historie card links to the audit tab of its own sidebar, labelled "Historie bekijken")
@e2e exclude covered in part by tests/vitest/partyHistoryLink.spec.js ('links to the history tab of its own sidebar' and 'reads "Historie bekijken"') (vitest); the click opening the sidebar is the library's and has no test here

- **GIVEN** the contact page of Sanne de Vries
- **WHEN** the reader presses "Historie bekijken" in the side Historie card
- **THEN** the sidebar opens on the History tab

### Requirement: The organisation header line counts its open cases

The organisation page SHALL name the number of open cases the organisation requested in its header line, "1 lopende
zaak" or "2 lopende zaken", and SHALL show no such line when there are none.

#### Scenario: DqOrganisation header open case count
@e2e exclude covered by tests/vitest/organisationHeaderOpenCases.spec.js ('counts the open cases the organisation requested' and 'names them in the singular or plural, and nothing for none') (vitest)

- **GIVEN** Buurtvereniging Oost with one open case
- **THEN** the header line reads "Organisaties / Buurtvereniging Oost · 1 lopende zaak"

### Requirement: The contacts list marks a protected resident beside the BSN

The contacts list SHALL show a "Geheimhouding" pill beside the BSN of a resident whose data is protected, and none for
other residents. The BSN cell SHALL wrap, so where the board's 211px column is narrower than the masked BSN and the
pill together (228px in Dutch), the pill reads in full under the BSN instead of being cut off.

#### Scenario: DqContacts protected resident
@e2e exclude covered by tests/vitest/contactsSecrecyPill.spec.js ('puts "Geheimhouding" beside the BSN of a protected resident': the BSN column carries the warning pill for a protected resident, in Dutch) and tests/vitest/contactsBsnMasked.spec.js (the BSN is masked) (vitest)

- **GIVEN** Bram Smit with data protection
- **THEN** his row reads "*****4054 Geheimhouding" in the BSN column

### Requirement: The date of birth is written out and the social history is stacked

The contact page's Contact card SHALL write the date of birth with the month in full. The case page's social side
history SHALL draw stacked rows: the action, then the moment and who under it.

#### Scenario: DqContact date of birth written out
@e2e exclude covered in part by tests/vitest/partyDatesLongdate.spec.js (the identity and reachable-via dates are formatted longdate) (vitest); the Contact card's date of birth field is not asserted there

- **GIVEN** Sanne de Vries, born 14 March 1988
- **THEN** the Contact card reads "14 maart 1988"

### Requirement: The BSN and Tonen share one line

The contact page's Identity card SHALL draw the BSN row as one line across the card: the label, the masked number and
"Tonen".

#### Scenario: DqContact BSN and Tonen on one line
@e2e exclude covered in part by tests/vitest/bsnRevealLogged.spec.js::draws the BSN, its mask and Tonen on one line across the card (vitest: the BSN field of the Identity card is declared inline). Not asserted: the rendered line

- **GIVEN** Sanne de Vries
- **THEN** "BSN", "*****4001" and "Tonen" are on one line

### Requirement: The party overview shows tickets before the contact moments

The Overview tab of a contact page and of an organisation page SHALL show, in this order, the contact or
organisation card, the cases, the tickets, and the latest contact moments.

#### Scenario: DqContact Overview sections
@e2e exclude covered by tests/vitest/partyOverviewCardOrder.spec.js::overview (vitest: the Overview lists the contact card, cases, tickets, latest contact moments in that order, with documents and notes on the contact page)

- **GIVEN** Sanne de Vries's contact page
- **THEN** the Overview reads Contact, Zaken, Tickets, Laatste contactmomenten

### Requirement: The organisation page shows its open ticket beside its open case

With pipelinq installed, the organisation page's side column SHALL show "Open tickets" right after "Lopende zaken",
with the organisation's first open ticket: its title, type, status pill and term. Without pipelinq it SHALL NOT show
the card.

#### Scenario: DqOrganisation Open tickets in the side column
@e2e exclude covered in part by tests/vitest/organisationOpenTickets.spec.js ('lists the open tickets from dossiq, only when pipelinq is installed' and 'is part of the Overview tab') (vitest); the ticket rows read from pipelinq at run time and are not drawn here

- **GIVEN** Buurtvereniging Oost with the open ticket "Aanvraag collectevergunning buurtfeest"
- **THEN** the side column shows "Open tickets" with that ticket under "Lopende zaken"

### Requirement: The tickets card links to the party's tickets in pipelinq

The Tickets card on a contact page and on an organisation page SHALL carry a header link "Alle <n> tickets bekijken"
that opens pipelinq's ticket list on that party's tickets.

#### Scenario: DqContact all tickets link
@e2e exclude covered in part by tests/vitest/partyTicketsLink.spec.js (vitest: the Tickets card links to pipelinq tickets for the party by its master entity, labelled "Alle 2 tickets bekijken" for two). Not asserted: pipelinq opening its list
@e2e exclude covered in part by tests/vitest/partyTicketsLink.spec.js (the link goes to the party's tickets in pipelinq by its master entity, and names the count in the singular or the plural) (vitest); that pipelinq then opens its own list is pipelinq's and has no test here

- **GIVEN** Sanne de Vries with two open tickets
- **WHEN** the reader follows "Alle 2 tickets bekijken"
- **THEN** pipelinq opens its ticket list on her tickets

### Requirement: An organisation names its contact persons and its main contact

An organisation SHALL be able to hold person parties in a contact role (Voorzitter, Secretaris, Penningmeester,
Contactpersoon), exactly one of them as its main contact. The organisation page SHALL show the main contact with
their role and correspondence address, and a link to all contact persons with their count.

#### Scenario: DqOrganisation main contact

- **GIVEN** Buurtvereniging Oost with Marja Verbeek as Voorzitter (main contact) and one more contact person
- **THEN** the side card "Hoofdcontact" reads "MV Marja Verbeek, Voorzitter", her own e-mail address
  (marja.verbeek@zuiddrecht.example, not the organisation's mailbox), and "Alle 2 contactpersonen"
- **AND** that link opens the tab "Contactpersonen", which lists both by role

### Requirement: The roles a contact person can hold are configuration

The roles SHALL be declared on the organisation schema (`linkRoles`, and the roles its `person` party kind accepts),
Voorzitter, Secretaris, Penningmeester and Contactpersoon out of the box. A role SHALL be added by configuration
only, and a role the app has no word for SHALL show the label the schema declares.

#### Scenario: the shipped roles
@e2e exclude covered by tests/Unit/Settings/OrganisationContactPersonsTest.php::testTheOrganisationTakesContactPersonsInConfiguredRoles (phpunit: kvkCompany accepts person parties in the roles chair, secretary, treasurer and contact; the schema labels are English, the Dutch Voorzitter, Secretaris, Penningmeester and Contactpersoon come from the translation catalogue)

- **GIVEN** a fresh install
- **THEN** `kvkCompany` accepts person parties in the roles `chair`, `secretary`, `treasurer` and `contact`, labelled
  Voorzitter, Secretaris, Penningmeester and Contactpersoon

### Requirement: Only who may update the organisation may change its contact persons

Linking, unlinking and replacing the main contact SHALL need the organisation's update right, enforced by OpenRegister
on the server. A user who may only read the organisation SHALL be refused, and nothing SHALL change.

#### Scenario: a reader cannot link or unlink
@e2e exclude covered by tests/Unit/Settings/OrganisationContactPersonsTest.php::testOnlyWhoMayUpdateTheOrganisationChangesItsContactPersons (phpunit: the register authorization lets only the staff and the background account update, so OpenRegister refuses a read-only user; the 403 itself is answered by OpenRegister and tested there)

- **GIVEN** a user who may read Buurtvereniging Oost but not update it
- **WHEN** that user links a person as Penningmeester, or takes Marja off
- **THEN** OpenRegister answers 403 and the contact persons are unchanged

### Requirement: A contact person may have no BSN

A person party SHALL be valid with only a name and an address. A BSN, when given, SHALL still be checked.

#### Scenario: Kees de Wit, secretary without a BSN
@e2e exclude covered by tests/Unit/Settings/OrganisationContactPersonsTest.php::testBuurtverenigingOostHasMarjaAsMainContactAndASecretary and tests/Unit/Settings/OrganisationContactPersonsTest.php::testAContactPersonNeedsNoBsnAndCarriesOwnAddresses (phpunit: the person schema needs no BSN and the seeded organisation lists Kees de Wit as secretary)

- **GIVEN** a person with a name and an address and no BSN
- **WHEN** the person is saved and linked to Buurtvereniging Oost as Secretaris
- **THEN** the save succeeds and the contact persons tab lists Kees de Wit under Secretaris

### Requirement: A handler adds and removes contact persons on the organisation

The Contactpersonen tab SHALL let a user who may update the organisation add a contact person (somebody already
known, or somebody new with a name, contact details and an address and no BSN) in one of the configured roles,
optionally as the main contact, and remove a contact person from a role after a confirm.

#### Scenario: Add a treasurer who is new

- **GIVEN** Pieter on Buurtvereniging Oost's Contactpersonen tab
- **WHEN** he chooses "Contactpersoon toevoegen", describes Ans Bos with her e-mail address, chooses Penningmeester
  and confirms
- **THEN** a person without a BSN is saved and listed under Penningmeester, and the tab counts 3
- @e2e exclude {needs the nc-vue release with the manage widget; measured live after it}

### Requirement: The BSN is shown through a logged server reveal

A contact page SHALL receive a person's BSN masked, SHALL fetch the number from OpenRegister only when the reader
presses Tonen, and SHALL say that showing the BSN is logged. A masked number SHALL never be stored as a case's
initiator number.

#### Scenario: DqContact masked BSN with Tonen
@e2e exclude covered in part by tests/vitest/bsnRevealLogged.spec.js (vitest: the BSN is declared audited and explicit-reveal, Tonen reads it from OpenRegister with _reveal and the card says "Het tonen van het BSN wordt gelogd."). Not asserted: that OpenRegister records one reveal for a real press
@e2e exclude covered in part by tests/vitest/contactsBsnMasked.spec.js (the BSN is drawn masked, *****7609 for the seeded number) (vitest) and tests/vitest/bsnRevealLogged.spec.js ('Tonen asks OpenRegister for the value and the card says it is logged'); that OpenRegister writes the one reveal record is its own and has no test here

- **GIVEN** Pieter (dossiq-sensitive) opens Sanne de Vries
- **THEN** Identiteit reads "BSN *****7609 [Tonen]" and "Het tonen van het BSN wordt gelogd."
- **WHEN** he presses Tonen
- **THEN** the number shows and OpenRegister records one reveal

### Requirement: A contact's side cards read the newest contact moment

The Identity side card of a contact page SHALL say how the person was last identified at a contact moment and on
which date, and the Reachable via card SHALL say when and through which channel the last contact was. The entries
about the person SHALL show whether or not the person has contact moments.

#### Scenario: DqContact identity from the newest moment
@e2e exclude covered in part by tests/vitest/contactSideCardsFromMoments.spec.js ("Identity reads the newest identified contact moment and keeps the person's rows") (vitest) and tests/vitest/partyDatesLongdate.spec.js (the lead's date is spelled out); the DigiD wording comes from the moment's data and is not asserted

- **GIVEN** Sanne de Vries reacted through Mijn Zuiddrecht, logged in with DigiD, on 4 October
- **THEN** Identiteit opens with "Ingelogd met DigiD" and "bij het contactmoment van 4 oktober"
- **AND** it shows BSN, Geheimhouding and "Bron: Basisregistratie personen" as rows
- **AND** Bereikbaar via reads "Laatst contact op 4 oktober, via webformulier"

#### Scenario: A person without contact moments

- **GIVEN** a person with no contact moments
- **THEN** Identiteit shows BSN, Geheimhouding and Bron without the identification lead
- **AND** Bereikbaar via shows only "Telefoon en e-mail staan niet in de basisregistratie."

### Requirement: A contact says how the person can be reached

A contact page SHALL show, for a reader who may read the person, the person's portal mailbox when portaliq says the
person has an active portal account, the newest contact moment, and that phone and e-mail are not in the base
registration.

#### Scenario: DqContact Bereikbaar via
@e2e exclude covered by tests/Unit/Service/People/PersonReachabilityTest.php::testThePortalMailboxAndTheLastContact (phpunit)

- **GIVEN** Sanne de Vries has an active DigiD portal account and wrote through the portal on 4 October
- **THEN** Bereikbaar via reads "Mijn Zuiddrecht, berichtenbox" and "Laatst contact op 4 oktober, via webformulier"

### Requirement: The contact page lists the contact's documents and communication (REQ-CRS-04)

The contact detail page SHALL list, beside the contact's cases, the documents linked to the contact and the contact moments and messages exchanged with them, newest first. Each row SHALL open the document or the moment it names.

Rows: `5.4` (dossiq matrix).

#### Scenario: A contact with a letter and a phone call
@e2e exclude covered in part by tests/vitest/contactDocuments.spec.js (both party pages declare a documents widget scoped to this contact, with the direction on every row) (vitest); the rows drawn from real documents and moments are not asserted
- **GIVEN** a contact with one linked document and one logged phone call
- **WHEN** you open the contact page
- **THEN** the documents list shows the letter and the communication list shows the phone call

### Requirement: A party says which source owns it, and a source-owned party offers no plain delete

Dossiq SHALL answer `GET /api/parties/{id}/ownership?schema=<brpPerson|kvkCompany>` for a party the
caller may read with integriq's ownership answer (`mode`, `source`, `synchronization`, `lastSeen`,
`absentAtSource`) plus `sourceOwned` (true when `mode` is `source` or
`source with local additions`). Without integriq it SHALL answer `mode: local`,
`sourceOwned: false`. A party the caller may not read SHALL answer 404. The contact page SHALL show a
Source card for a source-owned person and SHALL NOT offer "Delete contact" for it; the organisation
page SHALL show the same card for a source-owned company.

#### Scenario: A person the BRP synchronisation maintains
@e2e exclude covered in part by tests/vitest/partyOwnershipSource.spec.js (vitest: the Source card sits in the side column and shows only when dossiq's ownership answer says sourceOwned, and delete is offered only for a party no source owns). Not asserted: integriq owning a real person

- **GIVEN** integriq is installed and its BRP synchronisation owns the person (`mode: source`)
- **WHEN** a handler opens the contact
- **THEN** the side column shows the Source card with the source and synchronisation
- **AND** "Delete contact" is not offered

#### Scenario: An instance without integriq
@e2e exclude covered by tests/Unit/Service/Registry/PartyOwnershipTest.php::testWithoutIntegriqThePartyIsLocal (phpunit)

- **GIVEN** integriq is not installed
- **WHEN** a handler opens a contact
- **THEN** the read answers `mode: local`, `sourceOwned: false`
- **AND** "Delete contact" is offered as before

#### Scenario: A party the caller may not read
@e2e exclude covered by tests/Unit/Controller/PartyOwnershipControllerTest.php::testAnUnreadablePartyIs404 (phpunit)

- **WHEN** the caller asks the ownership of a person they may not read
- **THEN** the read answers 404 and says nothing about who maintains it
