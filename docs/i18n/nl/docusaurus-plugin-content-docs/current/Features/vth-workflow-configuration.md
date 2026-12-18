# VTH-workflowconfiguratie

**Issue:** #85
**Branch:** `feature/85/vth-workflow-configuration`
**PR:** #98

## Overzicht

Richt de workflow-engine van Dossiq in voor VTH (Vergunningen, Toezicht, Handhaving). Voegt domeinspecifieke schema's, seed-data, ondersteuning voor de LHS-matrix en UI-panelen toe voor Nederlandse workflows rond omgevingsrechtelijke naleving.

## Architectuur

### Backend

**Nieuwe schema's** in `lib/Settings/dossiq_register.json`:
| Schema | Doel |
|--------|---------|
| `inspectieChecklist` | Checklist per inspectiefase, op basis van een sjabloon |
| `inspectieRapport` | Afgerond inspectierapport, gekoppeld aan een zaak |
| `handhavingsactie` | Record van een handhavingsactie (waarschuwing, dwangsom, bestuursdwang) |
| `adviesAanvraag` | Adviesaanvraag aan interne of externe adviseurs |

**Nieuwe configuratiesleutels** in `SettingsService`:
- `inspectie_checklist_schema`: UUID van het schema inspectieChecklist
- `inspectie_rapport_schema`: UUID van het schema inspectieRapport
- `handhavingsactie_schema`: UUID van het schema handhavingsactie
- `advies_aanvraag_schema`: UUID van het schema adviesAanvraag
- `lhsMatrix`: JSON-string van de 4×4-matrix van de Landelijke Handhavingsstrategie

**Seed-data:**
- `lib/Settings/packages/vth/`: het VTH-pakket. Zes zaaktypen met hun statussen, rollen, velden en documenttypen, vier gepubliceerde flows, zes conceptflows en drie inspectiechecklists. De pakketinstaller schrijft het bij elke installatie en upgrade. Geen enkele zaak gebruikt een conceptflow totdat een beheerder die afmaakt en publiceert in de flow-editor.

### LHS-matrix

De Landelijke Handhavingsstrategie (LHS) geeft een standaard 4×4-matrix voor de handhavingsreactie, op basis van impact (A–D) en gedrag (1–4). Elke gemeente kan de matrix aanpassen. Hij wordt als JSON-string in de app-configuratie opgeslagen.

### Frontend (Vue)

- **Pinia-stores:** `inspection.js`, `enforcement.js`, `advice.js`
- **Panelen in de zaakdetails:** `InspectionPanel`, `EnforcementPanel`, `AdvicePanel`
- **Handhavingswizard:** 3 stappen: LHS-classificatie → keuze van de interventie → vooraankondiging
- **Beheercomponenten:** `ChecklistAdmin` (checklists met versies, te ordenen met slepen en neerzetten), `LhsMatrixAdmin` (bewerkbaar 4×4-raster), `VthTemplateLibrary`

## Testen

De unittests staan in:
- `tests/Unit/Service/VthSettingsServiceTest.php`: VTH-configuratiesleutels in getSettings(), updateSettings() slaat VTH-sleutels op, lhsMatrix is leesbaar, kernsleutels worden niet overschreven
- `tests/Unit/Settings/VthSchemaTest.php`: alle 4 VTH-schema's zijn geregistreerd
- `tests/Unit/Settings/PackageDraftFlowsTest.php`: geen enkele zaak volgt een conceptflow van een pakket
