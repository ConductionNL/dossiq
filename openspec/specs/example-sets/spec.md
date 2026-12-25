# example-sets Specification

**OpenSpec changes**: [kvk-set-organisation-profile](../../changes/archive/2026-11-30-kvk-set-organisation-profile/), [kvk-set-unassigned-queue](../../changes/archive/2026-11-30-kvk-set-unassigned-queue/) _(archived 2026-11-30)_, [kvk-agenda-and-company-cases](../../changes/archive/2026-12-01-kvk-agenda-and-company-cases/), [kvk-parties-master-entity](../../changes/archive/2026-12-01-kvk-parties-master-entity/), [kvk-team-caseload](../../changes/archive/2026-12-01-kvk-team-caseload/) _(archived 2026-12-01)_, [kvk-lead-time-closed-cases](../../changes/archive/2026-12-02-kvk-lead-time-closed-cases/) _(archived 2026-12-02)_, [kvk-agenda-locations-as-boards](../../changes/archive/2026-12-03-kvk-agenda-locations-as-boards/) _(archived 2026-12-03)_

## Purpose

What dossiq's example sets write, so an installed set shows the screens the boards draw.

## Requirements

### Requirement: The KvK set's companies carry the register facts of the cast

Every `kvkCompany` row of the KvK example set MUST copy each `registered-organisation` profile field the cast fills for
its organisation, and MUST NOT name a field the cast leaves empty.

#### Scenario: Groenwerk Van Dijk B.V. shows its officers

- GIVEN the cast organisation `groenwerkbv` with two officers
- WHEN the KvK set is installed
- THEN the `kvkCompany` row for 90733105 has both officers, "Bestuurder", "Alleen/zelfstandig bevoegd"
- AND their `since` is the install day minus 21 days

### Requirement: The KvK set leaves newly received cases in the team queue

The KvK example set MUST hold at least three open cases in status "Ontvangen" with an `assignedGroup` and no
`assignee`, so the queue of cases without a handler shows work coming in. Every other open case keeps its handler.

#### Scenario: Sanne opens the queue
@e2e exclude covered by tests/Unit/Settings/KvkExampleSetQueueTest.php::testNewCasesWaitInTheQueue (phpunit)

- GIVEN the KvK set is installed
- WHEN Sanne (registration group) opens the cases without a handler
- THEN she sees HR-2026-0400, HR-2026-0407, HR-2026-0411 and HR-2026-0413 in group registratie
- AND each is in status "Ontvangen"
- AND HR-2026-0414, HR-2026-0401 and HR-2026-0380 are no longer there: they are Sanne's own (see the requirement below)

### Requirement: The kvk set's at-risk deadlines are the board's

The `kvk` example set SHALL date its cases so that the open cases with a deadline within seven days are exactly
HR-2026-0349, 0409, 0412, 0380, 0399 and 0410, ordered by deadline, with 0349 22 days late.

#### Scenario: Ruud reads Termijnen in gevaar
@e2e exclude a seed-data property read; covered by tests/vitest/kvkDeadlinesAtRisk.spec.js ('lists the six cases of board kvk/LpTeamLead, by deadline', 'has HR-2026-0349 22 days late') (vitest)
- GIVEN the kvk set is installed today
- WHEN Ruud Hofstede opens his team page
- THEN "Termijnen in gevaar" lists HR-2026-0349, 0409, 0412, 0380, 0399 and 0410
- AND HR-2026-0349 reads 22 dagen te laat

#### Scenario: Sanne's deadlines this week
@e2e exclude a seed-data property read; covered by tests/vitest/kvkDeadlinesAtRisk.spec.js ('gives Sanne two deadlines this week', 'has HR-2026-0412 due today through its anchored term (datumIngang plus seven days)') (vitest)
- GIVEN the kvk set is installed today
- WHEN Sanne Verhoeven opens her view "Termijn deze week"
- THEN it holds HR-2026-0412 (today) and HR-2026-0380 (in 3 days)

### Requirement: The KvK set puts today's appointments in the staff's calendars

Dossiq's part of the `kvk` example set MUST declare Sanne Verhoeven's appointments of today at 09:30, 11:00, 14:00 and
15:30, each linked to the case it is about, so the start page's agenda is not empty.

#### Scenario: Sanne opens her start page agenda
@e2e exclude covered by tests/Unit/Settings/KvkAgendaAndCompanyCasesTest.php::testSannesDayHasTheFourAppointmentsOfTheBoard (phpunit)

- GIVEN the `kvk` example set is installed with `--daily`
- WHEN Sanne Verhoeven opens her start page on any day
- THEN the agenda lists the weekstart at 09:30, Fenna Roelofs at 11:00, Sem de Bruijn at 14:00 and the UBO meeting at 15:30

### Requirement: The cases about a company have that company as requester

A case in the `kvk` set about Groenwerk Van Dijk B.V. MUST have the bv as `requester`, and its `initiatorDisplayName`
MUST be the bv's name, as Dossiq's requester projection writes it.

#### Scenario: the bv's company page
@e2e exclude covered by tests/Unit/Settings/KvkAgendaAndCompanyCasesTest.php::testTheBvIsTheRequesterOfItsThreeCases (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN a colleague who may read the cases opens Groenwerk Van Dijk B.V. in Dossiq
- THEN its cases list holds HR-2026-0378, HR-2026-0379 and HR-2026-0399

### Requirement: The KvK set's parties share their master entity with Pipelinq's clients

Every `kvkCompany` of the `kvk` example set, and every `brpPerson` who is also a Pipelinq client, SHALL carry the
`masterEntityRef` Pipelinq's `kvk` set gives the same party.

#### Scenario: Pipelinq lists a company's cases
- **GIVEN** both apps' `kvk` example sets are installed
- **WHEN** Pipelinq asks `byMasterEntity` for Groenwerk Van Dijk B.V.'s ref
- **THEN** Dossiq SHALL return the cases Groenwerk Van Dijk B.V. requested

### Requirement: The KvK set carries the team caseload of the team lead's board

Dossiq's part of the `kvk` example set MUST hold 42 open cases (cases without an end date), assigned as board
kvk/LpTeamLead draws them: Yusuf Demir 9, Sanne Verhoeven 7, Iris Brouwer 6, Petra Kwakman 5, Marco Hendriks 4,
Lotte de Graaf 3, Noor El Idrissi 2, Thomas Akkerman 2, and 4 without an assignee.

#### Scenario: Ruud opens his start page team caseload
@e2e exclude covered by tests/Unit/Settings/KvkTeamCaseloadTest.php::testTheOpenCasesAreSpreadAsOnTheBoard (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens the team lead's start page
- THEN the team has 42 open cases and the workload per colleague reads 9, 7, 6, 5, 4, 3, 2 and 2

#### Scenario: the change of officers is Sanne's and due this week
@e2e exclude covered by tests/Unit/Settings/KvkTeamCaseloadTest.php::testTheChangeOfOfficersIsSannesAndDueThisWeek + tests/Unit/Settings/KvkTeamLeadReadsAppealsTest.php::testGroenwerkDeregistrationIsSannesThirdCase (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN the team lead reads the at-risk deadlines
- THEN HR-2026-0380 is assigned to Sanne Verhoeven and its term falls three days after the install day

### Requirement: The KvK agendas read as the start page boards

Sanne Verhoeven's appointments of today MUST read as board kvk/LpStart draws them (Weekstart team registratie,
Afspraak Fenna Roelofs at balie 2, Terugbellen Sem de Bruijn, Werkinstructie UBO-opgave 2.3), and Ruud Hofstede's
agenda MUST hold the five meetings of board kvk/LpTeamLead at 09:30, 10:30, 13:00, 15:30 and 16:30, each on a case.

#### Scenario: Ruud opens his start page agenda
@e2e exclude covered by tests/Unit/Settings/KvkTeamCaseloadTest.php::testRuudsDayHasTheFiveMeetingsOfTheBoard + tests/Unit/Settings/KvkAgendaAndCompanyCasesTest.php::testRuudsAppointmentsCarryTheTeamLeadBoardsLines (phpunit)

- GIVEN the `kvk` example set is installed with `--daily`
- WHEN Ruud Hofstede opens his start page on any day
- THEN the agenda lists the weekstart, the bila with Lotte de Graaf, the KCC meeting, the UBO work instruction and the
  Saturday counter rota

### Requirement: The kvk set's appointments carry the boards' place names

The `kvk` example set SHALL give each appointment the place the KvK boards print under it, in lower case:
"kamer 3.08", "balie 2", "telefonisch" or "online". Where the boards of the appointment's owner add a line after
the place, or print another line instead, the location SHALL carry that line.

#### Scenario: Sanne's agenda
@e2e exclude covered by tests/Unit/Settings/KvkAgendaAndCompanyCasesTest.php::testSannesAppointmentsCarryTheBoardsPlaces (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Sanne's appointments for today are read
- THEN their locations are "kamer 3.08 · Ruud Hofstede", "balie 2", "telefonisch" and "online", in that order

#### Scenario: Ruud's agenda
@e2e exclude covered by tests/Unit/Settings/KvkAgendaAndCompanyCasesTest.php::testRuudsAppointmentsCarryTheTeamLeadBoardsLines (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Ruud's appointments for today are read
- THEN their locations are "kamer 3.08 · verdeling december", "deponeringen en de signalen aan het OM",
  "met Esmée Vos en Bas Wolters · terugbelverzoeken", "online · Iris Brouwer" and "met facilitair", in that order
- AND the last one is titled "Rooster balie zaterdag 5 december"

#### Scenario: Sanne's work instruction session
@e2e exclude covered by tests/Unit/Settings/KvkAgendaAndCompanyCasesTest.php::testSannesWorkInstructionSessionCarriesTheStartBoardsMetaLine (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Sanne's appointment "Werkinstructie UBO-opgave 2.3" is read
- THEN its description is "geldt vanaf 1 december · online sessie van Iris Brouwer", the meta line kvk/LpStart
  prints under it in "Vandaag eerst"

### Requirement: The KvK set gives Sanne her saved views in the menu

Dossiq's part of the `kvk` example set MUST declare two private saved views owned by Sanne Verhoeven, named
Inschrijvingen vandaag and Termijn deze week, and MUST put both, in that order, in her menu under My views.

#### Scenario: Sanne opens Dossiq
@e2e exclude covered by tests/Unit/Settings/KvkSavedViewsTest.php::testHerMenuListsBothViews (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven opens Dossiq
- THEN the navigation lists Inschrijvingen vandaag and Termijn deze week under her own views

#### Scenario: Termijn deze week lists her own cases due within a week
@e2e exclude covered by tests/Unit/Settings/KvkSavedViewsTest.php::testTermijnDezeWeekHoldsHerOpenCasesDueThisWeek (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven opens Termijn deze week
- THEN the list holds her open cases whose deadline falls from today up to seven days ahead

### Requirement: The kvk team closed cases in the past month across the board's case types

The kvk example set MUST hold closed cases of team registratie Utrecht that ended within 30 days before install,
for at least these case types: Inschrijving eenmanszaak, Wijziging ondernemingsgegevens, Uitschrijving, Functionaris,
Inschrijving bv of nv, UBO-opgave and Inschrijving buitenlandse rechtspersoon. Those cases MUST NOT change the 42
open cases or how they are spread over the team.

#### Scenario: the team lead reads the lead time per case type

- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens Mijn team
- THEN "Doorlooptijd per zaaktype" shows a bar for each of those case types, at about 1 to 7 working days
- AND no bar for Deponering jaarrekening

### Requirement: The kvk set's closed cases give the board's processing times on any install day

The `kvk` example set SHALL contain closed cases whose working days, counted from start to end, average per case type
to board kvk/LpTeamLead's values, and whose calendar days, averaged over the past 12 months, give 3,4. The values SHALL
NOT depend on the weekday of the install day.

#### Scenario: the processing-time chart of the team page
- GIVEN the `kvk` example set is installed on any day
- WHEN the team lead's page asks Dossiq's processing-time metrics with `breakdownClosedWithin` 1m
- THEN the breakdown holds seven case types with average working days 1,2 (Inschrijving eenmanszaak), 2,0 (Wijziging
  gegevens), 2,3 (Uitschrijving), 3,1 (Functionaris), 3,8 (Inschrijving bv/nv), 4,1 (UBO-opgave) and 6,5
  (Buitenlandse rechtspersoon)

#### Scenario: the processing-time figure
- GIVEN the `kvk` example set is installed
- WHEN the summary's `avgDays` is read
- THEN it is 3,4

### Requirement: The kvk cases at risk name their company and KVK number
Every case of the kvk example set that falls in "Termijnen in gevaar" (open, deadline within seven days) MUST have a
kvkCompany row as requester, `initiatorType` company, `initiatorDisplayName` the company's trade name and
`initiatorSourceId` its KVK number.

#### Scenario: the teamleider reads the cases at risk
@e2e exclude a seed-data property read; covered by tests/vitest/kvkDeadlinesAtRisk.spec.js ('lists the six cases of board kvk/LpTeamLead, by deadline', 'names a company and its KVK number on every case at risk (board column Onderneming, KVK-nummer)') (vitest)
- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens Mijn team
- THEN "Termijnen in gevaar" shows for HR-2026-0412 Bakkerij De Gouden Korst, 90412736
- AND for HR-2026-0380 Stichting Buurtkracht Oost, 90266480

### Requirement: Sanne's work queue reads as the start page board

In the `kvk` example set, HR-2026-0412, HR-2026-0380, HR-2026-0401 and HR-2026-0414 MUST be assigned to Sanne Verhoeven,
who MUST keep seven open cases, and the team queue MUST hold four unassigned cases in status Ontvangen.

#### Scenario: Sanne opens her start page work queue
@e2e exclude covered by tests/Unit/Settings/KvkTeamCaseloadTest.php::testTheOpenCasesAreSpreadAsOnTheBoard + ::testSannesQueueHoldsTheGroenwerkDeregistrationAndSemsRegistration (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven opens her start page
- THEN her work queue holds seven open cases, among them the uitschrijving of Groenwerk Van Dijk & Zn. VOF and the
  inschrijving of Sem de Bruijn

#### Scenario: the team queue keeps four cases
@e2e exclude covered by tests/Unit/Settings/KvkExampleSetQueueTest.php::testNewCasesWaitInTheQueue (phpunit)

- GIVEN the `kvk` example set is installed
- WHEN the team lead reads the cases without a handler
- THEN HR-2026-0400, HR-2026-0407, HR-2026-0411 and HR-2026-0413 wait in group registratie, status Ontvangen

### Requirement: The KvK registration case carries a designed confirmation letter
The kvk example set SHALL attach a styled, Dutch-language confirmation letter to case HR-2026-0412.

#### Scenario: The handler opens the letter
- **GIVEN** the kvk example set is installed
- **WHEN** the handler opens 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx' on HR-2026-0412
- **THEN** the letter names mevrouw F. Roelofs, Broodmarkt 12, 3811 KX Amersfoort, HR-2026-0412 and both trade names
- **AND** its default language is nl-NL
