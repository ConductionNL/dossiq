## ADDED Requirements

### Requirement: A case page links to where the case lives outside

The case page's Linked card SHALL show, for every synchronization contract integriq holds for
the case with an http(s) `originUrl`, a row "Open in <source>" with the outside key
(`originKey`, else the outside id) that links to that address. The case SHALL store neither the
key nor the address.

#### Scenario: A synced case shows its link

@e2e exclude covered by tests/vitest/caseContractLinks.spec.js (vitest: the leaf through nextcloud-vue's Linked card); the e2e stack runs no Jira source

- **GIVEN** a case with a contract that has `originUrl` https://conduction.atlassian.net/browse/CON-1845 and `originKey` CON-1845 from the source "Jira Cloud"
- **WHEN** the case page opens
- **THEN** the Linked card SHALL show "Open in Jira Cloud (CON-1845)" linking to that address

### Requirement: A case without a contract shows no link

A case no contract links SHALL add no row and no empty line to the Linked card. Without integriq
the leaf SHALL NOT be registered, so the card leaves it out and nothing is requested.

#### Scenario: An unsynced case shows nothing

@e2e exclude covered by tests/vitest/caseContractLinks.spec.js (vitest: no row and no empty line, and no registration without integriq)

- **GIVEN** a case without a contract
- **WHEN** the case page opens
- **THEN** no link and no empty block SHALL be shown for it

### Requirement: A case is found by its outside key

The Cases page search SHALL find a case by the outside key its contract holds (a Jira key such as
CON-1845), although the case does not hold the key, by asking integriq for the cases the key
belongs to that the reader may read. Any other term SHALL be searched as typed.

#### Scenario: A Jira key finds its case

@e2e exclude covered by tests/vitest/caseOutsideKeySearch.spec.js (vitest) and integriq tests/Unit/Controller/RecordProvenanceLinksTest.php (phpunit); the e2e stack runs no Jira source

- **GIVEN** a case whose `jira-issues` contract holds the key CON-1845, and whose `identifier` does not
- **WHEN** a handler types "CON-1845" in the Cases search
- **THEN** the list SHALL show that case, with the note "Cases linked to CON-1845"
