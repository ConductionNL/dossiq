# Proposal: transition-writes-an-object

## Why

KVK movie step 3f (Ruben, 2 Dec 2026): when the clerk finishes a registration case, the business must be in the
organisation register, so she can open it and give it a portal account (step 4). Today a transition's
`automaticActions` reach only `dossiq.*` nodes (SideEffectDispatcher prefixes `dossiq.`), so a case type cannot write an
object in another register. OpenRegister's `openregister.object-write` node can, but it reads dotted `{{paths}}` from
the item, and a case keeps its answers as a `properties` list of `{name, value}` entries that a dotted path cannot
address by name.

## What changes

- A generic transition action `writeObject` (flow node `dossiq.writeObject`). Its config is OpenRegister's object-write
  config (`register`, `schema`, `operation`, `match`, `fields`, `onMissing`, ...). Dossiq hands the node the case with
  one extra key, `answers`: the case's `properties` list as a map from name to value. So `{{answers.kvkNummer}}`
  addresses the answer named `kvkNummer`, and `{{title}}` or `{{identifier}}` any top-level case field.
- The write runs as the user who made the move (`runAs` = the transition's actor), with their rights.
- A failed write is a failed action row, like every other action: it does not abort the other actions and does not
  roll back the status move.
- Configuration (not code): the five `handelsregister-inschrijving` case types upsert the `dossiq/kvkCompany` object
  matched by `kvkNumber` on their "Inschrijven" transition (kvkNumber, tradeName, legalForm, registeredOn).

## Out of scope

- Mapping list answers onto object lists of another shape (trade names and SBI codes to `activityCodes` objects).
- A case type editor form for the action; it is declared in the package JSON.
