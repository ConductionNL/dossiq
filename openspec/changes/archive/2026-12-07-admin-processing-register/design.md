# Design: admin-processing-register

## D1. Whose role

The FG role is OpenRegister's: its processing log and processing register answer the group named by its app config `processing_log_fg_group` (default `privacy-officer`) and admins. RolePermissions reads that same setting, so `fg` is held by exactly the people OpenRegister answers (plus beheerders, who hold every dossiq role permission as before). A dossiq-only `dossiq-fg` group would show the page to people OpenRegister then refuses. OpenRegister does not create its default group, so ProvisionAssignedGroups creates `privacy-officer` empty (AccessControlGroupsAreProvisionedTest: a gate on a group nothing creates denies every non-admin silently); an installation that configured another FG group keeps it, the empty default stays harmless.

## D2. What 'unclassified' means in dossiq

A case's processing is logged under the activity its case type names (`caseType.verwerkingsactiviteit`, the code SeedVerwerkingsactiviteiten upserts). A case type that names none leaves its cases' processing unclassified, so the row counts those case types and 'Classify' opens the case types list, where the field is set.

## D3. Catalogue state

The register can hold other apps' activities; the row keeps only the codes of lib/Settings/verwerkingsactiviteiten.json (the frontend's list is tested against that file). 'Confirmed' is OpenRegister's `published` status (the seed writes `concept`, the DPO publishes). The board's 'Beoordeeld op' date has no field in OpenRegister; the row shows when one of dossiq's activities last changed.

## D4. No data on the admin page

The admin section is a link only, as for the data breach register: the admin settings page does not widen who reads the register.
