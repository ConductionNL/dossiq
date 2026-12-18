# Case labels in the portal's language

## Why

After case-words-in-the-portals-language, MijnOverheid (voorbeeld) in English still labelled the case's details in Dutch: Zaaknummer, Onderwerp, Toelichting op de status, Gestart op, Uiterlijk klaar op, … (seen live, 4 Dec 2026). The page labels and menu groups already speak the portal's language through `OverviewWords`; the collection's column and detail labels did not.

## What changes

`OverviewWords` gains the fifteen column and detail labels (English key, Dutch as written) and `collectionsSpoken()`, which reads every `columns[].label` and `fieldConfigs.*.label` of the citizen collections in the language of the contribution call. A label that is not one of the words stays as written. Eight new keys in `l10n/source/{en,nl}.json`.
