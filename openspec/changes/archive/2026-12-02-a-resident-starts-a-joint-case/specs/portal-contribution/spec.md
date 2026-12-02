# portal-contribution Delta: a-resident-starts-a-joint-case

**Status**: draft
**Scope**: dossiq caseType schema (`portalJointFiling`), the case type save guard, the citizen manifest's create actions, the Zuiddrecht example set.

## ADDED Requirements

### Requirement: A case type declares a joint filing only with a co-applicant role type (REQ-PORTAL-033)

A case type MAY declare `portalJointFiling` with `label` (required for the start point to be offered), `summary` and `nameLabel`. An update of a case type that declares it MUST be refused with a 422 carrying code `caseType.portalJointFilingWithoutCoApplicantRole` when no role type of generic role `co_initiator` would seat the co-applicant: neither the case type's own nor the instance-wide one, the same choice the seat makes (REQ-PORTAL-032). A new case type MUST NOT be judged on its create, because in an import its role types are stored after it; its next update is judged.

#### Scenario: a joint filing without a co-applicant role type is refused

- GIVEN case type "Omgevingsvergunning regulier" whose only role type is "Belanghebbende" (generic role `stakeholder`) and no instance-wide `co_initiator` role type
- WHEN an editor saves it with `portalJointFiling` label "Samen een vergunning aanvragen"
- THEN the save is refused with code `caseType.portalJointFilingWithoutCoApplicantRole` and a sentence that names the `co_initiator` role type
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testAJointFilingWithoutACoApplicantRoleTypeIsRefused`

#### Scenario: the case type's own or the instance-wide co-applicant role type lets it through

- GIVEN the same case type with role type "Mede-aanvrager" (generic role `co_initiator`), or an instance-wide one without a case type
- WHEN the editor saves it with that `portalJointFiling`
- THEN the save is stored
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testTheCaseTypesOwnCoApplicantRoleTypeLetsItThrough` and `::testTheInstanceWideCoApplicantRoleTypeLetsItThrough`

#### Scenario: another case type's co-applicant role type does not count

- GIVEN a `co_initiator` role type that belongs to another case type
- WHEN the regulier case type is saved with `portalJointFiling`
- THEN the save is refused
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testAnotherCaseTypesCoApplicantRoleTypeDoesNotCount`

#### Scenario: a new case type in an import is not judged

- GIVEN an example set that creates a case type declaring `portalJointFiling` before its role types
- WHEN the case type is created
- THEN the create is stored, and the set declares the joint filing on a change after the role type
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testANewCaseTypeIsNotJudged`

### Requirement: A resident starts a joint case naming the co-applicant (REQ-PORTAL-034)

The citizen contribution MUST offer one create action per current case type that declares `portalJointFiling` with a label (not a draft, not superseded; one per identifier), and none when no case type declares it. The action MUST be built like the resident's other filings that open a case (audiences `citizen` and `client`, register `dossiq`, schema `case`, `scopeField` `portalSubject`), at `minTrust` `substantial`, with the case type stamped in `defaults` and the declared `label` and `summary`. It MUST declare portaliq's `namedResident` step (portaliq REQ-RSP-017) with `bsnField` `coApplicantBsn`, `subjectField` `coApplicantSubject` and `nameField` `coApplicantName`, list `coApplicantBsn` and `coApplicantName` as client fields with `coApplicantBsn` required, and label the name field with `nameLabel` ("Naam van de mede-aanvrager" when empty). `coApplicantSubject` MUST NOT be a client field: only portaliq's server writes it. `coApplicantBsn` is a form field only; portaliq removes it from the body before the write and the case schema has no property for it, so Dossiq never receives the number. The action id is `startJointCase` followed by the case type's identifier in camel case, or its id when it has no identifier.

#### Scenario: no case type declares it

- GIVEN no case type declares `portalJointFiling`
- WHEN portaliq reads Dossiq's citizen contribution
- THEN no action declares `namedResident` and no action id starts with `startJointCase`
- @e2e exclude covered by PHPUnit `JointFilingActionTest::testNoActionIsOfferedWhenNoCaseTypeDeclaresIt`

#### Scenario: the regulier case type offers "Samen een vergunning aanvragen"

- GIVEN the current regulier case type (identifier `omgevingsvergunning-regulier`) declares `portalJointFiling` label "Samen een vergunning aanvragen", and its superseded and draft versions declare it too
- WHEN portaliq reads Dossiq's citizen contribution
- THEN it carries one create action `startJointCaseOmgevingsvergunningRegulier` at trust `substantial`, with `defaults.caseType` the current version, and `namedResident` over `coApplicantBsn`, `coApplicantSubject` and `coApplicantName`
- @e2e exclude covered by PHPUnit `JointFilingActionTest::testADeclaringCaseTypeOffersOneJointCreate` and `JointFilingDeclarationsTest::testTheCurrentDeclaringCaseTypeIsOfferedOnce`; the live filing is task T05

#### Scenario: the co-applicant's subject is never a client field

- GIVEN that action
- WHEN its fields are read
- THEN `fields` is `title`, `description`, `attachments`, `coApplicantBsn`, `coApplicantName` and neither `fields`, `requiredFields` nor `fieldConfigs` names `coApplicantSubject`
- @e2e exclude covered by PHPUnit `JointFilingActionTest::testTheCoApplicantSubjectIsNeverAClientField`

#### Scenario: the partner finds the joint case under Gedeelde zaken

- GIVEN Anna files "Samen een vergunning aanvragen" naming Bram's citizen service number and name "Bram de Vries"
- WHEN Bram signs in with his own DigiD
- THEN the case is listed under "Gedeelde zaken" for Bram and under "Mijn zaken" for Anna
- @e2e exclude needs two DigiD dev sessions; the live check is task T05 (portaliq `capability-rows-said-and-planned` T05)

#### Scenario: the Zuiddrecht example set declares it on the regulier case type

- GIVEN the Zuiddrecht example set
- WHEN it is imported
- THEN the current regulier case type has role type "Mede-aanvrager" (generic role `co_initiator`) and declares `portalJointFiling` label "Samen een vergunning aanvragen"
- @e2e exclude covered by PHPUnit `ZuiddrechtJointFilingTest`
