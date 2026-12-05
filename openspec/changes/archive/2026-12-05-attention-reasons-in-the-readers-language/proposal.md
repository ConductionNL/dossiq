# The reasons a case needs attention are translated

## Why
The case page's Status card shows why the system flagged a case ("Overzicht: ..."). The three reasons
`CaseAttentionConditionService` writes (`advice-overdue`, `waiting-on-applicant`, `term-exceeded`) are hard-coded
English, so a Dutch reader sees "The date this case had to be decided by has passed." under a Dutch heading. Board
`rijkshuisstijl/DqNota` and every Dutch demo show this.

## What changes
- The three reasons go through the app's `IL10N` (`t()`, and `n()` for the advice-request count), so the reason is
  stored in the language of whoever saved the case: on a seeded or system save that is the instance's default language.
- `l10n/nl.json` carries the Dutch reasons.

## Not in scope
Re-translating a reason already stored on a case: it is re-evaluated on the case's next save.
