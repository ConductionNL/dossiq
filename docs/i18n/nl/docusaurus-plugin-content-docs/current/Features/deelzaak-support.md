# Ondersteuning voor deelzaken (hiërarchie van deelzaken)

**Issue:** #83
**Branch:** `feature/83/deelzaak-support`

## Overzicht

Voegt hiërarchische zaken (deelzaken) toe. Vanuit een hoofdzaak kun je deelzaken starten, zodat afdelingen parallel kunnen werken. Een hoofdzaak Omgevingsvergunning kan bijvoorbeeld aparte deelzaken starten voor de bouwtoets, de milieueffecten en de brandveiligheid, elk met een eigen levenscyclus, behandelaars en termijnen.

## Mogelijkheden

- Deelzaak aanmaken vanuit de detailweergave van de hoofdzaak, met controle op de beperkingen van het zaaktype (lijst `subCaseTypes`)
- Sectie met deelzaken op de hoofdzaak, met titel, status, behandelaar en termijn
- Voortgangsindicator voor deelzaken ("X/Y afgerond") in de kop van de sectie
- Kruimelpad naar de hoofdzaak in de detailweergave van een deelzaak
- Badge met het aantal deelzaken in de zakenlijst bij hoofdzaken
- Geen nesting: deelzaken kunnen zelf geen deelzaken starten (maar één niveau)
- Bescherming bij verwijderen: waarschuwt dat deelzaken worden losgekoppeld en maakt `parentCase` leeg op de deelzaken voordat de hoofdzaak wordt verwijderd
- De zaakstore is uitgebreid met filteren op `parentCase` en het laden van bomen met deelzaken

## Koppeling met ZGW

Komt in beide richtingen overeen met de ZGW-velden `hoofdzaak` / `deelzaken` in de Zaken API (conform ZRC-013).

## Validatie

- Je kunt geen deelzaak aanmaken als de hoofdzaak gesloten is
- Het zaaktype van de deelzaak moet in de lijst `subCaseTypes` van het zaaktype van de hoofdzaak staan
- Maximale nestingdiepte: 1 niveau (deelzaken kunnen geen deelzaken hebben)
