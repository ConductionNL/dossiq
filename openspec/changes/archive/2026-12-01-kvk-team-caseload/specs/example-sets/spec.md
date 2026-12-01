## ADDED Requirements

### Requirement: The KvK set carries the team caseload of the team lead's board

Dossiq's part of the `kvk` example set MUST hold 42 open cases (cases without an end date), assigned as board
kvk/LpTeamLead draws them: Yusuf Demir 9, Sanne Verhoeven 7, Iris Brouwer 6, Petra Kwakman 5, Marco Hendriks 4,
Lotte de Graaf 3, Noor El Idrissi 2, Thomas Akkerman 2, and 4 without an assignee.

#### Scenario: Ruud opens his start page

- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens the team lead's start page
- THEN the team has 42 open cases and the workload per colleague reads 9, 7, 6, 5, 4, 3, 2 and 2

#### Scenario: the change of officers is Sanne's and due this week

- GIVEN the `kvk` example set is installed
- WHEN the team lead reads the at-risk deadlines
- THEN HR-2026-0380 is assigned to Sanne Verhoeven and its term falls three days after the install day

### Requirement: The KvK agendas read as the start page boards

Sanne Verhoeven's appointments of today MUST read as board kvk/LpStart draws them (Weekstart team registratie,
Afspraak Fenna Roelofs at balie 2, Terugbellen Sem de Bruijn, Werkinstructie UBO-opgave 2.3), and Ruud Hofstede's
agenda MUST hold the five meetings of board kvk/LpTeamLead at 09:30, 10:30, 13:00, 15:30 and 16:30, each on a case.

#### Scenario: Ruud opens his start page

- GIVEN the `kvk` example set is installed with `--daily`
- WHEN Ruud Hofstede opens his start page on any day
- THEN the agenda lists the weekstart, the bila with Lotte de Graaf, the KCC meeting, the UBO work instruction and the
  Saturday counter rota
