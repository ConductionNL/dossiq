# example-sets Specification

## Purpose
What dossiq's example sets do for the people who explore them. The requirements were first written by the change `kvk-set-unassigned-queue` (archived 2026-11-30 under `openspec/changes/archive/2026-11-30-kvk-set-unassigned-queue/`) and cover: the KvK set leaves newly received cases in the team queue.

## Requirements

### Requirement: The KvK set leaves newly received cases in the team queue

The KvK example set MUST hold at least three open cases in status "Ontvangen" with an `assignedGroup` and no
`assignee`, so the queue of cases without a handler shows work coming in. Every other open case keeps its handler.

#### Scenario: Sanne opens the queue

- GIVEN the KvK set is installed
- WHEN Sanne (registration group) opens the cases without a handler
- THEN she sees HR-2026-0414 (Sem de Bruijn), HR-2026-0401 (Groenwerk Van Dijk vof) and HR-2026-0380 (Stichting Buurtkracht Oost)
- AND each was received one or two days ago and is in status "Ontvangen"
