# Design: case-platform-sharing

## D-1. Only cases
The case is the record a handler hands to a colleague; its documents, tasks and decisions are reached through it.
Opting them in as well would let a part of a case be shared apart from the case. The default (out) holds for every
other schema, including `caseFederatedShare`, which crosses instances through its own `federatable` declaration.

## D-2. No surface of dossiq's own
OpenRegister's gate sits on Nextcloud's own share creation (D-1 there: no second share provider), so dossiq adds no
dialog or endpoint; its existing share panel keeps writing through OpenRegister's object share model.
