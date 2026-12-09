# Uitbreiding van de workflow-engine

**Issue:** #84
**Branch:** `feature/84/workflow-engine-enhancement`
**PR:** #93

## Overzicht

Voegt een visuele workflowbouwer zonder code toe. Beheerders leggen daarmee per zaaktype processtappen, statusovergangen, voorwaarden (guards) en automatische acties vast. Zaakbehandelaars zien de beschikbare overgangen in de detailweergave van de zaak, gefilterd op rol en op de uitkomst van de voorwaarden.

## Architectuur

### Backend

- **Schema:** `workflowTemplate` toegevoegd aan `lib/Settings/dossiq_register.json`
  - Velden: `title`, `description`, `caseTypeId`, `version`, `isActive`, `isDraft`, `steps` (JSON-array), `transitions` (JSON-array), `guards` (JSON-array), `automaticActions` (JSON-array)

### Frontend

- **Pinia-store:** `src/store/modules/workflow.js`
  - Aanmaken, lezen, wijzigen en verwijderen van workflowTemplate-objecten via OpenRegister
  - Evaluatie van voorwaarden (4 typen: role-check, field-value, date-range, expression)
  - Versiebeheer (concept → publiceren)
  - Importeren en exporteren als JSON
  - Uitvoeren van automatische acties (e-mail via n8n, taak aanmaken, webhooks, veld bijwerken, melding, subzaak)

- **Visuele editor:** `src/views/settings/WorkflowEditor.vue`
  - SVG-canvas met versleepbare statusknooppunten
  - Verbindingspunten voor overgangen
  - Verschuiven en zoomen via CSS-transform

- **Configuratiepanelen:**
  - `StepConfigPanel.vue`: editor voor checklists, configuratie van voorwaarden
  - `TransitionConfigPanel.vue`: configuratie van acties per overgang

- **Integratie in de zaakdetails:** `WorkflowTransitions.vue`: toont de beschikbare overgangen, gefilterd op rol en voorwaarden

## Voorwaarden

| Type | Omschrijving |
|------|-------------|
| `role-check` | Alleen gebruikers met de opgegeven rol kunnen de overgang uitvoeren |
| `field-value` | De overgang is alleen beschikbaar als een veld van de zaak een bepaalde waarde heeft |
| `date-range` | De overgang is beschikbaar binnen een periode |
| `expression` | Eigen JS-expressie, geëvalueerd op de gegevens van de zaak |

## Automatische acties (per overgang)

| Type | Omschrijving |
|------|-------------|
| `send-email` | Start een n8n-webhook met de gegevens voor een e-mail |
| `create-task` | Maak automatisch een taak aan, toegewezen aan een rol |
| `webhook` | Roep een externe webhook-URL aan |
| `update-field` | Werk de waarde van een veld van de zaak bij |
| `send-notification` | Stuur een Nextcloud-melding |
| `create-subcase` | Maak een gekoppelde subzaak van een bepaald type aan |

## Testen

Unittests staan in `tests/Unit/Settings/WorkflowEngineSchemaTest.php`. Ze controleren:
- dat `dossiq_register.json` geldige JSON is en de OpenAPI-structuur volgt
- dat het schema `workflowTemplate` is geregistreerd met de verplichte eigenschappen (`steps`, `transitions`)
- dat alle kernschema's voor zaakgericht werken na de migratie nog aanwezig zijn
