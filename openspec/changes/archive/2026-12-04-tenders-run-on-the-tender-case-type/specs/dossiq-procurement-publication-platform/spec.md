# Delta: dossiq-procurement-publication-platform

## MODIFIED Requirements

### Requirement: REQ-PPP-004 — Material changes to a published tender SHALL be a declarative `wezenlijke-wijziging` calculation, surfacing a re-publication recommendation

Material changes SHALL be surfaced by a declarative calculation; dossiq MUST NOT author a material-change detector service.

A tender is a case, and its procedure facts (CPV codes, procedure,
threshold, award criterion) are answered case properties. When a
contract notice (`aankondiging`) or corrigendum (`rectificatie`)
becomes `confirmed`, the notice MUST keep the tender's values of the
fields the `MaterialChangeRule` register names, as published
(`publishedValues`). Declarative materialised
`x-openregister-calculations` on the notice, `isMaterialChange` and
`materialChangeSummary`, MUST compare those values with the tender's
live ones, and MUST be recomputed when the tender's properties change
(the notice references its tender). The flag sits on the confirmed
notice, not on the generic case schema, so no procurement field is
added to every case. While a confirmed notice of the tender carries
`isMaterialChange: true`, the tender's case page MUST recommend
publishing a `rectificatie` (or `wijziging-opdracht` after award) and
offer to create a draft corrigendum.

Dossiq MUST NOT author a `MaterialChangeDetectorService` — per
ADR-031 this is the calculation anti-pattern. The threshold rules
(what counts as material) MUST be data — a `MaterialChangeRule`
register seed. Recording the published values when a notice is
confirmed is a copy, not a judgement.

Statutory framing: Aw 2012 art. 2.163 (wezenlijke wijziging gegunde
overeenkomst); CJEU jurisprudence on material changes during
procedure (case C-454/06 *pressetext*).

#### Scenario: A CPV code change after publication recommends rectificatie

- **GIVEN** a tender with `cpvCodes: "72200000"` whose contract notice is confirmed
- **WHEN** an operator edits cpvCodes to `"72200000, 72300000"`
- **THEN** the notice's `isMaterialChange` MUST resolve to `true` and
  `materialChangeSummary` MUST name the field with both values, AND the
  case page MUST recommend creating a `rectificatie` notice;
  the operator MAY override (with justification captured in audit).

#### Scenario: A whitespace edit on tender description is not material

- **GIVEN** the same published tender
- **WHEN** an operator fixes a typo in `description`
- **THEN** `isMaterialChange` MUST resolve to `false`; no recommendation
  fires.

#### Scenario: What counts is the register's

- **GIVEN** the `MaterialChangeRule` row for `procedureSoort` is inactive when a notice is confirmed
- **WHEN** the tender's procedure changes afterwards
- **THEN** that notice's `isMaterialChange` MUST stay `false`.
