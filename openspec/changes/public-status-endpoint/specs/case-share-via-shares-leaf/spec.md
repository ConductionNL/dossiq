## ADDED Requirements

### Requirement: One public endpoint answers a case's status for any public link (REQ-SHL-STATUS-01)

`GET /api/public/status/{token}` SHALL answer the status of the case the token names, without a session, for an OpenRegister access link and for a case token minted before access links. The answer SHALL be `{ object, label, timeline, source }` with `source` `link` or `case-token`. The endpoint SHALL be rate limited to ten requests a minute per address.

#### Scenario: An access link answers the case

@e2e exclude covered by tests/Unit/Controller/PublicStatusControllerTest.php::testAnAccessLinkAnswersTheCase (phpunit)

- **GIVEN** an OpenRegister access link token on a case
- **WHEN** `GET /apps/dossiq/api/public/status/{token}` is called without a session
- **THEN** the answer SHALL hold the case, the link's label and the timeline, with `source` `link`

#### Scenario: A case token minted before access links answers the case

@e2e exclude covered by tests/Unit/Controller/PublicStatusControllerTest.php::testACaseTokenAnswersTheCase (phpunit)

- **GIVEN** a case token that is not an access link
- **WHEN** the endpoint is called with it
- **THEN** the answer SHALL hold the case, its label and timeline, with `source` `case-token`

#### Scenario: A merged case answers its survivor

@e2e exclude covered by tests/Unit/Controller/PublicStatusControllerTest.php::testAMergedAccessLinkAnswersTheSurvivor and ::testAMergedCaseTokenAnswersTheSurvivor (phpunit)

- **GIVEN** a token whose case was merged into another case
- **WHEN** the endpoint is called
- **THEN** `object` SHALL be the surviving case
- **AND** `mergedFrom` SHALL name the merged case

#### Scenario: Every failure is one 404

@e2e exclude covered by tests/Unit/Controller/PublicStatusControllerTest.php::testAnUnknownTokenIsNotFound and ::testAnUnreadableSurvivorIsNotFound (phpunit)

- **GIVEN** an unknown, revoked or expired token, or a case the public group may not read
- **WHEN** the endpoint is called
- **THEN** it SHALL answer 404 with `Not Found`, whichever of these it was
