# Tasks: portal-case-page-status-button

- [x] **T01**: `StatusActionKeys` and `CaseTypeStatusActionKeysListener`: on every create and update of a case type, add the status uuid key for each `portalStatusActions` key that names a status by role or name; PHPUnit `StatusActionKeysTest`, `CaseTypeStatusActionKeysListenerTest`
- [x] **T02**: `vragenAanU` projects `kind` and declares `dueField: hersteltermijn`; goldens regenerated; PHPUnit `PortalContributionProviderTest`
- [x] **T03**: The case page's tasks block below the steps, labelled "Uw taken bij deze zaak"; PHPUnit `PortalCasePageTest`, `PortalContributionProviderTest`
- [x] **T04**: Zuiddrecht fragment `70-omgevingsvergunning-status-actions.json`: the omgevingsvergunning's button at `in-progress`; PHPUnit `ZuiddrechtOmgevingsvergunningStatusActionsTest` runs the shipped statuses through the keying
