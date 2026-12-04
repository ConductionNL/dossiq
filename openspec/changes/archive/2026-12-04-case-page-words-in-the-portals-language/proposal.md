# Case page words in the portal's language

## Why

After case-labels-in-the-portals-language, MijnOverheid (voorbeeld) in English still showed dossiq's own case page words in Dutch: "Uw taken bij deze zaak", "Bericht sturen", "Back to Mijn zaken" (seen live, 4 Dec 2026). They are block labels and the case list's name, written in Dutch in `PortalPages` and `CitizenCaseCollection`.

## What changes

`OverviewWords` gains five words (Your tasks for this case, Details of your case, Documents of your case, Write a message, My cases); `PortalPages` says the case page's block labels through them and `collectionsSpoken()` also speaks a collection's own label. Four new l10n keys (en, nl); "My cases" already existed. Dutch unchanged.
