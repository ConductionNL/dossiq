# Tasks

- [x] 1. `ReportingAudience::PROCESS_ANALYSIS_GROUPS` and `isInProcessAnalysisAudience()` (contract and guard
      `refuseOutsideProcessAnalysisAudience()`); `ProcessMiningController` and `ComplaintPatternsController` gate on it
      with the refusal sentence. Tests: `ReportingAudienceTest` (+2, drift test pins the list),
      `ProcessMiningControllerTest` (+2), `DashboardEndpointsControllerTest` (+1, card roles).
- [x] 2. The Procesanalyse page: the 18 cards declare `dossiq-coordinators`; banner `pm-refused` with the refusal
      sentence when `visible.pm-phase-days` is false; Download only when it is true. en/nl strings.
- [x] 3. `RoleActs`: `dossiq-coordinators` allows `read-process-analytics`.
- [x] 4. Spec: the report endpoint authorization requirement names the coordinators and the refusal sentence.
