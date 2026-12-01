## ADDED Requirements

### Requirement: Dossiq ships an organisation onboarding package

Dossiq MUST ship an on-request package `organisatie-onboarding` whose case type runs request, intake, set-up,
delivery and acceptance, shows step progress, and declares its header buttons as configuration.

#### Scenario: The intake is completed from the header

- GIVEN a case of type `organisatie-onboarding` in status In behandeling (phase Intake)
- WHEN the handler clicks "Intake afronden"
- THEN the case moves to In uitvoering (phase Inrichten tenant)

#### Scenario: Aborting asks for a reason

- WHEN the handler clicks "Afbreken"
- THEN a dialog asks why the onboarding stops, and the case moves to Beëindigd
