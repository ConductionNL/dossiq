# case-intake-destination Specification

## Purpose
A case type says, as configuration, what its portal intake does to a case it receives: keep the request as sent, name the requester's party, fill the case type's own properties from the answers and link the case to the resident's dossier, whichever path wrote the case.

## Requirements

### Requirement: A case type may say what its intake does to a received case

A case type MAY declare `portalIntake`, with these fields:

- `answersAt`: a case field name.
- `origin`: a string.
- `copy`: a map from answer name to case field.
- `fieldsFrom`: a map from case field to answer name.
- `party`: a boolean.
- `properties`: a boolean.
- `dossierAnswer`: an answer name.

When a case of that type is received, which means created as not a draft or sent from a draft, dossiq SHALL do the following before the case is stored:

- write `origin` into the answers object at `answersAt` when the answers name no origin;
- for each `copy` entry the answers lack, copy the value of its case field into the answers;
- for each `fieldsFrom` entry whose answer is a non-empty scalar, write that answer into its case field, replacing the value as sent;
- set `portalParty` to `subject:<portalSubject>` when `party` is true and the case has a `portalSubject` but no `portalParty`;
- when `properties` is true, add one entry to the case's `properties` for every answer whose name is a property definition of the case type, keeping the entries the case already has.

Once the case exists, dossiq SHALL link it to the dossier named by the answer `dossierAnswer`, if that dossier is owned by the case's `portalSubject`.

A draft SHALL get none of this. A case type without `portalIntake` SHALL be left alone. An unreadable case type SHALL leave the save alone.

#### Scenario: A resident's Woo request
@e2e exclude PHPUnit CaseTypeIntakeTest and CaseTypeIntakeListenerTest
- GIVEN the Woo request case type declares `portalIntake: {answersAt: wooRequest, origin: portal, party: true, properties: true, dossierAnswer: collectionId}`
- WHEN Sanne's request is created through the portal with `wooRequest: {verzoekerNaam: "Sanne de Vries", collectionId: <her dossier>}`
- THEN the stored case has `wooRequest.origin: portal`, `portalParty: subject:<her uid>` and a `verzoekerNaam` property entry, and it is linked to her dossier

#### Scenario: The resident's subject becomes the title
@e2e exclude PHPUnit CaseTypeIntakeTest
- GIVEN the site's Woo case type declares `portalIntake: {answersAt: intakeAnswers, fieldsFrom: {title: onderwerp}}`
- AND the form binding files the case with the fixed title `Woo-verzoek`
- WHEN a visitor sends `intakeAnswers: {onderwerp: "Bomenkap Parkweg"}`
- THEN the stored case is titled `Bomenkap Parkweg`
- AND a case whose `onderwerp` is empty keeps `Woo-verzoek`

#### Scenario: A saved draft
@e2e exclude PHPUnit CaseTypeIntakeListenerTest
- GIVEN the same request saved as a draft
- WHEN it is stored
- THEN none of the intake changes are made until it is sent

### Requirement: A shipped intake path without its case type is not a warning

When the instance has not set `portal_filing_case_types`, a shipped path whose
case type is not installed SHALL open nothing and SHALL be logged at debug, not
as a warning. A reference the instance configured itself SHALL still warn.

#### Scenario: a register without Woo
- GIVEN the setting is unset and no `woo-verzoek` case type exists
- WHEN the portal reads its contributions
- THEN no warning is logged and no Woo path is offered
