---
kind: code
depends_on: []
---

# Proposal: admin-processing-register

The board DqAdminAdvanced draws a 'Verwerkingen (FG)' card: the overview for the data protection officer (functionaris gegevensbescherming), limited to dossiq's registers, with three rows (Onderdeel / Stand): the processing catalogue (how far it is reviewed, 'Openen in OpenRegister'), the processing not yet classified ('3 te classificeren', 'Classificeren') and the subject access request per person ('Export door het platform, met doel en grondslag per regel', 'Inzageverzoek exporteren'), with the note that OpenRegister makes and logs the export. Whoever lacks the FG role gets no access. The live pass (live-dossiq-3, 7 Dec 2026, APP RED (2)) found no such card.

Decided (FINISH-ORDER DECISIONS 2026-12-07T05:35:51Z, coordinator under Ruben's delegation, option (a)): 'Verwerkingen (FG)' follows the same pattern as the data breach register (admin-privacy-breaches): an in-app page under its own role, a link from the admin Advanced tab.

## Why

The processing register (AVG art. 30) and the processing log are OpenRegister's (`/api/avg/processing-activities`, `/api/avg/verwerkingen`); dossiq contributes its catalogue (SeedVerwerkingsactiviteiten) and pairs each case type with an activity (`caseType.verwerkingsactiviteit`). OpenRegister admits its FG group (`processing_log_fg_group`, default `privacy-officer`) and admins; dossiq had no permission for that role, so nothing could show the card to the DPO only. The Nextcloud admin settings page opens to administrators only.

## What changes

1. **Role permission** `fg`: held by members of OpenRegister's configured FG group, by admins and by beheerders (RolePermissions, `role_permissions` initial state, `ROLE_PERMISSIONS` in the frontend). The role is OpenRegister's, so the page and the data agree on who reads them. OpenRegister creates no FG group, so dossiq provisions its default `privacy-officer` empty with its other role groups (a gate on a missing group denies everybody silently), and the roles table names its act.
2. **Page** `/settings/processing-register` (ProcessingRegister, custom, `permission: fg`, menu in the settings section): the board's three rows. Catalogue: dossiq's activities in OpenRegister's register, how many the DPO confirmed (status published) and when one last changed, opening OpenRegister's AVG page. Unclassified: the case types that name no processing activity, 'Classify' opening the case types. Subject access: OpenRegister's export, opening its AVG page. A refusal by OpenRegister shows no access.
3. **Admin Advanced tab**: a section 'Processing (DPO)' with one line and a link to the page.

## Out of scope

- The board amendment (the card drawn on the in-app page, the admin tab drawing the link) is design-system work, queued for a design lane, as for admin-privacy-breaches.
- A dossiq-scoped export endpoint: the export stays OpenRegister's, as the board says.
