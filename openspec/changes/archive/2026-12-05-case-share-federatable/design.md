# Design: case-share-federatable

## D-1. Declare the snapshot, never the case
The federated share already shares a field-scoped snapshot instead of the live case (federated-case-collaboration).
Declaring only the snapshot schema makes OpenRegister enforce that too: a share of the case itself is refused there.

## D-2. Name the payload
`data` is OpenRegister's default, but a default can move. The snapshot's document references are data; its files and
timeline (none today) must not cross, so the call says so.
