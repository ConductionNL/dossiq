# Design: transition-writes-an-object

## Shape

```json
{"type": "writeObject", "register": "dossiq", "schema": "kvkCompany", "operation": "upsert",
 "match": {"kvkNumber": "{{answers.kvkNummer}}"},
 "fields": {"kvkNumber": "{{answers.kvkNummer}}", "tradeName": "{{answers.handelsnaam}}"}}
```

## Flow

SideEffectDispatcher runs `dossiq.writeObject` (DossiqTxWriteObjectNode, a thin wrapper like every other transition
node) with the case as its item. WriteObjectHandler:

1. resolves OpenRegister's FlowNodeRegistry by class name (Dossiq has no hard dependency on OpenRegister);
2. drops `type` from the config and keeps the rest as the object-write config;
3. builds the item `case + {answers: {name: value}}`;
4. runs `openregister.object-write` with `runAs` and `triggeredBy` set to the transition's `userId` when empty;
5. returns a failed ActionResult with the node's message when anything throws.

The object-write node keeps all of its own guards (match must resolve, ambiguous match refused, delete guards,
rights). Dossiq adds no second template language: whole-value `{{answers.x}}` keeps the value's type, so a list answer
stays a list.

## Why not an OpenRegister flow on the case's object event

It would also work, but the case's answers are still the `properties` list there, and the write belongs to the
transition that registers the business (its label, its actor, its action row in the status record).
