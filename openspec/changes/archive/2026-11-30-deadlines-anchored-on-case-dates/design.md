# Design: deadlines-anchored-on-case-dates

## Where the rule is computed

OpenRegister's declarative calculation computes `deadline` as `startDate + @ref.caseType.processingDeadline`. It cannot read an answered case property by name, nor take the minimum over a list declared on another object. So the rule runs in a pre-persist listener, the same way the inherited deadline does (`CaseInheritedDeadlineListener`, priority -100). The order on a save:

1. OpenRegister calculation (priority 0): the fallback `deadline`.
2. Inherited deadline (-100): a child type's parent term.
3. **Anchored deadline (-105)**: the case type's `deadlineRule`.
4. Statutory term (-110, update only): the term engine's end date.

So a statutory term still decides when one is bound, and a rule replaces only the fallback.

## Config shape (on the case type)

```json
"deadlineRule": {
  "opensAt": {"anchor": "startdatumOnderneming", "offset": "-P7D", "label": "Een week voor de start"},
  "terms": [
    {"anchor": "startdatumOnderneming", "offset": "P7D", "label": "Een week na de start (Hrw 20)"}
  ]
}
```

- `anchor`: a top-level case field (`startDate`, `receivedAt`) or the `name` of an answered entry in `case.properties`. A datetime is read as its date.
- `offset`: an ISO 8601 duration with an optional leading minus.
- `label`: the sentence shown to the handler; it is configuration, so it is written in the case type's language.

## What is materialised

| field | when |
|---|---|
| `deadline` | the earliest term date; left as the save carried it when no term's anchor holds a date |
| `deadlineOpensAt` | the window start, empty when not declared or its anchor is empty |
| `deadlineBasis` | always when a rule is declared: one row per edge and term |

A basis row: `{edge: "opens"|"term", label, anchor, anchorDate, offset, date, decides}`. `date` is empty while the anchor is empty, which the case page renders as "waiting for <anchor>".

## Why not a second statutory term

A statutory term instance counts from one start and can be paused and extended. A window around a date the applicant gives, or the minimum of two counts, is neither. Folding it into the term engine would need a third start rule there; materialising the date on the case keeps the list, the countdown tile and `termSignalFrom` (which read `deadline`) working unchanged.
