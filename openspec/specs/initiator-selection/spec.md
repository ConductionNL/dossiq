# initiator-selection Specification

**Status:** done
**OpenSpec changes**: [brp-kvk-register-sets](../../changes/archive/2026-07-06-brp-kvk-register-sets/) _(archived 2026-07-06)_
**Scope:** Initiator (indiener) selection during case creation — cross-source search over the BRP/KvK register sets and Nextcloud Contacts
**Depends on:** `brp-register` / `kvk-register` (this change — the searched register tier); `semantic-case-intake` (requester semantic reference is canonical — one write path); `external-integrations-test-environments` (register → live-adapter search fallback per its config tiers — owned there, not here)
**Standards:** GEMMA Zaakafhandel (Rol "initiator" is a required betrokkene on every zaak), ZGW ZRC Rol betrokkene (natuurlijk persoon / niet-natuurlijk persoon), CMMN CaseFileItem (initiator as case file data)
**Feature tier:** MVP

## Purpose

How the initiator is picked while a case is being created: one search across the
BRP and KvK register sets and Nextcloud Contacts, so the person filing the case
is chosen from a source that already knows them rather than typed in again.

## Requirements

### Requirement: Case creation offers an initiator type selector

You pick the citizen, company or contact when you file a case, and again when
you edit it. The New case form on `Dashboard` (header action `new-case`) and
the edit form that widget `case-core` opens on `CaseDetail` SHALL render the
`requester` field with `InitiatorPicker` through `fieldOverrides`. The picker
SHALL offer the types Person, Company and Contact, mapping to the ZGW
betrokkene types (natuurlijk persoon, niet-natuurlijk persoon, intern contact).
Selecting a requester SHALL stay optional; a case without one saves as before.

#### Scenario: Agent picks an initiator type
@e2e tests/e2e/case-requester.spec.ts

- **GIVEN** a handler on `Dashboard`
- **WHEN** they open New case
- **THEN** the form SHALL show a Requester field rendered by the initiator picker, enabled
- **AND** the picker SHALL offer the types Person, Company and Contact
- **AND** Create SHALL stay enabled with no requester chosen

#### Scenario: The edit form carries the picker
@e2e tests/e2e/case-requester.spec.ts

- **GIVEN** a seeded case without a requester
- **WHEN** the handler opens Edit on the case page
- **THEN** the Requester field SHALL be enabled and rendered by the initiator picker
- **AND** no tooltip SHALL say the field is set by an integration

### Requirement: Cross-source initiator search returns unified results

The initiator picker SHALL search, per selected type: `brpPerson` register objects (Person) and
`kvkCompany` register objects (Company) via the OpenRegister objects API (frontend store — thin
client, no dossiq backend CRUD wrapper), and Nextcloud Contacts (Contact) via the Contacts API.
Results SHALL be presented uniformly (display name + identifying number/detail). When the Contacts
app is unavailable, the Contact source SHALL degrade to an explicit empty state, never an error.
The register → live BRP/KvK fallback is owned by `external-integrations-test-environments` and is
out of scope here: this picker queries the register tier.

#### Scenario: Person search hits the BRP register set
@e2e exclude no browser run of the search: tests/vitest/partySources.spec.js ('searches the person and company register sets, persons first') proves the picker queries `brpPerson` with `{displayName}` and the birth date, and tests/vitest/initiatorSearch.spec.js ('shapes a brpPerson row into a unified person result') proves the result row. Not asserted, and drifting from the THEN: the new-case dialogs show the BSN masked (`BSN {citizenServiceNumber|masked}`, pinned by partySources.spec.js) and the legacy `personResult` puts `BSN <number>` in its detail line, while this scenario says it MUST NOT be listed at all.

- **GIVEN** the seeded BRP register set
- **WHEN** the user searches a seeded persona's name with type Person
- **THEN** the matching `brpPerson` rows MUST be listed with name and birthdate
- **AND** the BSN MUST NOT be listed, in full or masked: a number is revealed only on request (bsn-exact-lookup)

#### Scenario: Company search hits the KvK register set
@e2e exclude no browser run of the search: tests/vitest/partySources.spec.js ('searches the person and company register sets, persons first') proves the picker queries `kvkCompany` and shows `{tradeName}` and `{kvkNumber}`, and tests/vitest/initiatorSearch.spec.js ('shapes a kvkCompany row into a unified company result') proves the handelsnaam and KvK number in the row. Not asserted: that a search for "69599084" returns the seeded row from a running register.

- **WHEN** the user searches "69599084" or a seeded handelsnaam with type Company
- **THEN** the matching `kvkCompany` row MUST be listed with handelsnaam and kvkNummer

#### Scenario: Contacts source degrades gracefully
@e2e exclude the degradation is owned by CnPartyPicker in @conduction/nextcloud-vue, not by dossiq: tests/vitest/initiatorPickerModal.spec.js ('offers residents, organisations and contacts, with nothing chosen yet') only proves dossiq offers the `contacts` source. Not asserted here: the empty state and the absence of an error toast when the Contacts app is missing; that belongs in the library's own tests.

- **GIVEN** the Nextcloud Contacts app is not installed
- **WHEN** the user searches with type Contact
- **THEN** the picker MUST show an explicit empty/unavailable state and no error toast

### Requirement: Selected initiator is stored on the case as a projection of the canonical requester

You save the case and the requester is on it once, with a display projection.
Confirming a selection SHALL write `case.requester` (the uuid of the chosen
`brpPerson` or `kvkCompany` row) and the projection fields `initiatorType`
(`person | company | contact`), `initiatorSourceId` (BSN, KvK number or
contact URI) and `initiatorDisplayName` in the same save. A contact has no
register row, so a contact selection SHALL fill the projection and leave
`requester` empty. There SHALL be one write path: the picker never writes a
second requester field, and a case that arrives through the `ns#Case`
semantic handoff keeps writing `requester` as today.

#### Scenario: Selection persists on the case
@e2e tests/e2e/case-requester.spec.ts

- **GIVEN** the seeded BRP register set
- **WHEN** a handler files a case and picks a seeded persona as Person
- **THEN** the saved case SHALL carry `requester` equal to that `brpPerson` row's uuid
- **AND** `initiatorType` SHALL be `person`, `initiatorSourceId` the persona's BSN, `initiatorDisplayName` the persona's name

#### Scenario: A company selection persists as uuid and projection
@e2e tests/e2e/case-requester.spec.ts

- **WHEN** a handler edits a case and picks KvK 69599084 as Company
- **THEN** the saved case SHALL carry `requester` equal to that `kvkCompany` row's uuid
- **AND** `initiatorType` SHALL be `company` and `initiatorSourceId` `69599084`

#### Scenario: Schema extension is additive

@e2e exclude Schema-level additive guarantee (no browser surface): PHPUnit (BrpKvkRegisterSetsTest::testCaseSchemaInitiatorFieldsAreAdditive) proves the three fields are optional and absent from case.required, so pre-existing cases validate unchanged.

- **GIVEN** cases created before this change
- **WHEN** the extended `case` schema is imported
- **THEN** existing cases MUST remain valid with the initiator fields absent

### Requirement: The register sets provide the requester type (REQ-IS-4)

You get an enabled Requester field because the fleet can answer for it.
`brpPerson` and `kvkCompany` in `lib/Settings/register.d/25-brp-kvk.json`
SHALL declare `implements: ["https://openregister.app/ns#Requester"]`.
`case.requester` SHALL keep its `referenceSemanticType`; it SHALL NOT become a
`$ref` to one schema, so the semantic handoff keeps its write path.

#### Scenario: Two schemas implement the requester type

@e2e exclude Schema declaration with no browser surface: PHPUnit (BrpKvkRegisterSetsTest::testPartySchemasImplementRequester) reads the fragment and asserts both schemas list the URI; the enabled field it produces is asserted by the picker scenarios above.

- **WHEN** the register configuration is imported
- **THEN** `brpPerson` and `kvkCompany` MUST list `https://openregister.app/ns#Requester` under `implements`
- **AND** `case.requester` MUST still carry `referenceSemanticType` with that URI

#### Scenario: The form no longer disables the field
@e2e tests/e2e/case-requester.spec.ts

- **GIVEN** the imported register configuration
- **WHEN** a handler opens New case on `Dashboard`
- **THEN** the Requester field SHALL NOT carry the disabled state or the no-provider tooltip

### Requirement: Contact is a kind of requester on the new case form

The new case form's requester switch SHALL offer Person, Organisation and Contact. A picked contact SHALL be stored as a contact reference (`initiatorType` contact, `initiatorSourceId`, `initiatorDisplayName`), with `requester` pointing at the party that holds its address when OpenRegister knows one, and left out otherwise; Ruben, 5 Nov.

#### Scenario: A contact with no party
@e2e exclude covered by tests/vitest/initiatorSearch.spec.js ('records a contact unchanged when no party holds the address') (vitest)

- **WHEN** a handler picks a contact whose address no party holds
- **THEN** the case SHALL be saved with the contact's projection and no `requester`

### Requirement: A person is found by BSN through a guarded, recorded lookup

The party picker SHALL find a person by a typed BSN only through dossiq's lookup. The lookup SHALL check the caller
against the citizen-lookup guard before reading, SHALL record every refused and answered lookup, SHALL read the person
under the caller's rights, and SHALL answer the person without their number.

#### Scenario: A KCC employee types a BSN
@e2e exclude covered by tests/Unit/Service/People/PersonNumberLookupTest.php::testFindsThePersonAndRecordsIt (phpunit)

- **WHEN** Daan types "999990627" in the requester picker
- **THEN** Sanne de Vries is listed and one answered lookup is recorded

#### Scenario: A caller without the KCC rule
@e2e exclude covered by tests/Unit/Controller/PersonLookupControllerCoverageTest.php::testRefusedCallerIs403 and tests/Unit/Service/People/PersonNumberLookupTest.php::testARefusedCallerReadsNothing (phpunit)

- **WHEN** a Woo handler types a BSN
- **THEN** the lookup answers 403 and records the refusal

### Requirement: New case from a contact opens the case form with the requester filled in (REQ-IS-5)

You file a case for the person in front of you without picking them again.
`ContactDetail` and `OrganisationDetail` SHALL carry a header action
`new-case-for-contact` of type `open-form` over schema `case` in register
`dossiq` with `props: {"requester": "@objectId"}`. The form SHALL be the
same case form `Dashboard` opens: `requester` renders through the initiator
picker with the contact already chosen, and on save the projection fields
`initiatorType`, `initiatorSourceId` and `initiatorDisplayName` SHALL be
written from that choice as REQ-IS-4 requires. On success the cases list on
the contact page SHALL show the new case.

#### Scenario: File a case for a person
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** a seeded person's contact page
- **WHEN** you press New case, enter a title and a case type, and save
- **THEN** the saved case SHALL carry `requester` equal to the person's id
- **AND** `initiatorDisplayName` SHALL equal the person's display name
- **AND** the cases list on the contact page SHALL show the new case

#### Scenario: The requester is prefilled, not retyped
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** the New case form opened from a contact page
- **WHEN** you read the requester field
- **THEN** it SHALL show the contact's name before you type anything

### Requirement: A handler searches persons by BSN (REQ-CRS-21)

The party picker SHALL find a person by an exact BSN for a handler allowed to look citizens up, and SHALL refuse the search for anyone else. Every search SHALL be recorded.

Rows: `9.9` (dossiq matrix).

#### Scenario: A handler finds a person
@e2e exclude covered by tests/Unit/Service/People/PersonNumberLookupTest.php::testFindsThePersonAndRecordsIt (phpunit)
- **GIVEN** a handler allowed to look citizens up
- **WHEN** they type a valid nine digit BSN
- **THEN** the person with that BSN is offered and the search is recorded

### Requirement: The requester search asks integriq when it has the register (REQ-IS-6)

When OpenRegister's live lookup for a person (`brp`) or a company (`kvk`) is not connected and integriq is installed, dossiq's requester lookup SHALL resolve the record through integriq's property source and take it over into the register as it does today. Otherwise it SHALL behave as before. The selection the picker emits SHALL be the same either way, and a person lookup SHALL pass dossiq's BSN guard and audit record first.

#### Scenario: integriq has BRP
@e2e exclude covered by tests/Unit/Service/People/PersonRegistryLookupTest.php::testIntegriqAnswersWhenOpenRegistersLookupIsNotConnected (phpunit: integriq's `brp` source answers and the person is stored as a `brpPerson`, with no notice) and tests/Unit/Service/People/PersonRegistryLookupTest.php::testTheGuardStillComesBeforeIntegriq (the BSN guard runs first). The case fields (`requester`, `initiatorType`, `initiatorSourceId`, `initiatorDisplayName`) are proven by tests/vitest/initiatorSearch.spec.js ('writes the uuid and the projection in one payload'). Not run in a browser.

- **GIVEN** OpenRegister's BRP lookup is not connected and integriq resolves `brp`
- **WHEN** a handler types a BSN that is not in the register yet in the requester picker
- **THEN** the person SHALL come from integriq's `brp` source and be stored as a `brpPerson`
- **AND** the case SHALL store `requester`, `initiatorType` `person`, `initiatorSourceId` and `initiatorDisplayName` as before

#### Scenario: integriq is not installed
@e2e exclude covered by tests/Unit/Service/People/CompanyNumberLookupTest.php::testAKnownCompanyAnswersFromTheRegister and tests/Unit/Service/People/CompanyNumberLookupTest.php::testARegistryCompanyIsTakenOverIntoTheRegister and tests/Unit/Service/People/CompanyNumberLookupTest.php::testNoRegistryConnectedIsSaid (phpunit)

- **GIVEN** integriq is not installed
- **WHEN** a handler searches a company by KvK number
- **THEN** the search SHALL answer from the register or OpenRegister's lookup as before
- **AND** without either it SHALL say that no registry is connected
