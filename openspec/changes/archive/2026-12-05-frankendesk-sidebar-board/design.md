# Design
- Labels are English source strings; Dossiq translates menu labels and default view names, so a Dutch reader sees
  the board's words. "Team workload" and "Waiting on the organisation" already exist with other Dutch
  ("Werkverdeling van het team", "Wacht op organisatie"), so the board's words get their own keys.
- The onboarding view filters on the case type by the id the organisatie-onboarding package ships
  (20a2df1a-202e-5e1f-a716-16fcb279025f, a name-based UUID, the same on every install), plus the deadline between
  `@monthStart` and `@monthEnd` (nextcloud-vue filter tokens).
- The counts are written in the overlay instead of changing the merge: a merge that kept `count` would add counts
  to other sets' overlays too, which is a visual change outside La Frankendesk. The counts use the plain counter
  (no `counterVariant: attention`): the board draws a grey pill.
- The board's Instellingen entry is nextcloud-vue's settings foldout; its label is `nav.settingsLabel`.

## Decisions to confirm
- Onboardings deze maand = onboarding cases whose deadline falls in this month (the board names no filter).
