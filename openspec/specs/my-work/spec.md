---
status: done
---

# My Work Specification

**Name collision, read before editing either file.** This spec is about the
`/my-work` case index — labelled "Assigned to me" in the navigation since
`add-work-queue`, and still called "My Work" here because that was its name
when this spec was written. The app's *landing page* (route `/`, nav label
"My work") is a different surface, specified in
`openspec/specs/my-work-landing/spec.md`. If you are looking for the widgets a
handler sees on opening the app, that is the other file.

## Purpose

My Work is the personal starting point for a case handler: the list of cases
assigned to the signed-in user. It answers the daily question "what is on my
plate?" by scoping the standard case index to `assignee == currentUser` and
rendering it as one list sorted on urgency, as board DqAssignedToMe draws
it.

It is one of three surfaces in the My work group, and each answers a different
question. **Queue** (`/queue`) holds what nobody has picked up: no `assignee` and
`isFinalStatus` false. **Assigned to me** (this page) holds what is the signed-in
user's. **All cases** holds everything. Assigning a case moves it from the Queue to
this page; All cases shows it either way. See `openspec/changes/add-work-queue`. It deliberately reuses the
same index engine as the "All cases" view rather than a bespoke board, so
filtering, sorting, the sidebar and navigation behave identically.

**Scope note (2026-07):** My Work was simplified from a bespoke cases+tasks
"werkvoorraad" board (urgency grouping, filter tabs, show-completed) to a
standard `CnIndexPage` card list of assigned cases. Task aggregation, urgency
grouping and cross-app (Pipelinq) workload were dropped from this view.

**Update 2026-09-13 (dashboard-my-work-split):** the personal-workload
dashboard widgets this note used to point at have moved off the Dashboard
onto the new My Work landing page (`openspec/specs/my-work-landing/spec.md`,
route `/`) — they are no longer on `/dashboard`.

**Competitive context**: Dimpact ZAC provides a configurable worklist with
signaling cards and real-time updates; xxllnc Zaken uses phase-bound task
lists; Flowable offers a unified task inbox with claiming and delegation.
Dossiq takes a deliberately simple approach: the current user's cases in the
standard index, plus dashboard widgets for tasks/overdue at-a-glance.

## Data Sources

My Work queries one OpenRegister schema in the `dossiq` register:
- **Cases**: schema `case`, base filter `assignee == currentUser` (the signed-in
  user's uid, resolved client-side from `@nextcloud/auth`). No status filter is
  applied — every case assigned to the user is listed regardless of lifecycle
  state, so a handler sees their full assigned load.

## Requirements

### Requirement: Personal Case Index [MVP]

The system MUST provide a "My Work" navigation entry that opens a case index
scoped to the current user's assignments, implemented as a thin `CnIndexPage`
wrapper in `src/views/MyWorkCards.vue` (register `dossiq`, schema `case`,
base filter `{ assignee: <current uid> }`). It is a `type: "custom"` manifest
page because the stock index base-filter resolves only `@route.*` tokens, not
the `@me` current-user token; the wrapper injects the resolved uid.

#### Scenario: View assigned cases
@e2e tests/e2e/my-work-assigned-cases.spec.ts

- GIVEN user "Jan" is `assignee` on 3 cases and on 0 other cases
- WHEN Jan navigates to "My Work"
- THEN the system MUST display exactly those 3 cases
- AND a case where Jan is NOT the assignee MUST NOT appear

#### Scenario: One list, most urgent first
@e2e tests/e2e/spec-coverage/my-work.spec.ts

- GIVEN Jan is viewing My Work
- THEN the cases MUST show as one list of cards sorted on urgency, the most
  urgent first, as board DqAssignedToMe draws it (Cards selected in the
  view choice of Table, Cards, Board and Map); the same list as a table is one
  click away under Table
- AND the line under the title MUST say how many cases are on Jan's name and
  that they are sorted most urgent first ("10 zaken op uw naam · meest urgente
  eerst")

### Requirement: Row Display [MVP]

Each case row MUST present the case in human-readable form, as board
DqAssignedToMe draws it.

@e2e exclude Requires an assigned case with a case type + status; row field
rendering is data-dependent.

#### Scenario: Row fields
@e2e exclude covered in part by tests/e2e/spec-coverage/my-work.spec.ts 'a card shows the identifier and title of the case' (playwright: the card carries the identifier and the title; it is skipped as `fixme` until the view overrides are applied). No test reads the case-type name, requester, status name, deadline date, urgency, the "Te laat" heading or the stand-in line
- GIVEN an assigned case with a caseType and a status
- THEN the row MUST display:
  - The identifier (e.g. "2026-0118")
  - The case title
  - The **case-type name** (not its raw UUID) and the requester ("Woo-verzoek · Linda Bakker")
  - The **status name** (not its raw UUID)
  - The deadline date when set ("Termijn 27 okt")
  - The urgency (Kritiek, Bijna or Normaal)
- AND cases whose deadline is in the past MUST sit under the heading "Te laat",
  so overdue does not rely on colour alone
- AND a case held as a stand-in MUST say for whom and until when ("Voor Esra Demir, tot 2 nov")

#### Scenario: Case-type / status name resolution
- GIVEN the list renders case-type and status names
- WHEN My Work renders its rows
- THEN the index MUST load the `caseType` and `statusType` collections
  once and resolve names from them, never raw UUIDs

### Requirement: Item Navigation [MVP]

Opening a case from My Work MUST navigate to that case's detail view.


#### Scenario: Open a case
@e2e exclude covered in part by tests/e2e/case-list-next-and-previous.spec.ts 'a handler walks a filtered queue @spec REQ-CPL-02' (playwright: clicking a row link of the Cases list opens `/cases/<id>` and the case heading). "Assigned to me" is a saved view of that same list, but no test opens a case from that view, or asserts the route name `CaseDetail`
- GIVEN case 2026-0118 appears in My Work
- WHEN the user clicks the row
- THEN the system MUST navigate to the `CaseDetail` route for that case id

### Requirement: Empty State [MVP]

When the current user has no assigned cases, My Work MUST show the standard
index empty state (provided by `CnIndexPage`) rather than an error or a blank
page.

#### Scenario: No assigned cases
@e2e tests/e2e/my-work-assigned-cases.spec.ts
- GIVEN the current user is the assignee on no cases
- WHEN they navigate to "My Work"
- THEN the system MUST display the index empty state and MUST NOT error

### Requirement: Personal-Workload Dashboard Widgets [MVP]

Independently of the My Work index, the system MUST provide Nextcloud dashboard
widgets that summarise the user's workload at a glance.

@e2e exclude NC dashboard widget IWidget PHP classes + Vue bundle loading;
covered by PHPUnit + smoke tests, not Playwright browser assertions.

#### Scenario: My Tasks / Overdue widgets
@e2e exclude covered in part by tests/Unit/Dashboard/MyOpenWorkWidgetTest.php::testSummarisesCasesAndTasks (phpunit: two open cases on the user's name and three open tasks with "1 late, 1 today", linking to My work) and ::testDeclaresTheItemApiAndTheButton (phpunit: one button to My work, "Go to My work" in English). No test asserts the red colouring of late rows, the cases in the user's queue or the archive reviews, which the Nextcloud item widget does not draw
- GIVEN the Nextcloud dashboard is displayed
- THEN the Dossiq "Mijn werk" widget MUST summarise the user's open work in
  one widget, as the board `DqNextcloudDashboard` draws it: open cases on the
  user's name, open tasks with how many are late, cases in the user's queue
  and archive reviews, read from the same source as My Work
- AND late cases and tasks MUST be shown in red
- AND "Naar Mijn werk" MUST navigate into the app

#### Scenario: Dashboard preview panel
@e2e exclude drift: `src/views/dashboard/MyWorkPreview.vue` is not in the repository any more, and nothing in `src/` or `tests/` names it. The summary of the user's open work on the Nextcloud dashboard is the "My work" widget (`lib/Dashboard/MyOpenWorkWidget`), covered in part by tests/Unit/Dashboard/MyOpenWorkWidgetTest.php (phpunit). This scenario should be rewritten to the app's My work page or removed
- GIVEN the user opens the Dossiq app dashboard (home view)
- THEN `src/views/dashboard/MyWorkPreview.vue` MUST show a summary of the
  user's assigned work

### Requirement: Lenses on the Cases index [V1]

You switch between your cases, unclaimed cases and all cases on one list.
The `Cases` page (`src/manifest.json`, type `index` over `case`) SHALL
carry `quickFilters` chips in this order: All (no filter), Mine
(`assignee = @me`, `isFinalStatus = false`), Unclaimed
(`assignee = "IS NULL"`, `isFinalStatus = false`), Closed
(`isFinalStatus = true`) and Overdue (`deadline lt @today`,
`isFinalStatus = false`). All SHALL be the default chip. Exactly one chip
is active at a time and choosing a chip SHALL replace the previous chip's
filter, not stack on it. The Unclaimed chip SHALL use the same filter as
the Queue page's base filter, so the two lists agree. The Queue page and
the My Work page SHALL stay as they are: no page is folded, retired or
moved by this requirement.

**Decision D-default, revised by Ruben.** This requirement asked for Mine
as the default chip and it now asks for All. A `quickFilters` list
activates a chip on mount: the one marked `default`, and the first one
when none is marked. A Mine default therefore narrows every reader's first
paint to their own rows before they have chosen anything, and a person
with no cases lands on an empty list that reads as an empty register
rather than as a filter. All as the default keeps the landing view the one
the page has always shown; Mine is one click away and stays visibly
active once chosen. This is the pattern `parties-on-the-case` established
on both indexes.

#### Scenario: All is the lens you land on, Mine is one click away
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case assigned to the signed-in user and an open case assigned to another user
- **WHEN** you open the Cases page
- **THEN** the chip All SHALL be active and the list SHALL show both cases
- **AND** choosing the chip Mine SHALL show the case assigned to you and SHALL NOT show the other user's case

#### Scenario: Unclaimed shows what nobody has picked up
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case with no assignee and an open case assigned to the signed-in user
- **WHEN** you choose the chip Unclaimed
- **THEN** the list SHALL show the unassigned case and SHALL NOT show the assigned one
- **AND** the Queue page SHALL show the same unassigned case

#### Scenario: All shows every open and closed case
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case assigned to another user and a closed case
- **WHEN** you choose the chip All
- **THEN** the list SHALL show both cases

#### Scenario: Chips replace each other
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** the Cases page with the chip Unclaimed active
- **WHEN** you choose the chip Mine
- **THEN** only Mine SHALL be active
- **AND** the list SHALL show no unassigned case

### Requirement: One queue holds everything waiting on a person (REQ-QUEUE-02)

A person's queue SHALL hold, from the declared sources, the cases assigned
to them, the cases where they hold the coordinator seat, their open tasks,
consultations asked of them, approvals awaiting their signature, mentions
of them, and work they cover for an absent colleague. An item SHALL leave
the queue when the thing it points at is done, taken over or withdrawn. A
person SHALL NOT be able to dismiss an item whose work still stands.

#### Scenario: a caseworker opens one page, not six
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a handler with assigned cases, a coordinator seat, two open tasks and one consultation
- **WHEN** they open their queue
- **THEN** all of them SHALL be listed

#### Scenario: an item closes with its work
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a queue item pointing at an open task
- **WHEN** the task is completed
- **THEN** the item SHALL leave the queue

#### Scenario: a person cannot dismiss live work
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a queue item for a case still assigned to the person
- **WHEN** they try to remove it
- **THEN** it SHALL stay
- **AND** they SHALL be offered to hide its group for today instead

#### Scenario: covering for an absent colleague reaches the queue
@e2e exclude covered by tests/Unit/Service/Queue/Source/CoveredWorkSourceTest.php::testCoveredCasesThenTasksBecomeRowsNamingTheAbsentee and tests/Unit/Service/Queue/QueueSourceContractTest.php::testCoveredWorkIsMarked (phpunit)

- **GIVEN** a handler covering for an absent colleague
- **WHEN** they open their queue
- **THEN** the colleague's waiting work SHALL be listed and marked as covered

### Requirement: A daily digest arrives only when there is something to say (REQ-QUEUE-03)

dossiq SHALL send a person a daily digest of their open work, at a time
they choose, over the platform's notification dialect. A person with an
empty queue SHALL receive no digest. The digest SHALL name what is waiting
and what is overdue and SHALL link into the queue. It SHALL NOT repeat the
assignment notice. It SHALL be switchable off through the platform's
notification preferences.

#### Scenario: the digest arrives at the chosen time
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a handler with four waiting items and a chosen time of 08:00
- **WHEN** the digest job runs
- **THEN** they SHALL receive one message naming those four

#### Scenario: an empty queue sends nothing
@e2e exclude covered by tests/Unit/BackgroundJob/DailyDigestJobTest.php::testAnEmptyQueueSendsNothing (phpunit)
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a handler with an empty queue
- **WHEN** the digest job runs
- **THEN** they SHALL receive no message

#### Scenario: the digest is not the assignment notice

- **GIVEN** a case assigned to a handler this morning
- **WHEN** the digest runs that evening
- **THEN** the digest SHALL list the case
- **AND** it SHALL NOT be the assignment notice message

#### Scenario: a person switches it off where they switch off everything else
@e2e exclude covered by tests/Unit/Service/Queue/DigestPreferencesDueTest.php::testNeverDueWhenSwitchedOff and tests/Unit/Service/Queue/DigestPreferencesRoutingTest.php::testTheRoutedAnswerWinsOverTheLocalMirror (phpunit)

- **GIVEN** a handler who disabled the digest in the notification preferences
- **WHEN** the digest job runs
- **THEN** they SHALL receive no message

### Requirement: One screen closes out the day (REQ-QUEUE-04)

dossiq SHALL offer a screen listing everything a person touched today,
with a place to record an update per item. Where humaniq is present, the
screen SHALL place humaniq's hours leaf per item so time is recorded
there. dossiq SHALL NOT store hours. Where humaniq is absent, the screen
SHALL show no time field.

#### Scenario: everything touched today, in one place
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a handler who touched five cases and two tasks today
- **WHEN** they open the end-of-day screen
- **THEN** all seven SHALL be listed

#### Scenario: an update is recorded per item
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** the end-of-day screen
- **WHEN** a handler writes an update against one case
- **THEN** it SHALL be recorded on that case

#### Scenario: time goes to humaniq, or nowhere
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** an instance with humaniq present
- **WHEN** a handler records time on an item
- **THEN** it SHALL be written through humaniq's hours leaf

#### Scenario: no humaniq, no time field
@e2e exclude covered by tests/vitest/endOfDayScreen.spec.js::places humaniq's hours leaf per row and offers no time field of its own (vitest): asserts the manifest declares only the leaf and no time field, so an install without humaniq registers no leaf; it does not run the screen without humaniq


- **GIVEN** an instance without humaniq
- **WHEN** the end-of-day screen is opened
- **THEN** no time field SHALL be offered

### Requirement: A person plans an item with no case (REQ-QUEUE-05)

A person SHALL be able to plan an item on their own agenda without
attaching it to a case, optionally from a template. It SHALL be a calendar
event on that person's calendar, SHALL reach their queue as a declared
source, and SHALL NOT be a case, SHALL NOT enter any case count, and SHALL
NOT appear in any case report.

#### Scenario: a planned item with no case
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a handler
- **WHEN** they plan an item from a template with no case
- **THEN** it SHALL appear on their calendar and in their queue

#### Scenario: it is not a case
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a planned item with no case
- **WHEN** the open case count and the case list are read
- **THEN** it SHALL be in neither

#### Scenario: a planned item is removed where it lives
@e2e exclude covered in part by tests/Unit/Service/Queue/PersonalAgendaPlanTest.php::testAPlannedItemIsWrittenToTheFirstWritableCalendar (phpunit: the answer names the calendar it was written to and its CalDAV path, `calendars/els/personal/abc-123.ics`). No test asserts that Dossiq offers no second remove route

- **GIVEN** a planned item was written
- **THEN** the answer SHALL name the calendar it was written to and its CalDAV path
- **AND** the person SHALL remove it in their own calendar (the Calendar app, or a CalDAV DELETE on that path); Dossiq SHALL offer no second remove route

### Requirement: A person keeps a private stage on a shared case (REQ-QUEUE-06)

A person SHALL be able to set their own stage on a case, visible only to
them. It SHALL NOT change the case's status, SHALL NOT be visible to any
other person, and SHALL NOT enter any report. The case page SHALL show the
case's own status prominently and the personal stage as private to the
reader.

#### Scenario: a personal triage lane on a shared case
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a case shared by two handlers
- **WHEN** the first sets their personal stage to Wachten op advies
- **THEN** the second SHALL NOT see it

#### Scenario: the case's own status is unchanged
@e2e tests/e2e/one-personal-queue.spec.ts

- **GIVEN** a case in status In behandeling
- **WHEN** a handler sets a personal stage
- **THEN** the case status SHALL still read In behandeling

#### Scenario: no stage on a case the person cannot read
@e2e exclude an API-only refusal; covered by PersonalQueueControllerTest::testAStageOnACaseTheCallerCannotReadIsRefused and the dossiq-api-flows Newman collection

- **GIVEN** a case id the person may not read, or one that names no case
- **WHEN** they set a personal stage on it
- **THEN** the answer SHALL be 403 and nothing SHALL be stored
- **AND** the stage itself stays a free label of at most 60 characters: there is no fixed list of stages

#### Scenario: a personal stage is not a report dimension

- **GIVEN** cases carrying personal stages
- **WHEN** a status report is run
- **THEN** it SHALL group by the case status only

### Requirement: A digest names only what its recipient may read (REQ-QUEUE-03a)

The daily digest job SHALL compose each person's digest with that person as the acting user, so every read is answered the way it is answered for them. The previous acting user SHALL be restored even when composing fails. Only the digest record SHALL be written as the background service account. Without a usable account nothing SHALL be composed or sent.

#### Scenario: two recipients, two digests, no leak
@e2e exclude a cron job with no browser gesture; covered by DailyDigestJobServiceAccountTest::testEachDigestListsOnlyWhatItsRecipientMayRead and the live check in the PR

- **GIVEN** a case assigned to alice that only bob may read
- **WHEN** the digest job runs for alice and bob
- **THEN** alice's digest SHALL NOT name that case
- **AND** each digest SHALL name only cases its recipient may read

#### Scenario: the digest record is written as the account
@e2e exclude a cron job with no browser gesture; covered by DailyDigestJobServiceAccountTest::testTheDigestIsSentAsTheAccount

- **WHEN** a digest is sent
- **THEN** the `workDigest` record SHALL be written by the background service account
- **AND** no user SHALL remain signed in after the run

### Requirement: A My Work row keeps its content inside the row and its late deadline readable (REQ-MW-CARD-01)

A row on Assigned to me SHALL keep every chip inside the row; a chip whose text
does not fit SHALL end in an ellipsis and carry its full text as a tooltip. A
deadline that is late SHALL be drawn in a colour with at least 4.5:1 contrast on
the row's background.

#### Scenario: A long case type stays inside the row

- **GIVEN** a case whose case type is "Omgevingsvergunning kleine bouwactiviteit"
- **WHEN** the handler opens Assigned to me
- **THEN** the case type chip SHALL end inside the row
- **AND** its tooltip SHALL show the full case type

#### Scenario: A late deadline can be read

- **GIVEN** a case whose deadline has passed
- **WHEN** the handler opens Assigned to me
- **THEN** the deadline text SHALL have at least 4.5:1 contrast on the row

### Requirement: Your team's queue shows its deadlines as dates (REQ-MW-CARD-02)

The Deadline column of Your team's queue and of Cases you follow SHALL show the
deadline as a date in the reader's locale, not as the stored ISO string.

#### Scenario: The team queue shows a date
@e2e exclude covered in part by tests/vitest/teamQueueDeadlineDate.spec.js 'draws the date widget, so the reader sees a date and not the ISO string' (vitest: the team queue's Deadline column is declared with the `date` widget, which the library formats in the reader's locale). No test renders the column and reads "7 dec. 2026"

- **GIVEN** an unassigned case of the reader's team with deadline 2026-12-07
- **WHEN** the reader opens My work, My team
- **THEN** the Deadline column SHALL show a date such as "7 dec. 2026"

### Requirement: A planned item starts at the next working day at 10:00

The "Plan an item" dialog SHALL open with "When" set to the next working day after today at 10:00, the working day read
from the organisation's working-day calendar (the built-in list when no calendar answers). The reader SHALL be able to
change it before planning.

#### Scenario: On a Friday
@e2e exclude covered by tests/Unit/Service/Queue/PlannedItemDefaultsTest.php::testAFridayIsFollowedByMonday (phpunit)

- GIVEN today is Friday 9 October 2026 and the weekend is not worked
- WHEN the reader opens "Iets inplannen"
- THEN "Wanneer" reads Monday 12 October 2026 10:00

#### Scenario: Before a closure day
@e2e exclude covered by tests/Unit/Service/Queue/PlannedItemDefaultsTest.php::testAnAdministeredClosureDayIsSkipped (phpunit: with an administered closure on Tuesday 1 September 2026, a Monday is followed by Wednesday 10:00, and by Tuesday without the closure)

- GIVEN today is Monday and the organisation is closed on Tuesday
- THEN "Wanneer" reads Wednesday 10:00

### Requirement: The urgency score reads every open term (REQ-OTE-06)

The work queue's urgency score SHALL take a case's deadline from the nearest
end date among its term instances that are `lopend`, `verlengd`, `paused` or
`exceeded`, so a paused or extended term counts with the end date it has
now. Only when the case has none SHALL it read the case's `deadline`.

#### Scenario: A paused term keeps its case in the queue
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testComputeQueueReadsAPausedTerm (phpunit)

- **GIVEN** a case whose only statutory term is `paused`, ending in 4 working days
- **WHEN** the work queue is computed
- **THEN** the case's days until the deadline SHALL be 4, read from that term

### Requirement: One front-end helper decides days left and overdue (REQ-OTE-07)

Every surface that shows days left or overdue for a case or a term SHALL get
both from `src/utils/deadlineCountdown.js`: whole days between the reader's
local today and the deadline's day, overdue only when that is below zero. No
component SHALL subtract dates for this itself.

#### Scenario: Every surface agrees on the last day
@e2e exclude covered by tests/vitest/lastDayAgreesEverywhere.spec.js (the countdown helper, case helpers, case list, dashboard and terms panel; the Woo panel no longer counts days itself) (vitest)

- **GIVEN** a deadline of today
- **WHEN** the case list, the case helpers, the terms panel, the dashboard and the Woo panel ask for days left
- **THEN** each SHALL get 0 and not overdue

## Non-Functional Requirements

- **Performance**: My Work reuses the index self-fetch; it MUST page/limit like
  the standard case index rather than loading unbounded results.
- **Accessibility**: Rows MUST be keyboard-operable (focusable, Enter/Space to
  open) and overdue state MUST NOT rely on colour alone (the "Te laat" heading
  is always present). Content MUST meet WCAG AA.
- **Localization**: All labels MUST support English + Dutch via `t()`.
- **Responsiveness**: The list MUST adapt to narrow viewports.

---

### Current Implementation Status

**Implemented (MVP).**

- **My Work index**: `src/views/MyWorkCards.vue` — a `CnIndexPage` card list
  (card default + table toggle) over `dossiq`/`case`, base filter
  `{ assignee: <uid from @nextcloud/auth> }`, wired as the `MyWork`
  `type: "custom"` manifest page (`component: MyWorkView`).
- **Card**: `src/views/MyWorkCaseCard.vue` — title, description, identifier,
  case-type + status names (resolved via parent-supplied UUID→name maps because
  card view does not apply column formatters), deadline with overdue
  highlighting; an urgency chip (see below); click emits `open` → `CaseDetail`.
- **Sort toggle + urgency chip** (see capability `werkvoorraad-intelligent-queue`):
  a server-computed urgency score (deadline incl. termijn extensions/pauses,
  priority, case age) drives an Urgency/Newest sort toggle and a per-card
  urgency chip, sourced from `GET /api/work-queue`. This is deliberately
  narrower than the retired board below — the list itself stays a plain
  `CnIndexPage`; only the ordering signal and the chip are new.
- **Dashboard widgets** (unchanged, still present): `lib/Dashboard/MyTasksWidget.php`,
  `lib/Dashboard/OverdueCasesWidget.php`, `lib/Dashboard/CasesOverviewWidget.php`
  + `src/views/dashboard/MyWorkPreview.vue`.

**Deliberately dropped (was the old werkvoorraad board):**
- Task aggregation, All/Cases/Tasks filter tabs, client-side urgency grouping
  (Overdue/Due-this-week/Upcoming/No-deadline), the show-completed toggle, and
  cross-app (Pipelinq) workload. The `Werkvoorraad` work-queue page was also
  retired (the Workflow Board covers the in-progress view). Sorting-by-priority
  was later reintroduced in server-computed form (see above) — the ad-hoc
  client-side board it originally shipped in was not.

**Not implemented:**
- `@me` support in the nc-vue index base filter (would let My Work be a pure
  manifest `type: "index"` page instead of a wrapper).

### Standards & References

- **ZGW APIs (VNG Realisatie)**: Cases correspond to `Zaak`; `assignee` is the
  handler (behandelaar).
- **WCAG 2.1 AA**: Overdue indicators use text + colour, not colour alone.
- **NL Design System**: CSS variables for colours/spacing supporting theming.

### Requirement: An overdue case is marked on its page and in the case list (REQ-CRS-34)

A case past its deadline SHALL be marked overdue on its case page and on its row in the case list. A case due today SHALL NOT be marked overdue.

Rows: `8.2` (dossiq matrix).

#### Scenario: One late, one due today
@e2e exclude covered in part by tests/vitest/caseHelpersDueDates.spec.js 'reads deadline %s as overdue %s, today %s, tomorrow %s' (vitest: yesterday's deadline is overdue and today's deadline is due today and not overdue). No test opens the case list and checks which row carries the overdue mark
- **GIVEN** a case one day past its deadline and a case due today
- **WHEN** you open the case list
- **THEN** only the first row is marked overdue
