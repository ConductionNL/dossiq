---
kind: code
---

# Proposal: step-progress

## Summary

The KvK boards (DqWerkvoorraad, DqZaakEenmanszaak, DqZaakJaarrekening) show where a case stands in its statuses: a
"Stap" column with "Stap 4 van 5" and a dot per step in the work queue, "stap 4 van 5" in the case header, and a missed
step in red in the stage strip ("Deponering: niet ontvangen"). nextcloud-vue ships this generically as step progress
(nextcloud-vue change `step-progress`: the `steps` cell, the `steps` header chip with `visibleWhen`, and the stages
widget's missed state). This change configures dossiq to use it. No code: a case type flag and manifest configuration.

## What changes

- `caseType.stepProgress` (boolean, default false), declared in `register.d/99-case-type-step-progress.json`.
- The Cases list gets a `step` column (`widget: "steps"`), hidden by default; a list shows it through a saved view's
  `columns` or the column picker.
- The case page header gets a `steps` chip, shown only for a case type with `stepProgress`.
- The case page's stage strip marks a status the case passed without reaching it as missed, for a case type with
  `stepProgress` (`missedWhenSkipped: "caseType.stepProgress"`).
- The KvK case-type packages (handelsregister-inschrijving, handelsregister-mutaties) set `stepProgress: true`.

## Not in scope

The KvK work queue as a saved view (the boards' columns and tabs) belongs to the KvK demo configuration. The
jaarrekening package's statuses (Wacht op deponering, Te laat, Ontvangen, Afgehandeld) do not yet follow the board's
five steps; aligning them is the packages' lane.
