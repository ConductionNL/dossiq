# Milestone tracking spec follows what ships: dependencies order the timeline

## Why

The coverage lanes could not link four milestone-tracking scenarios to a test, because the spec described behaviour dossiq does not have. `Milestone dependencies MUST be enforceable` asked for a refusal ("Mijlpaal 'Documenten compleet' moet eerst bereikt zijn") when a milestone is reached before its predecessor. No code refuses that: `MilestoneService::markMilestone()` records any milestone, and `dependsOn` is read only by `MilestoneSchedule`, which dates a milestone from its latest predecessor (REQ-MST-01, in the same spec). The two requirements contradicted each other.

`Milestone deadline calculation` also had wrong arithmetic: 2026-03-01 is a Sunday and 2026-03-08 a Sunday, so "5 working days" could not land there.

Coordinator decision 23 Dec 2026 (same rule as openregister and keepiq): the shipped code is the authority unless the code is the bug. Gating milestones on predecessors would refuse workflow- and status-triggered reaches that arrive out of order, so the code is not the bug here.

## What changes

- Requirement `Milestone dependencies MUST be enforceable` is replaced by `Milestone dependencies MUST order the timeline without gating reaching`: sequential and parallel dependencies are scheduling (dated from the latest predecessor), and a milestone can be reached before its predecessor.
- Scenario `Milestone deadline calculation` uses a Monday start (2026-03-02) and the date the working-day calculator gives (2026-03-09); its UI clause is dropped because the indicator scenarios already cover it.
- Each changed scenario is linked to the PHPUnit test that proves it (two new tests, two existing).

## Impact

Spec and tests only. No code, schema or API change.
