---
status: done
---

# or-object-search Specification

## Purpose

How dossiq's object-search bridge (`Service\Support\SearchesObjects`) calls OpenRegister's slug search, so it keeps
working across OpenRegister versions.

## Requirements

### Requirement: A slug search passes the target OpenRegister asks for (REQ-SST-001)

Dossiq's object-search bridge MUST call OpenRegister's slug search with the
register and schema in the shape the installed OpenRegister declares: one
target value when its first parameter is a class, the two slug strings
otherwise.


#### Scenario: OpenRegister takes a target value
@e2e exclude covered by tests/Unit/Service/Support/SlugSearchTargetTest.php::testATargetTakingServiceGetsOneTargetValue (phpunit)

- GIVEN an OpenRegister whose `searchObjectsBySlug()` takes a `RegisterSchemaSlugs` value first
- WHEN dossiq searches register `dossiq`, schema `case`
- THEN it passes one `RegisterSchemaSlugs('dossiq', 'case')` followed by the filters

#### Scenario: OpenRegister takes two slugs
@e2e exclude covered by tests/Unit/Service/Support/SlugSearchTargetTest.php::testASlugTakingServiceGetsTheTwoSlugs (phpunit)

- GIVEN an OpenRegister whose `searchObjectsBySlug()` takes two strings first
- WHEN dossiq searches register `dossiq`, schema `case`
- THEN it passes `'dossiq'`, `'case'` followed by the filters

### Requirement: A numeric schema id takes the id search whatever the register is (REQ-SST-002)

Dossiq's object-search bridge MUST take OpenRegister's id search whenever the
schema is a numeric id, and pass the register as it was given (an id, or a
slug OpenRegister resolves on that path). OpenRegister's slug search resolves
the schema by slug only, so a configured schema id next to the register slug
(`register: 'dossiq'`, `schema: '50'`) was read as a schema slug "50" and the
search failed (dossiq#1361). Only a schema slug takes the slug search.


#### Scenario: A register slug with a configured schema id
@e2e exclude covered by tests/Unit/Service/Support/SearchesObjectsUnscopedTest.php::testARegisterSlugWithASchemaIdTakesTheIdSearch (phpunit)

- GIVEN the case schema configured as id `50` and the register named by its slug `dossiq`
- WHEN dossiq searches that pair
- THEN it calls `searchObjects()` with `@self.register = 'dossiq'` and `@self.schema = 50`
- AND it does not call `searchObjectsBySlug()`

#### Scenario: A schema slug keeps the slug search
@e2e exclude covered by tests/Unit/Service/Support/SearchesObjectsUnscopedTest.php::testARegisterSlugWithASchemaIdTakesTheIdSearch (phpunit)

- GIVEN the register id `28` and the schema slug `case`
- WHEN dossiq searches that pair
- THEN it calls `searchObjectsBySlug()` with `'28'` and `'case'`
