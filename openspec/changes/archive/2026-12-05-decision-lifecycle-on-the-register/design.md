# Design: decision-lifecycle-on-the-register

## D-1 The declaration (schema `beschikking`, register.d/30-beschikking.json)

```json
"x-openregister-lifecycle": {
  "field": "currentStatus",
  "initial": "draft",
  "transitions": {
    "approve":          {"from": ["draft"], "to": "approved-mandate"},
    "approve-document": {"from": ["draft"], "to": "approved"},
    "return-to-draft":  {"from": ["approved-mandate", "approved"], "to": "draft"},
    "sign":             {"from": ["approved-mandate", "approved"], "to": "signed"},
    "send":             {"from": ["signed"], "to": "sent"},
    "confirm-receipt":  {"from": ["sent"], "to": "received-confirmation"},
    "archive":          {"from": ["sent", "received-confirmation"], "to": "archived"}
  },
  "states": {
    "signed":  {"fields": {"readOnly": [{"fields": CONTENT_FIELDS, "message": IMMUTABLE_MESSAGE}]}},
    "sent": ..., "received-confirmation": ..., "archived": ...
  }
}
```

The schema holds two kinds of row: the beschikking (`StateMachineService`) and the generic decision document (`DecisionDocumentLifecycle`, statuses draft, approved, signed, sent, archived). One schema has one lifecycle, so the declaration is the UNION of both tables. `approved` joins the `currentStatus` enum: the decision-document lifecycle already wrote it, and OpenRegister refuses a lifecycle state outside the enum.

The edges are exactly the union of `StateMachineService::TRANSITIONS` and `DecisionDocumentLifecycle::TRANSITIONS`; the frozen list is exactly `StateMachineServiceInterface::CONTENT_FIELDS` and the message `IMMUTABLE_MESSAGE`. A unit test reads the register file and compares both, so the two copies cannot drift while phase 1 keeps both.

## D-2 The stored state decides

`StateFieldRuleListener` reads `readOnly` from the state the object is IN when the edit is made, never from the payload: the same rule as `assertMutable` (REQ-BES-008 "the stored state decides"). Resubmitting a stored value is not a change, so a PATCH carrying the whole row back passes.

## D-3 No groups on the rule

An entry naming no groups applies to everyone, administrators included, as the freeze does today.

## D-4 Process events

The frozen list names content fields only. `dispatch`, `signing`, `signature`, `archive`, `announcementDate`, `objectionTermEndDate` and `currentStatus` itself are not on it, so dispatch, receipt confirmation, the bezwaar link and archive keep working after signing. A move out of `approved-mandate`/`approved` that also writes the number or the signature is judged under the stored, unfrozen state, so signing still stamps what it stamps.

## D-5 What phase 1 does not do

It changes no PHP behaviour. A refusal by OpenRegister answers with OpenRegister's code (`state-field-read-only`, or the lifecycle's transition refusal); the dossiq routes keep answering 409 because their own guard refuses first. Phase 2 moves the 409 mapping onto OpenRegister's refusal.

## D-6 Creates and imports

With `initial` declared, OpenRegister refuses a user create in any state but `draft` (`lifecycle-invalid-initial`). dossiq creates beschikkingen in `draft` only (`BeschikkingService::compose`, `DecisionDocumentLifecycle`); seeds, example sets and the configuration import run inside `SystemOperationContext` and keep their state (measured: the shipped `archived` seed imports).

## D-7 Found live: a full-row resubmit after signing is refused

Resubmitting the whole stored row with PUT on a signed beschikking is refused on a content field the store holds as absent and the read returns as null (`feeAmount`). dossiq's own listener refuses the same PUT today, so phase 1 changes nothing for a client; phase 2 must not make the frontend depend on it (save with PATCH of the changed fields, as it does).
