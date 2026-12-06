# Design: document-clearance-declared-on-the-schema

## D-1. App config stays the administrator's surface

The clearance map is something a tenant sets, and dossiq's settings page already sets it. Moving the editing to
OpenRegister's schema editor would make an administrator edit a JSON block on a shipped schema. The repair step copies
the app config into the block, so the two cannot disagree after an upgrade. A settings save copies it at once too.

## D-2. Declare first, delete later

Declaring the block while the guard still runs is safe only together with the repair step (2.1): with the tenant's
map in the block, the two rules give the same answer (same levels, same map, same default, administrators at the top).
Without it, OpenRegister would apply the shipped `default` to everyone on dossiq's own caller reads (the dossier list
and the single read are already caller reads), and a mapped group would lose its documents. So 1.1 and 2.1 land in
one PR. The block adds enforcement on OpenRegister's own API, where there is none
today. The guard is deleted path by path once each path reads as the caller, and each deletion is checked against the
same fixture.

## D-3. Fail direction is unchanged

The guard ranks an unknown label at the most restrictive level and an unmapped user at the default. OpenRegister's
comparator does the same (its design D-3), so no document changes visibility when the comparison moves.
