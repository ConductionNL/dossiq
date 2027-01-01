# case-access Specification

## Purpose
Dossiq asks OpenRegister who may read or act on a case; the case schema declares the answer and OpenRegister enforces it.

## Requirements

### Requirement: Dossiq asks OpenRegister whether a caller may read or change a case (REQ-CADG-001)

Dossiq SHALL decide whether a caller may read or change a case only by asking OpenRegister, which enforces the case
schema's `authorization` block, and SHALL NOT keep a guard of its own that answers the same question. An undecidable
question SHALL deny (`closed`).

#### Scenario: a handler opens a case of their team

- **GIVEN** a case of a case type whose rights matrix lets team Vergunningen read it
- **WHEN** a member of Vergunningen opens the case in dossiq
- **THEN** dossiq shows the case because OpenRegister's read answered it, with no dossiq check after the read

#### Scenario: OpenRegister cannot answer
@e2e exclude covered by tests/Unit/Access/CaseAccessQuestionTest.php::testNoOpenRegisterIsNo and tests/Unit/Access/CaseAccessQuestionTest.php::testMissingOrUnreadableCaseIsNo (phpunit)

- **GIVEN** OpenRegister is not reachable
- **WHEN** any caller asks dossiq for a case
- **THEN** the request is refused, never allowed

### Requirement: A person a case binds by a role reads that case (REQ-CADG-002)

The case schema SHALL let a Nextcloud user that a role row on a case binds READ that case, through OpenRegister's
declared read rule, and SHALL NOT give them any other verb on it by that binding: not update, not handle, not the
case's files or its grants list. A role row SHALL carry the Nextcloud uid behind its participant, copied from the
participant on every save and never typed; a participant that is not a Nextcloud user binds nobody. Removing the role
row SHALL remove the read.

#### Scenario: the complaints coordinator reads the complaint
@e2e exclude covered by tests/Unit/Access/CaseRoleBindingReadDeclarationTest.php::testReadAdmitsTheRoleHolder (phpunit): asserts the shipped read rule matches the stamped holder uid, not that OpenRegister lists the case

- **GIVEN** a complaint case assigned to a handler, and a user in no rights-matrix group bound to it as Klachtencoördinator
- **WHEN** that user opens the case or the case list
- **THEN** OpenRegister answers the case and lists it

#### Scenario: a role binding does not let its holder change the case
@e2e exclude covered by tests/Unit/Access/CaseRoleBindingReadDeclarationTest.php::testNoOtherVerbFollowsARoleBinding (phpunit): asserts the declaration grants no verb but read, not OpenRegister's refusal itself

- **GIVEN** the same user and case
- **WHEN** the user changes the case or acts on it as its handler
- **THEN** the change is refused

#### Scenario: the role row is removed

- **GIVEN** the same user and case
- **WHEN** the role row that binds them is deleted
- **THEN** the user no longer reads the case

#### Scenario: a contact on a role binds nobody
@e2e exclude covered by tests/Unit/Listener/RoleHolderUidStampListenerTest.php::testANonUserParticipantBindsNobody (phpunit)

- **GIVEN** a role row whose participant is a contact reference
- **WHEN** the row is saved
- **THEN** it carries no user id and admits nobody to the case
