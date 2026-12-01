## ADDED Requirements

### Requirement: The KvK set's parties share their master entity with Pipelinq's clients

Every `kvkCompany` of the `kvk` example set, and every `brpPerson` who is also a Pipelinq client, SHALL carry the
`masterEntityRef` Pipelinq's `kvk` set gives the same party.

#### Scenario: Pipelinq lists a company's cases
- **GIVEN** both apps' `kvk` example sets are installed
- **WHEN** Pipelinq asks `byMasterEntity` for Groenwerk Van Dijk B.V.'s ref
- **THEN** Dossiq SHALL return the cases Groenwerk Van Dijk B.V. requested
