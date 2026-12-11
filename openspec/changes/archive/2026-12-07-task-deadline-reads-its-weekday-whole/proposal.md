# A task's weekday deadline reads whole

## Why

The pixel pass of 7 Dec 2026 (zuiddrecht example set, user pieter, Dutch, 1440px) found the Tasks list cutting a
deadline: "Donderdag 10 dec" read "Donderdag 1…". Board DqTasks draws Deadline at 133px and its longest value is
"Vrijdag 9 okt"; a deadline this week is written as its weekday, and "Donderdag" and "Woensdag" with a two-digit day
need 20px more. The list's widths are otherwise the board's.

## What changes

- The Deadline column of the simple task list is 153px instead of 133px. The handler column, which takes the rest,
  gives the 20px (207 -> 187 at 1440px); Prioriteit stays 563px after the title column, as on the board.
- Requirement "The task list columns take the board's widths" in `task-list` names 153px and gains a scenario.

## Impact

Layout only (`src/menu-layout.simple.json`). No data, no API.
