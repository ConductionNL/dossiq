# ai-oversight-log delta

## MODIFIED Requirements

### Requirement: Oversight surface

The AI oversight list of audit entries and its detail page live in hermiq. The dossiq manifest SHALL carry one Settings entry, `AiOversightLink` ("AI oversight"), that links to `/apps/hermiq/ai-oversight` and is shown only while hermiq is installed (`visibleIf: {appInstalled: hermiq}`). The dossiq manifest SHALL declare no AI oversight page of its own.

#### Scenario: Oversight page lists AI activity

- **GIVEN** hermiq is installed
- **WHEN** an authorized user opens Settings
- **THEN** an "AI oversight" entry is listed and opens `/apps/hermiq/ai-oversight`
- **AND** dossiq declares no `/settings/ai-oversight` page of its own

#### Scenario: No hermiq, no entry

- **GIVEN** an instance without hermiq
- **WHEN** the Settings page is read
- **THEN** the "AI oversight" entry is hidden
