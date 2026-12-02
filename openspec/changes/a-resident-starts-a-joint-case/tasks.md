# Tasks: a-resident-starts-a-joint-case

- [ ] **T01**: Register: `caseType.portalJointFiling` (`label`, `summary`, `nameLabel`); refuse it on a case type without a `co_initiator` role type; PHPUnit for both
- [ ] **T02**: `CitizenManifest`: one create action per declaring case type with `namedResident` over `coApplicantBsn`, `coApplicantSubject` and `coApplicantName`; update the manifest goldens; PHPUnit that no action is offered when no case type declares it and that `coApplicantSubject` is never a client field
- [ ] **T03**: Example set: declare it on a case type with a "Mede-aanvrager" role type
- [ ] **T04**: Spec delta in `openspec/specs/portal-contribution/spec.md` with scenarios and `@e2e` lines; Dutch and English strings
- [ ] **T05**: Live check with two DigiD dev sessions (portaliq `capability-rows-said-and-planned` T05): the applicant files naming the partner, the partner signs in with their own DigiD and finds the case under "Gedeelde zaken"
