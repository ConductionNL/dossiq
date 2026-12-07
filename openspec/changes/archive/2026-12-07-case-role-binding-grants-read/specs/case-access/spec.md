## ADDED Requirements

### Requirement: A person a case binds by a role reads that case (REQ-CADG-002)

The case schema SHALL let a Nextcloud user that a role row on a case binds READ that case, through OpenRegister's
declared read rule, and SHALL NOT give them any other verb on it by that binding: not update, not handle, not the
case's files or its grants list. A role row SHALL carry the Nextcloud uid behind its participant, copied from the
participant on every save and never typed; a participant that is not a Nextcloud user binds nobody. Removing the role
row SHALL remove the read.

#### Scenario: the complaints coordinator reads the complaint

- **GIVEN** a complaint case assigned to a handler, and a user in no rights-matrix group bound to it as Klachtencoördinator
- **WHEN** that user opens the case or the case list
- **THEN** OpenRegister answers the case and lists it

#### Scenario: a role binding does not let its holder change the case

- **GIVEN** the same user and case
- **WHEN** the user changes the case or acts on it as its handler
- **THEN** the change is refused

#### Scenario: the role row is removed

- **GIVEN** the same user and case
- **WHEN** the role row that binds them is deleted
- **THEN** the user no longer reads the case

#### Scenario: a contact on a role binds nobody

- **GIVEN** a role row whose participant is a contact reference
- **WHEN** the row is saved
- **THEN** it carries no user id and admits nobody to the case
