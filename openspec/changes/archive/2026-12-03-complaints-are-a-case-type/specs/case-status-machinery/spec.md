## MODIFIED Requirements

### Requirement: a declared lifecycle agrees with its enum and its service

Every `x-openregister-lifecycle` a dossiq schema declares MUST use the
object-form dialect OR validates (`field`, `initial`, `transitions`,
`final`), MUST name only states of the field's enum, and where an
app-side transition table exists for the same object it MUST agree with
the declaration edge for edge. The complaint lifecycle is rewritten
under this rule in both register manifests; since `ComplaintService`
retired (complaints-are-a-case-type 3.2) no app-side table exists for it.

#### Scenario: the complaint declaration mirrors the service table

- GIVEN the complaint schema in `dossiq_register.json` and
  `dossiq_mock_register.json`
- WHEN the declared transitions are read
- THEN the lifecycle declares at least one transition
- AND every declared state is a member of the status enum

`@e2e exclude` manifest parity; pinned by LocalStatusMachineryTest.
