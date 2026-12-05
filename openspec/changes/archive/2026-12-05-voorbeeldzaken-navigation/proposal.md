# The ministry's navigation from the voorbeeldzaken example set

## Why
Board `rijkshuisstijl/Sidebar` draws Dossiq's navigation for the Ministerie van Voorbeeldzaken:
Dashboard and Mijn werk, a caption Beleid en wetgeving over Dossiers, Nota's, Kamervragen and Taken,
Relaties with Organisaties and Personen, and Hulp en werkwijzen. The ministry demo (4 Dec 07:56
measurement) still showed the simple profile: Werkvoorraad, Zaken, Alle zaken, Werkbord, Objecten,
Contacten.

## What changes
- `lib/Settings/example-sets/voorbeeldzaken.json` gains `appConfig.menu_overlay` (configuration only,
  the same mechanism the kvk and frankendesk sets use): captions and labels renamed, two saved views
  over the case types beleidsnota and kamervragen with their menu entries, Kamervragen with an
  attention count, Werkvoorraad, Werkbord and Objecten removed.
- No code changes.
