# Delta for method-decomposition

## MODIFIED Requirements

### Requirement: REQ-DECOMP-02 The shared ZGW service is split by concern

`lib/Service/ZgwService.php` MUST carry no `@SuppressWarnings(PHPMD.*)`. Callers MUST depend on the
narrow interface for the concern they use (request parts, consumer access, mapping, resource
operations, parent state) instead of the whole shared service.

#### Scenario: no class-level suppression on the shared ZGW service
- GIVEN `development` after this change
- WHEN PHPMD runs on `lib/Service/ZgwService.php` with `phpmd.xml` and every suppression removed
- THEN it reports no finding

#### Scenario: no behaviour change
- GIVEN the ZGW unit suites and Newman collections green before the split
- WHEN the split lands
- THEN the same suites pass unchanged
