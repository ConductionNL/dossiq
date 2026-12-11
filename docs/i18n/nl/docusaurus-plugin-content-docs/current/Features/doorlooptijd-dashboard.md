# Doorlooptijddashboard (analyse van doorlooptijden)

**Issue:** #89
**Branch:** `feature/89/doorlooptijd-dashboard`

## Overzicht

Voegt een aparte analyseweergave voor de doorlooptijd toe aan het dashboard van Dossiq. Zaakmanagers en teamleiders volgen daarmee de naleving van de SLA, vinden knelpunten in de afhandeling en zien trends in de naleving. Nederlandse regels (Awb, Woo) leggen strikte beslistermijnen op. Daarom is deze weergave onmisbaar om zaken op tijd bij te sturen.

## Functies

- **Widget met SLA-nalevingspercentage**: percentage zaken dat binnen de `processingDeadline` is afgerond, uitgesplitst per zaaktype
- **Grafiek met de verdeling van doorlooptijden**: histogram van werkelijke tegenover toegestane behandeldagen per zaaktype
- **Trendlijn**: maandelijks SLA-nalevingspercentage over de laatste 12 maanden (ApexCharts)
- **Paneel met risicozaken**: open zaken waarvan de resterende tijd minder is dan 25% van de toegestane doorlooptijd
- **Tabel met gemiddelde doorlooptijd**: prestaties per zaaktype, vergeleken met het SLA-doel
- **KPI-kaart op het dashboard**: samenvattende kaart met de SLA-naleving in de KPI-rij van het hoofddashboard

## Gegevensbronnen

Alle gegevens komen uit bestaande zaakvelden, er zijn geen schemawijzigingen nodig:
- `case.startDate`, `case.endDate`, `case.deadline`, `case.plannedEndDate`, `case.status`, `case.caseType`
- `caseType.processingDeadline`
- `statusType.isFinal`

## Standaarden

- Naleving van beslistermijnen uit de Awb (Algemene wet bestuursrecht)
- Antwoordtermijn van 4 weken uit de Woo (Wet open overheid)
- Velden `einddatum` en `uiterlijkeEinddatumAfdoening` van de ZGW Zaken API
