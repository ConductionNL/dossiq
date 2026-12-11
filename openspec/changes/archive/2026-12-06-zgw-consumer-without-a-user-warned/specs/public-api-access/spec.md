## ADDED Requirements

### Requirement: A consumer without a usable user is named to the administrator (REQ-PAA-05)

Dossiq SHALL name, in the administration overview, every OpenRegister API consumer that has no Nextcloud user, an unknown user or a disabled user. A ZGW call runs as its consumer's user (REQ-PAA-01); a consumer without one reads OpenRegister as nobody, and reads nothing once OpenRegister requires a signed-in caller for a schema without its own rule (openregister change `rbac-default-authenticated`). The check SHALL warn, never block a call.

#### Scenario: Every consumer has an enabled user

- **GIVEN** OpenRegister holds the consumer "Zaakportaal" linked to the enabled user "portal-bot"
- **WHEN** the administrator opens the administration overview
- **THEN** the check "Dossiq API consumers" SHALL pass
- @e2e exclude a setup check has no dossiq page; asserted on ApiConsumerUserCheck in PHPUnit

#### Scenario: A consumer without a usable user is named

- **GIVEN** a consumer "Zonder" with no user and a consumer "Uit" whose user is disabled
- **WHEN** the administrator opens the administration overview
- **THEN** the check SHALL warn, naming "Zonder" and "Uit", and say to link an enabled user to each on the OpenRegister API keys screen
- @e2e exclude a setup check has no dossiq page; asserted on ApiConsumerUserCheck in PHPUnit

#### Scenario: OpenRegister cannot be asked

- **GIVEN** the consumers cannot be read
- **WHEN** the check runs
- **THEN** it SHALL warn that the consumers could not be read, never pass
