# Design

- **Where the config lives.** The example set's `appConfig` writes `menu_overlay` on install, as kvk.json does. The
  frankendesk seed (frankendesk repo, snapshot/seed.sh) also writes `menu_overlay` after the install; its line has to
  go once this set is installed, or it overwrites this value. Lane FD owns that repo and is told by a NOTE.
- **Menu.** Kept identical to the seed's overlay (My cases, case types in the main section at 29, organisations 81,
  contacts 83, no Objects) so the Sidebar board does not move; only My cases gains `route: Cases` and the view query.
- **Labels.** English source strings Dossiq translates (the instance default is English; the board user reads Dutch).
- **Step and Status.** Dossiq's status is the case's step. Step shows its name as text; Status shows the same status
  as the coloured badge. The board's derived state words (Termijn vandaag, Wacht op organisatie) have no field yet.
- **Not built.** The board's segmented control (Mijn zaken | Team werkplekken | Alles) and the filter row
  (Zaaktype, Status, Sortering dropdowns) have no CnIndexPage option that draws them as drawn; left for a follow-up.
