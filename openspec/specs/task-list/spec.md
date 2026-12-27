# task-list Specification

## Purpose
What dossiq does for task list. The requirements were first written by the change `tasks-board-column-widths` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-tasks-board-column-widths/`) and cover: The task list columns take the board's widths.

## Requirements

### Requirement: The task list columns take the board's widths

The task list SHALL draw Onderwerp at 168px, Status at 185px, Prioriteit at 133px, Deadline at 153px and Behandelaar at
191px. Taak SHALL take the rest, which is the board's 150px at 1440px; on a wider screen the extra width goes to Taak, not
to Behandelaar (dossiq#5395). Deadline is 20px wider than the board's 133px so that a deadline written as its weekday
reads whole.

#### Scenario: DqTasks Prioriteit column position
@e2e exclude covered by tests/vitest/simpleTaskListBoardWidths.spec.js ("gives each column the board's width") (vitest)

- **THEN** "Prioriteit" starts 563px after the title column, as on the board

#### Scenario: A wide screen gives the room to the task titles
@e2e exclude covered by tests/vitest/simpleTaskListBoardWidths.spec.js ('leaves the task title as the one column that takes the rest') (vitest)

- **GIVEN** the task list at 1920px
- **THEN** Behandelaar stays 191px wide and Taak is wider than 150px, so a title breaks between words

#### Scenario: A weekday deadline reads whole
@e2e exclude covered by tests/vitest/simpleTaskListBoardWidths.spec.js ("gives each column the board's width") (vitest)

- **GIVEN** a task due this Thursday, in Dutch, at 1440px
- **THEN** its Deadline cell reads "Donderdag" with the day and month, not cut with an ellipsis

### Requirement: The task list names a state as the task page does

The Tasks list SHALL show a task's state in the words the task page's state pill uses, and SHALL colour it by the
state, not by the shown words: ready to claim blue, in execution purple, completed green, terminated red.

#### Scenario: DqTasks active status pill
@e2e exclude covered by tests/vitest/boardPillTones.spec.js ('draws a task in progress purple, keyed on the state itself', 'names a task state in the words of the task page (DqTasks "In uitvoering")') (vitest)

- **GIVEN** an active task in the Tasks list, in Dutch
- **THEN** its Status pill reads "In uitvoering" in purple, as the pill on its task page

### Requirement: The task list sorts by deadline and priority

The Tasks list SHALL open sorted on the deadline, soonest first, and SHALL let the reader sort it by deadline or by
priority from the column headers, over the whole inbox rather than the page on screen.

#### Scenario: DqTasks overdue first by deadline
@e2e exclude covered in part by tests/vitest/simpleTaskListSort.spec.js ('opens on the deadline, soonest first', 'lets the Priority and Deadline headers sort') (vitest): the list is configured to open on Deadline ascending and the Deadline header sorts; the rendered order of an overdue task is not drawn in a browser

- **GIVEN** the Tasks list
- **THEN** the overdue task comes first and the Deadline header shows an ascending sort

### Requirement: The task list names the team of an unclaimed task

The Tasks list SHALL show, for a task nobody holds, the team it is offered to in the Behandelaar column, as
"<team>, niet geclaimd" with the team's initials.

#### Scenario: DqTasks unclaimed group task
@e2e exclude covered by tests/vitest/simpleTaskListPooledHandler.spec.js ('names the candidate team of a task nobody holds') (vitest)

- **GIVEN** an unclaimed task offered to the group "Team Woo"
- **THEN** its Behandelaar cell reads "TW  Team Woo, niet geclaimd"

### Requirement: The task list links a task's case with its number

The Tasks list SHALL show the subject of a dossiq task as a link to that case's page, with the case number on a
muted line under it. A task of another app SHALL show its subject as text.

#### Scenario: DqTasks Subject links the case
@e2e exclude covered by tests/vitest/simpleTaskListSubjectLink.spec.js ("links a dossiq task's subject to its case page", 'shows the case number under the subject') (vitest): the Subject column is a link to the case detail route with the case number as its secondary line

- **GIVEN** the task "Hoorzitting inplannen" on case 2026-0074 "Bezwaar parkeerboete Havenstraat"
- **THEN** its Subject cell links "Bezwaar parkeerboete Havenstraat" to the case page, with "2026-0074" under it

### Requirement: The task list shows a title and subject in full

The Tasks list SHALL show a task's title and its subject in full, wrapping over lines within their columns, rather
than cutting them with an ellipsis.

#### Scenario: DqTasks long title wraps
@e2e exclude covered by tests/vitest/simpleTaskListWraps.spec.js ('lets the %s column wrap') (vitest)

- **GIVEN** a task "Bezwaarschrift aanvullen bij de indiener" in the Tasks list
- **THEN** its title reads in full over three lines

### Requirement: The task list draws a deadline in its urgency

The Tasks list SHALL draw an open task's deadline in red when it is past or today, with a red edge on the row; in
orange when it is tomorrow or the day after; by weekday and date within the coming week; and as the short date after
that. A finished task's deadline SHALL read "Klaar op <date>" in grey, without the edge.

#### Scenario: DqTasks deadline in words
@e2e exclude covered in part by tests/vitest/simpleTaskListDeadlineTones.spec.js ('draws today red, the next two days orange, the coming week by name', 'reads a finished task\'s deadline as "Klaar op ..."') (vitest): the deadline tones, the windows and the "Klaar op {date}" label are pinned in the page configuration; the rendered text "Vrijdag 9 okt" is not drawn in a browser

- **GIVEN** today is Wednesday 7 October
- **THEN** an open task due on the 9th reads "Vrijdag 9 okt" in orange, and a task finished with deadline the 6th
  reads "Klaar op 6 okt" in grey

### Requirement: The task list filters from its column headers

The task list's Subject, Status, Priority and Deadline columns SHALL filter on the task inbox's search fields
(`objectUuid`, `state`, `priority`, `dueAt`), so their headers carry a funnel that writes the sidebar's filter.

#### Scenario: DqTasks column filters
@e2e exclude covered in part by tests/vitest/simpleTaskListHeaderFunnels.spec.js ('filters Subject, Status, Priority and Deadline through the search fields') (vitest): exactly those four columns filter on the inbox search fields and Taak and Behandelaar do not; the active funnel on Deadline is not drawn in a browser

- **GIVEN** the task list with the month's deadline filter
- **THEN** Onderwerp, Status, Prioriteit and Deadline carry a funnel, the Deadline one active
- **AND** Taak and Behandelaar carry none
