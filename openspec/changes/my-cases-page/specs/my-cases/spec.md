# My cases

## ADDED Requirements

### Requirement: Mijn zaken lists only the reader's own cases

The page `MyCases` SHALL list only cases whose case handler is the signed-in user, with the columns Case (title and number), Requester, Status, Deadline and Case handler.

#### Scenario: Mijn zaken lists only my cases
- GIVEN Noor de Vries is signed in and five open cases are assigned to her
- WHEN she opens Mijn zaken
- THEN a table with the columns Case, Requester, Status, Deadline and Case handler lists her cases and no others

### Requirement: Status tabs carry counts

The page SHALL offer the quick filters Open, Waiting on the applicant, Closed and All, each showing how many of the reader's cases it holds.

#### Scenario: Status tabs carry counts
- GIVEN Noor has 5 open cases, 1 waiting on the applicant and 23 closed
- WHEN the page loads
- THEN the tabs read Open 5, Waiting on the applicant 1, Closed 23, All 29, and choosing a tab filters the table to that set

### Requirement: The team panel shows who carries what

The page SHALL show a card beside the list with each member of the reader's team, their open cases and overdue cases.

#### Scenario: The team panel shows who carries what
- GIVEN Noor belongs to the team Dienstverlening
- WHEN the page loads
- THEN a team card beside the table lists each member with their number of open cases

### Requirement: The reader's tasks sit beside the list

The page SHALL show the reader's open tasks beside the list, and an empty card with a link to the work board when there are none.

#### Scenario: No tasks shows an empty card
- GIVEN Noor has no open task
- WHEN the page loads
- THEN the tasks card says there are no tasks for today and links to the work board

### Requirement: The header says what is waiting

The page header SHALL carry an eyebrow naming the app and team, the title My cases and a subtitle with the number of open cases.

#### Scenario: Header says what is waiting
- GIVEN the counts above
- WHEN the page loads
- THEN the header shows the eyebrow, the title and a subtitle naming the open cases
