## ADDED Requirements

### Requirement: The KvK set leaves newly received cases in the team queue

The KvK example set MUST hold at least three open cases in status "Ontvangen" with an `assignedGroup` and no
`assignee`, so the queue of cases without a handler shows work coming in. Every other open case keeps its handler.

#### Scenario: Sanne opens the queue

- GIVEN the KvK set is installed
- WHEN Sanne (registration group) opens the cases without a handler
- THEN she sees HR-2026-0414 (Sem de Bruijn), HR-2026-0401 (Groenwerk Van Dijk vof) and HR-2026-0380 (Stichting Buurtkracht Oost)
- AND each was received one or two days ago and is in status "Ontvangen"
