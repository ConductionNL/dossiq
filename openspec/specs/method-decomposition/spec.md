---
status: done
---

# method-decomposition Specification

@e2e exclude Code-quality rule over lib/, checked by PHPMD and the unit suites; no UI surface.

## Purpose

Keep every method in `lib/` within PHPMD's complexity thresholds (`phpmd.xml`: cyclomatic complexity 10,
NPath 200, method length 100, class length 1000, class complexity 50, coupling 13) without suppressing
the finding, and refactor toward that without changing any external behaviour. The ZGW REST surface
(ZRC, ZTC, BRC, DRC, AC and their rules services) was the bulk of the original 152 suppressions; on
5 Dec 2026 it carries none at method level, and the only class-level ones left in it are on the shared
ZGW service (`lib/Service/ZgwService.php`).

## Requirements

### Requirement: REQ-DECOMP-01 No method-level complexity suppression

`lib/` MUST NOT carry `@SuppressWarnings(PHPMD.CyclomaticComplexity)`,
`@SuppressWarnings(PHPMD.NPathComplexity)` or `@SuppressWarnings(PHPMD.ExcessiveMethodLength)`. A method
that crosses a threshold is split into named steps (guard clauses, one rule per method, a collaborator
class named by what it does) instead.

#### Scenario: no complexity suppression in lib
- GIVEN `development`
- WHEN `lib/` is searched for those three suppressions
- THEN none is found
- AND `composer phpmd` reports no finding

### Requirement: REQ-DECOMP-02 The shared ZGW service is the only class-level exception on the ZGW surface

The ZGW controllers (`ZrcController`, `ZtcController`, `BrcController`, `DrcController`, `AcController`),
the rules services (`ZgwZrcRulesService`, `ZgwZtcRulesService`, `ZgwBrcRulesService`, `ZgwDrcRulesService`,
`ZgwBusinessRulesService`, `ZgwRulesBase`) and the repair step `LoadDefaultZgwMappings` MUST carry no
`@SuppressWarnings(PHPMD.*)`. `ZgwService` MAY carry its class-level CouplingBetweenObjects,
ExcessiveClassLength, ExcessiveClassComplexity, TooManyMethods and TooManyPublicMethods suppressions
until the change `zgw-service-split-by-concern` removes them.

#### Scenario: the ZGW surface is clean but for the shared service
- GIVEN `development`
- WHEN PHPMD runs on the files named above with `phpmd.xml`
- THEN it reports no finding
- AND the only `@SuppressWarnings(PHPMD.*)` in them is on `ZgwService`

### Requirement: REQ-DECOMP-03 A refactor is pinned by characterisation first

A decomposition MUST NOT change behaviour. Before a method or class is split, a characterisation test
through its public callers (same refusal, status code, detail and body) MUST be green on the old code;
after the split the same test MUST pass unchanged. A collaborator class extracted by the split gets its
own unit test.

#### Scenario: characterisation green before and after
- GIVEN a slice that splits a method or class
- WHEN its pull request is reviewed
- THEN it names the characterisation test that was green on the old code
- AND that test passes unchanged on the new code

### Requirement: REQ-DECOMP-04 Removing a suppression lowers the ratchet

When a refactor removes a suppression, `.debt-baseline.json` MUST be lowered in the same commit
(`node scripts/debt-ratchet.js` rewrites it), so the slack cannot be spent later.

#### Scenario: the baseline follows the count
- GIVEN a commit that removes a `@SuppressWarnings(PHPMD.*)` from `lib/`
- WHEN `npm run check:debt-ratchet` runs
- THEN `phpmd.suppressWarnings` in `.debt-baseline.json` equals the count in `lib/`
