# Workflow voor bezwaar en beroep

**Issue:** #86
**Branch:** `feature/86/bezwaar-beroep-workflow`
**PR:** #97

## Overzicht

Bouwt workflows voor bezwaar en beroep volgens de Algemene wet bestuursrecht (Awb), voor zaakgericht werken bij Nederlandse gemeenten. Bevat vooraf ingerichte zaaktypen met alle benodigde statustypen, roltypen en workflowsjablonen.

## Architectuur

### Backend

De zaaktypen worden geleverd als zaakdefinitiepakket `lib/Settings/packages/bezwaar-beroep/` (hydra ADR-118). Het pakket bevat beide zaaktypen, hun status- en roltypen en per zaaktype één flow. Elke rij heeft een vast id, zodat een tweede installatie haar eigen rijen herkent.

Het pakket heeft `install: on-request`: geen enkele upgrade schrijft het weg. Een beheerder installeert het met `occ dossiq:package:install bezwaar-beroep`, of via de setupactie `POST /api/setup/action/seed`. De pakketinstaller schrijft alle rijen of geen enkele, en legt elke rij vast in het grootboek van de meegeleverde set.

Het pakket is eenmalig omgezet vanuit de oude seed met `scripts/packages/seed-to-package.py`. Dat script heeft statusnamen omgezet naar vaste status-id's. De seederklassen die dit vroeger tijdens het draaien deden, zijn verwijderd.

### Frontend (Vue)

- Pinia-store: `src/store/modules/bezwaar.js`
- Componenten voor de zaakdetails: `BezwaarIntakeForm`, `BezwaarTimeline`, `BezwaarDecisionForm`, `HearingPanel`, `AdvisoryReportPanel`, `DeadlineIndicator`
- Doorzetten naar beroep: `BeroepEscalationPanel`, `CourtProceedingsPanel`

## Awb-tijdlijn

| Fase | Statustypen | Belangrijkste termijnen |
|-------|-------------|---------------|
| Ontvangst | `ontvangen` | Ontvangstbevestiging binnen 14 dagen |
| In behandeling | `in-behandeling` | Standaard 6 weken, verlengd 12 weken |
| Hoorzitting | `hoorzitting-gepland`, `hoorzitting-gehouden` | Datum uit de zaak |
| Beslissing | `beslissing-concept`, `beslissing-genomen` | Binnen de termijn |
| Beroep | `beroep-ingediend`, `bij-rechtbank` | Beroepstermijn van 6 weken |

## Testen

- `tests/integration/packages/bezwaar-beroep.postman_collection.json`: de packages-workflow installeert het pakket op een schone instantie en leest de zaaktypen, statussen, rollen, flows en grootboekrijen terug.
- `tests/e2e/packages/bezwaar-beroep.spec.ts`: een beheerder installeert het pakket via de setupactie en vindt beide zaaktypen terug in de lijst met zaaktypen.
