# example-sets Specification

**OpenSpec changes**: [kvk-set-organisation-profile](../../changes/archive/2026-11-30-kvk-set-organisation-profile/), [kvk-set-unassigned-queue](../../changes/archive/2026-11-30-kvk-set-unassigned-queue/) _(archived 2026-11-30)_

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

- GIVEN the KvK set is installed
- WHEN Sanne (registration group) opens the cases without a handler
- THEN she sees HR-2026-0414 (Sem de Bruijn), HR-2026-0401 (Groenwerk Van Dijk vof) and HR-2026-0380 (Stichting Buurtkracht Oost)
- AND each was received one or two days ago and is in status "Ontvangen"

### Requirement: The kvk set's at-risk deadlines are the board's

The `kvk` example set SHALL date its cases so that the open cases with a deadline within seven days are exactly
HR-2026-0349, 0409, 0412, 0380, 0399 and 0410, ordered by deadline, with 0349 22 days late.

#### Scenario: Ruud reads Termijnen in gevaar
- GIVEN the kvk set is installed today
- WHEN Ruud Hofstede opens his team page
- THEN "Termijnen in gevaar" lists HR-2026-0349, 0409, 0412, 0380, 0399 and 0410
- AND HR-2026-0349 reads 22 dagen te laat

#### Scenario: Sanne's deadlines this week
- GIVEN the kvk set is installed today
- WHEN Sanne Verhoeven opens her view "Termijn deze week"
- THEN it holds HR-2026-0412 (today) and HR-2026-0380 (in 3 days)
