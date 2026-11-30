# Tasks: approval-gates-name-their-governance-body

## 1. Declaration

- [x] 1.1 `governanceBody` on an `approvalGates` row in `register.d/74-approval-gates-name-their-governance-body.json`
- [x] 1.2 `ApprovalGateDeclaration` reads it (string, trimmed; else '')
  - Test: `ApprovalGateDeclarationTest::testAGateNamesItsGovernanceBody`

## 2. The raise sends it

- [x] 2.1 `ApprovalRequest` passes the gate's body; `ContractDecisionDelegationService` writes a named body into the payload
  - Test: `ApprovalRequestTest::testTheRaiseNamesTheGatesGovernanceBody`, `testAGateWithoutABodySendsNone`

## 3. e2e

- [x] 3.1 `decision-outcomes-on-the-case.spec.ts` seeds an `operations` governance body in decidiq and names it on the gate (written, runs in nightly)
- [ ] 3.2 Live: 'an approval decidiq reports as granted lets the besluit through' green (live lane)
