# The case page reads in the portal's language

## Why

helper-portaliq-2's 09:10Z NOTE (seen live on MijnOverheid (voorbeeld) in English): the case
page still showed dossiq's Dutch words: the detail block's field labels (Zaaknummer, Onderwerp,
Toelichting op de status, Gestart op ...), 'Uw taken bij deze zaak', 'Back to Mijn zaken' (the
collection label) and the turn tag.

## What changes

- `OverviewWords` knows these words (English key, Dutch as written) and translates a whole
  collection: label, columns, `fieldConfigs` labels and value words.
- The citizen and supplier case collections are translated before they reach portaliq; the case
  page's `tasks`, `detail` and `documents` blocks (and the permit page's `detail`) ask their label.
- en and nl catalogues carry the new keys; Dutch output is unchanged.

Not in this change: the status descriptions (case type configuration, `publicDescription` in
Dutch only) and the timeline entries.
