# The advisory bodies on the Advanced tab

## Why

The pixel pass of 7 Dec 2026 (live-dossiq-3, dossiq admin settings) found that board DqAdminAdvanced draws an
'Adviesinstanties' card that dossiq does not have: the departments and outside bodies an advice request can go to,
each an `advisoryBody` object in OpenRegister, with a search on name or specialisation, 'Adviesinstantie toevoegen'
and 'Bewerken' per row. The schema exists (`advisoryBody`: name, type internal/external, defaultGroup, email,
specializations, active) and the VTH advice card already lists the active ones, but nothing in dossiq lets an
administrator keep the list; today it can only be edited in OpenRegister.

## What changes

- The Advanced tab gains the card 'Advisory bodies' ('Adviesinstanties') between 'Mandate matrix: administration'
  and 'Archiving', in the board's order.
- The card reads every `advisoryBody`, active or not, and shows five at a time in a table: Name, Kind (internal
  department / external organisation), Contact group, E-mail address, Specialisations, Edit. The footer says how many
  of how many and how an outside body without a Nextcloud account receives its request (the board's sentence).
- A search on name or specialisation puts the bodies whose specialisation matches on top, then the ones whose name
  matches, and leaves every body in the list, so all stay to choose (the board's note).
- 'Add advisory body' and 'Edit' open one form (name, kind, contact group, e-mail address, specialisations separated
  by commas, active) that saves the object in OpenRegister (POST, or PUT on its id). A body without a name, or with an
  address that is not one, cannot be saved; a refusal from OpenRegister is shown in the form.
- New requirement in `admin-settings`.

## Impact

Frontend only: `src/views/settings/components/AdvisoryBodiesTable.vue`, `src/views/settings/advisoryBodies.js`,
`src/views/settings/AdminRoot.vue`, the en/nl catalogues. No schema change, no new endpoint; writes go through
OpenRegister's object API with the administrator's own rights.

Not in this change: the other three cards of DqAdminAdvanced that dossiq lacks ('Privacy: datalekken', 'Verwerkingen
(FG)', 'Rolset van de gemeente'); and DqSettingsGeneral 'Tekst per melding', which waits on a decision about how an
instance-wide resident text relates to the case type's own templates (COORDINATOR-QUEUE.md, 7 Dec 2026).
