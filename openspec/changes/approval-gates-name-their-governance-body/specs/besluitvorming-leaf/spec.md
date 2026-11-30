# Spec Delta: besluitvorming-leaf — approval gates name their governance body

## ADDED Requirements

### Requirement: An approval gate names the governance body that decides it (REQ-DEC-04)

An `approvalGates` row on a case type MAY name `governanceBody`, the id of a decidiq governance body. When an approval for that gate is raised, dossiq SHALL send that body with the raise (the `DecisionRequestedEvent` payload's `governanceBody`), so decidiq resolves the decision's domain from it. A row that names none, or names something other than a string, SHALL send none, and the approval SHALL stay in decidiq's fail-closed domain, whose refusal names the missing body. dossiq SHALL NOT pick a body or a domain on its own.

#### Scenario: A gate with an operations body can be approved

- GIVEN a case type whose gate on `t1` names a decidiq governance body in the `operations` domain
- WHEN a worker asks for the approval and decidiq's approver decides it
- THEN the decision reaches `decided`
- AND the gated act `t1` goes through

#### Scenario: A gate without a body stays fail-closed

@e2e exclude refusal contract: covered by PHPUnit (ApprovalRequestTest::testAGateWithoutABodySendsNone) and decidiq's DecisionLifecycleServiceTest::testDecideWithoutGovernanceBodyNamesTheMissingBody
- GIVEN a gate that names no governance body
- WHEN the approval is raised
- THEN the raise carries no governance body
- AND decidiq refuses to decide it, saying the decision names no governance body
