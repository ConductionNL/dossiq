---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# dossiq-sociaal-domein-avg-consent Specification

## Purpose
Enforces AVG/GDPR-compliant handling of special-category personal data in sociaal-domein cases (WMO, Jeugdwet, Participatiewet). Every case must declare its data-category classification at creation, access is restricted to the case's wijkteam with data-driven guards, exports without recorded consent are automatically anonymized, and all reads are immutably audit-logged. It also tracks revocable citizen consent, statutory retention with archivaris-reviewed destruction, subject-access-requests, and data-breach incident reporting.

## Requirements

### Requirement: Mandatory AvgClassificatie block at zaak creation
Every sociaal-domein zaak MUST declare its special-category data scope via an embedded `AvgClassificatie` value-type before creation is allowed. The value-type carries `categorieen` (array of `medisch`/`gezinssituatie`/`financieel`/`justitieel`/`etnisch`/`religieus`/`politieke-overtuiging`), `bijzonderePersoonsgegevens` (auto-flag), `rechtvaardiging` (AVG 9.2 exemption code), `rechtvaardigingToelichting`, `bewaarTermijnJaren` (WMO 15 / Jeugdwet 20 / Participatiewet 10), `vernietigingDatum` (auto-calculated), `toegangsBeperking`, `anonimiseringBijDelen`, and `exportBeperking`.

#### Scenario: Save is rejected without a classification block
- **GIVEN** a WMO-consulent creates a new zaak
- **WHEN** they attempt to save without an `avgClassificatie` block
- **THEN** the system rejects the save with a validation error: "AVG-classificatie is verplicht. Vul in welke gegevenscategorieën in deze zaak worden verwerkt."

#### Scenario: Selecting a category auto-populates derived fields
- **GIVEN** the consulent fills in `categorieen = ["medisch"]`
- **WHEN** they save
- **THEN** `bijzonderePersoonsgegevens` is set to `true`
- **AND** `bewaarTermijnJaren` is set to the zaaktype default (15 WMO / 20 Jeugdwet / 10 Participatiewet)
- **AND** `vernietigingDatum` is computed as the zaak closure date plus `bewaarTermijnJaren`
- **AND** the consulent is prompted to select a `rechtvaardiging` (AVG 9.2 exemption) and provide `rechtvaardigingToelichting`

### Requirement: Wijkteam-only access control with data-driven guards
Access to zaak content MUST be enforced at query time by comparing `zaak.wijkteam` to the requesting user, not by role alone, with a `tweedeBehandelaarId` override and an FG-audit metadata-only mode.

#### Scenario: Out-of-team query returns only that the case exists and is logged
- **GIVEN** a zaak has `wijkteam = wijkteam-zuid` and `toegangsBeperking = alleen-behandelaar-en-wijkteam`
- **WHEN** a staff member from `wijkteam-noord` queries the zaak
- **THEN** the query layer checks `user.wijkteam` against `zaak.wijkteam`
- **AND** on no match it returns only that a case exists, its domain and the contact person to ask, as board DqSocialDomain shows it ("Alleen dat hij bestaat"); `zaakNumber`, `status`, `behandelaarId`, `aanvraagDatum` and `deadlineDate` are blocked
- **AND** content fields (`ondersteuningsvraag`, `indicatiestelling`, `gezinsplan`, `vermogenstoets`, etc.) are blocked
- **AND** the attempt is logged with `resultaat = geweigerd-geen-toegang`

#### Scenario: Second handler overrides wijkteam membership
- **GIVEN** a staff member is recorded as `tweedeBehandelaarId` on the zaak
- **WHEN** they query it
- **THEN** the query layer grants full access regardless of wijkteam membership

#### Scenario: FG audit mode returns metadata plus auditLog
- **GIVEN** a functionaris gegevensbescherming queries a zaak with intent "audit"
- **WHEN** the query is made
- **THEN** metadata plus the `auditLog` is returned and all content fields are blocked
- **AND** the read is logged with `autorisatieGrond = fg-audit-override` and `resultaat = fg-audit-mode-metadata-only`

### Requirement: Automatic anonymization on export without recorded consent
If data is exported (API, openconnector, reporting) to an external party without a `Toestemming` record, PII MUST be auto-masked via `pii-detection-masking`.

#### Scenario: Unconsented export is anonymized
- **GIVEN** a zaak export is triggered (e.g., openconnector to a zorgaanbieder) and no toestemming record is found
- **WHEN** the export runs
- **THEN** `pii-detection-masking` replaces BSN with a pseudonym, geboortedatum with an age-group, exact amounts with ranges, clinical diagnoses with functional-impact summaries, family names with roles, and named organizations with generic labels

#### Scenario: Consented export sends identified data and logs the basis
- **GIVEN** a toestemming record exists for the target organization
- **WHEN** the export is triggered
- **THEN** fully identified data is sent
- **AND** the export is logged with `autorisatieGrond = toestemming` and the toestemming reference

### Requirement: Toestemming tracking with revocation support
External access to zaak content MUST require explicit, revocable citizen/parent consent recorded as a `Toestemming` entity carrying `zaakId`, `verleendDoorBsn`, `verleendDoorNaam`, `verleendDatum`, `geldigTot` (optional), `intrekkingMogelijk`, `ingetrokken`, `scope`, `tePartijen`, `tegegevens`, `tedoel`, `vastgelegdViaKanaal`, and `bewijsBestandId` (optional).

#### Scenario: Sharing checks for a consent record first
@e2e exclude covered by tests/Unit/Service/Custody/ConsentForSharingTest.php::testSharingWithoutConsentIsRefused and ::testAValidConsentNamingThePartyAllowsIt (phpunit)

- **GIVEN** a jeugdconsulent wants to share a gezinsplan with a school during an MDO
- **WHEN** the consulent prepares to share
- **THEN** the system first checks whether a toestemming record exists for `tePartij = "school"`

#### Scenario: Sharing without consent warns and anonymizes
- **GIVEN** no toestemming exists
- **WHEN** the consulent proceeds anyway
- **THEN** a warning is shown: "Geen toestemming voor gegevensdeling met [school]. Gegevens worden geanonimiseerd."
- **AND** the share is logged with `resultaat = geanonimiseerd`

#### Scenario: Revocation makes future shares anonymized
- **GIVEN** a toestemming record exists and the citizen later revokes it
- **WHEN** they choose "Intrekken" in their consent panel
- **THEN** `toestemming.ingetrokken` is set to `true` and the revocation is logged
- **AND** future exports to that party are treated as if no toestemming exists (auto-anonymize)
- **AND** a follow-up task is created for the caseworker to review what data is currently shared

### Requirement: Comprehensive audit logging of all data access
Every read-action on special-category data MUST create an immutable `AuditLog` entry (in openregister's immutable auditTrail or a dedicated sociaal-domein auditLog) capturing `zaakId`, `medewerkerId`, `organisatie`, `actie`, `tijdstip`, `ipAdres`, `geraadpleegdeVelden`, `autorisatieGrond`, and `resultaat`.

#### Scenario: Internal read writes a complete log entry
- **GIVEN** a WMO-consulent opens a zaak with `categorieen = ["medisch"]`
- **WHEN** the zaak is displayed
- **THEN** an audit-log entry is created with `zaakId`, `medewerkerId`, `organisatie = gemeente`, `actie = read`, `tijdstip`, `ipAdres`, `geraadpleegdeVelden`, `autorisatieGrond = roltoewijzing`, and `resultaat = succes`

#### Scenario: External provider read under consent is logged
- **GIVEN** an externe zorgaanbieder is given read-access to a gezinsplan via openconnector under toestemming
- **WHEN** they access the data
- **THEN** the entry records `zaakId`, `medewerkerId = null`, `organisatie = Jeugdzorg-West`, `actie = read`, `tijdstip`, `ipAdres`, `geraadpleegdeVelden = ["gezinsplan", "evaluatie-momenten"]`, `autorisatieGrond = openconnector-sharing`, and `resultaat = succes`

### Requirement: Statutory retention with deadline-driven destruction proposals
Every zaak's destruction deadline MUST be tracked and reviewed by the archivaris before actual deletion; there is no silent deletion.

#### Scenario: Vernietigingsdatum is computed at closure
- **GIVEN** a WmoZaak is closed on 2026-03-15 with `bewaarTermijnJaren = 15`
- **WHEN** the zaak is saved
- **THEN** `vernietigingDatum` is set to 2041-03-15

#### Scenario: Approaching deadline generates an archivaris proposal
- **GIVEN** it is now 2041-02-20 (within 30 days of the destruction deadline)
- **WHEN** the daily batch job runs
- **THEN** a `vernietigingsvoorstel` task is generated for the gemeente archivaris with a notification
- **AND** the archivaris can approve destruction or request an uitzonderingsgrond for extended retention

#### Scenario: Approved destruction is executed and logged
- **GIVEN** the archivaris approves destruction
- **WHEN** the deadline date passes
- **THEN** the zaak is flagged `archiveStatus = destroyed` (or deleted per gemeente policy)
- **AND** the destruction is logged with `actie = delete`, timestamp, and the archivaris approval reference

### Requirement: Subject-access-request (burgerrecht) support
Citizens have the right (AVG art. 15) to a copy of all data held about them; the system MUST generate these reports.

#### Scenario: SAR produces a comprehensive plain-Dutch report
- **GIVEN** a citizen submits a subject-access-request to the gemeente
- **WHEN** the FG processes the request
- **THEN** the system queries all zaakken (WMO/Jeugdwet/Participatiewet) for that BSN, retrieves all related entities (Indicatiestelling, Gezinsplan, ReIntegratieTraject, MdoOverleg, Toestemming), all attached documents, and the complete auditLog
- **AND** it generates a plain-Dutch report PDF organized chronologically and by category
- **AND** all documents and log entries are marked with the SAR reference for tracking

### Requirement: Data breach (incident) reporting support
If a breach occurs it MUST be documented as an `AvgIncident` and, where required, reported to the Autoriteit Persoonsgegevens (AP) within 72 hours (GDPR art. 33).

#### Scenario: Breach creates an incident record and notification task
- **GIVEN** a data breach is discovered (e.g., a stolen laptop containing unencrypted zaakken data)
- **WHEN** the incident is logged
- **THEN** an `AvgIncident` record is created with `incidentDatum`, `oorzaak`, and `gegevensImpact`
- **AND** the system assesses whether GDPR art. 33 AP-notification is required (encryption status, data scope, number of affected citizens)
- **AND** if required, `meldingAp` is set to `true` and a 72-hour notification task is created for the DPA
- **AND** a breach-impact summary is generated for gemeente leadership

### Requirement: Another domain answers only that a case exists (REQ-XDV-01)

A cross-domain lookup SHALL return, for a person, whether an open case
exists in another domain, which domain it is and the contact for it. It
SHALL return nothing else: no content, no status, no dates and no case
number. The content of the other domain's case SHALL stay unreadable.

#### Scenario: A consulent learns that a household is known elsewhere
@e2e exclude covered by tests/Unit/Service/SociaalDomein/CrossDomainExistenceTest.php::testAConsulentLearnsAHouseholdIsKnownElsewhere and ::testNothingLeaksThroughTheProjection (phpunit)
@e2e tests/e2e/the-social-domain-plan-and-its-grounds.spec.ts

- **GIVEN** a person with an open Jeugdwet case and a Wmo consulent looking them up
- **WHEN** the lookup runs
- **THEN** it SHALL answer that a case exists, that it is Jeugdwet, and who to contact
- **AND** it SHALL return no content of that case

#### Scenario: Nothing leaks through the projection
@e2e exclude covered by tests/Unit/Service/SociaalDomein/CrossDomainExistenceTest.php::testNothingLeaksThroughTheProjection (phpunit)

- **GIVEN** the same lookup
- **WHEN** the returned fields are enumerated
- **THEN** they SHALL be exactly the existence, the domain and the contact

### Requirement: The lookup requires a ground, chosen first and logged (REQ-XDV-02)

A cross-domain lookup SHALL require an authorisation ground to be chosen
before it runs, and SHALL be refused without one. The ground, the person
looked up, the requester, the moment and what was returned SHALL be written
to `sociaalDomeinAuditLog` in the same act as the answer. The log SHALL
answer what was looked up about a person.

#### Scenario: No ground, no answer
@e2e exclude covered by tests/Unit/Service/SociaalDomein/SociaalDomeinAuditLogTest.php::testALookupWithNoGroundIsRefusedBeforeAnythingIsRead (phpunit)
@e2e tests/e2e/the-social-domain-plan-and-its-grounds.spec.ts

- **GIVEN** a consulent who has chosen no ground
- **WHEN** they try to look a person up across domains
- **THEN** the lookup SHALL be refused
- **AND** the refusal SHALL say that a ground is required

#### Scenario: The ground is written with the answer
@e2e exclude covered by tests/Unit/Service/SociaalDomein/SociaalDomeinAuditLogTest.php::testTheGroundIsWrittenWithTheAnswer (phpunit)

- **GIVEN** a lookup performed on a chosen ground
- **WHEN** the log is read
- **THEN** it SHALL hold the ground, the person, the requester, the moment and what was returned
- **AND** the field `authorisationGround` SHALL be populated rather than declared and empty

#### Scenario: A person can be told what was looked up about them
@e2e exclude covered by tests/Unit/Service/SociaalDomein/SociaalDomeinAuditLogTest.php::testAPersonCanBeToldWhatWasLookedUpAboutThem (phpunit)
@e2e tests/e2e/the-social-domain-plan-and-its-grounds.spec.ts

- **GIVEN** a person looked up twice in a year
- **WHEN** the log is read for that person
- **THEN** both lookups SHALL be returned with their grounds and their dates

### Requirement: A hand-off across organisations needs recorded consent (REQ-CST-01)

A hand-off or share of a case to another organisation SHALL be refused
unless a `toestemming` record covers this case, this receiving organisation
and this moment. The refusal SHALL name what is missing. A case type SHALL
be able to declare that consent is required for moves inside the
organisation as well.

#### Scenario: A Wmo case cannot leave without consent
@e2e exclude covered by tests/Unit/Service/CaseTransferConsentGateTest.php::testAWmoCaseCannotLeaveWithoutConsent (phpunit)
@e2e tests/e2e/custody-and-handover-of-a-case.spec.ts

- **GIVEN** a Wmo case with no recorded consent
- **WHEN** a handler tries to hand it to a partner organisation
- **THEN** the hand-off SHALL be refused
- **AND** the refusal SHALL say that consent for this receiver is missing

#### Scenario: Consent that has lapsed does not cover the hand-off
@e2e exclude covered by tests/Unit/Service/CaseTransferConsentGateTest.php::testConsentThatHasLapsedDoesNotCover (phpunit)

- **GIVEN** a consent whose period ended last month
- **WHEN** the same hand-off is attempted
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the period that ended

#### Scenario: A move between teams of one organisation is not blocked
@e2e exclude covered by tests/Unit/Service/CaseTransferConsentGateTest.php::testAMoveInsideOneOrganisationIsNotBlocked (phpunit)

- **GIVEN** a case type that does not require consent inside the organisation
- **WHEN** the case moves from one team to another in the same organisation
- **THEN** the move SHALL proceed with no consent record

### Requirement: The recorded scope travels with the share (REQ-CST-02)

Consent SHALL name the scope it grants: which categories of the file the
receiving organisation may read, and for how long. The share created by the
hand-off SHALL carry that scope. A share SHALL NOT be created without one.

#### Scenario: The partner sees only what the consent names
@e2e exclude covered by tests/Unit/Service/PartnerShareScopeTest.php::testTheShareCarriesTheScopeTheConsentNames and ::testNoShareIsWrittenWithoutAConsent (phpunit)
@e2e tests/e2e/custody-and-handover-of-a-case.spec.ts

- **GIVEN** a consent granting the receiver the care plan and not the medical history
- **WHEN** the hand-off creates the share
- **THEN** the share SHALL carry that scope
- **AND** a share with no scope SHALL NOT be written

#### Scenario: The scope is readable afterwards

@e2e exclude covered by tests/Unit/Service/PartnerShareScopeTest.php::testTheShareCarriesTheScopeTheConsentNames (phpunit)

- **GIVEN** a case shared with a partner organisation
- **WHEN** the case's sharing is read
- **THEN** it SHALL name the consent, the scope and the period it runs for

### Requirement: A household the reader may not see says so in their language

When the household endpoint refuses a reader, the household card SHALL show
the refusal's sentence in the reader's language, not a load error.

#### Scenario: Pieter outside the sensitive group
@e2e exclude covered by tests/Unit/Controller/Support/HouseholdReaderGateTest.php::testAReaderWithoutSensitiveAccessIsRefusedBeforeTheCaseIsRead (phpunit) + tests/vitest/householdRefusalDutch.spec.js::has Dutch for the sentence the controller answers (vitest)
- GIVEN a social domain case and a reader outside `dossiq-sensitive`
- WHEN the Overview shows "Andere zaken van dit huishouden"
- THEN it reads "Alleen wie met de bijzondere persoonsgegevens van deze zaak werkt, ziet het huishouden."

### Requirement: A household is closed to administrators outside the sensitive group

The household endpoints SHALL answer only to a reader in `dossiq-sensitive` who
may read the case. Administering the instance SHALL NOT open a household.

#### Scenario: an administrator outside the group
@e2e exclude covered by tests/Unit/Controller/HouseholdCasesControllerTest.php::testAnAdministratorOutsideTheSensitiveGroupIsRefused (phpunit)
- GIVEN an instance administrator who is not in `dossiq-sensitive`
- WHEN they ask for a case's household cases or look the household up
- THEN they are refused with 403 `household-not-allowed`

### Requirement: The cross-domain lookup answers from cases too (REQ-AVG-CD-010)

The cross-domain existence lookup SHALL also answer from open cases (`isFinalStatus` not true)
whose `subjectBsn` is the person and whose case type's category belongs to a domain other than the
caller's. It SHALL read those cases as the system, return only exists, domain and contact (the
assignee, else the assigned group, else the domain), and log the act as before. A procedure record
that moved onto a case (`migratedTo`) SHALL answer only through its case. An unreadable case store
SHALL refuse, not answer "nothing exists".

#### Scenario: A confidential case in another domain is known, nothing more
@e2e exclude covered by tests/Unit/Service/SociaalDomein/CrossDomainExistenceTest.php::testAConsulentLearnsAHouseholdIsKnownElsewhere and ::testNothingLeaksThroughTheProjection (phpunit)

- **GIVEN** an open Participatiewet case about the person that the caller cannot open
- **WHEN** a Wmo consulent looks the person up on a ground
- **THEN** the answer SHALL say an open case exists in Participatiewet and whom to call, and nothing else

### Requirement: Sensitive data on a case keeps its access (REQ-AVG-CD-011)

`case.subjectBsn` and `case.sensitiveProperties` SHALL be readable and writable only by the group
`dossiq-sensitive`. A case-type field flagged `sensitive` SHALL keep its answers in
`sensitiveProperties`.

#### Scenario: A social-domain handler outside dossiq-sensitive reads neither
@e2e exclude covered by tests/Unit/Settings/SensitiveCaseAnswersAccessTest.php::testASocialDomainReaderOutsideSensitiveGetsNeither (phpunit)
- **GIVEN** a reader in dossiq-sociaal-domein and not in dossiq-sensitive
- **WHEN** they read a case with a subject BSN and a sensitive answer
- **THEN** neither SHALL be in what they read, and the ordinary answers SHALL be

### Requirement: An internal move whose consent rule cannot be read is refused (REQ-CST-01a)

A move of a case between teams of one organisation SHALL be refused when its case or its case type cannot be read. The refusal SHALL have the rule `consent-unchecked` and the sentence "De toestemming kon niet worden gecontroleerd, dus de zaak is niet overgedragen" (en "Consent could not be checked, so the case was not handed on."), as board DqHandOver draws it in the move dialog This covers an empty case id, and a case or case type that is not found. It also covers a read that fails, and a store, register or case or case-type schema that is not configured. A case without a case type SHALL be refused the same way, because its rule cannot be checked.

#### Scenario: The case type cannot be read
@e2e exclude covered by tests/Unit/Service/Custody/CaseTransferConsentGateGoldenTest.php::testAnUnreadableInternalMoveIsRefused (phpunit)

@e2e exclude covered by tests/Unit/Service/Custody/CaseTransferConsentGateGoldenTest.php::testAnUnreadableInternalMoveIsRefused (phpunit)

- **GIVEN** a case whose case type cannot be read because the store fails
- **WHEN** the case moves from one team to another in the same organisation
- **THEN** the move SHALL be refused with the rule `consent-unchecked`
- **AND** the refusal SHALL say "Consent could not be checked, so the case was not handed on."

#### Scenario: The case schema is not configured
@e2e exclude covered by tests/Unit/Service/Custody/CaseTransferConsentGateGoldenTest.php::testAnUnreadableInternalMoveIsRefused (phpunit)

@e2e exclude covered by tests/Unit/Service/Custody/CaseTransferConsentGateGoldenTest.php::testAnUnreadableInternalMoveIsRefused (phpunit)

- **GIVEN** no `case_schema` is configured
- **WHEN** a case moves from one team to another in the same organisation
- **THEN** the move SHALL be refused the same way

#### Scenario: A case without a case type is refused

@e2e exclude covered by tests/Unit/Service/Custody/CaseTransferConsentGateGoldenTest.php::testAnUnreadableInternalMoveIsRefused (phpunit)

- **GIVEN** a case with no case type
- **WHEN** the case moves from one team to another in the same organisation
- **THEN** the move SHALL be refused with the rule `consent-unchecked`
- **AND** consent SHALL count as needed for that case

### Requirement: Consent is recorded and revoked on the case (REQ-SDC-CONSENT-01)

A case page SHALL list the consents recorded on the case (who gave it, for sharing with which party, for which purpose, from and until when) and SHALL let a handler record a new consent and revoke one. When the case type requires consent for sharing, sharing the case or its data with an external party SHALL be refused unless a valid consent names that party.

#### Scenario: Sharing without consent is refused

- **GIVEN** a Jeugdwet case whose case type requires consent for sharing and no consent naming "Veilig Thuis"
- **WHEN** the handler shares the case with "Veilig Thuis"
- **THEN** the share SHALL be refused with "Er is geen geldige toestemming voor deze partij"
- @e2e tests/e2e/social-domain-consent.spec.ts

#### Scenario: A revoked consent stops the next share

- **GIVEN** a valid consent naming "Wijkteam Noord"
- **WHEN** the handler revokes it and then shares the case with "Wijkteam Noord"
- **THEN** the share SHALL be refused
- @e2e tests/e2e/social-domain-consent.spec.ts

### Requirement: A case type can require a special-category classification and keep cases to its team (REQ-SDC-SAFE-01)

A case type SHALL be able to require a special-category classification at intake and to restrict read access to its handling teams. A case of such a type SHALL NOT be created without the classification, SHALL show it on the case page, and SHALL NOT be readable by staff outside the handling teams, administrators included unless they are in the team.

#### Scenario: Intake asks for the classification

- **GIVEN** the Wmo case type requires a special-category classification
- **WHEN** a handler creates a Wmo case without choosing one
- **THEN** the create form SHALL refuse with the field marked
- @e2e tests/e2e/social-domain-consent.spec.ts

#### Scenario: Another team cannot open the case

- **GIVEN** a Wmo case of a team-only case type handled by "Wijkteam Noord"
- **WHEN** a handler of "Team Vergunningen" opens its link
- **THEN** the case SHALL answer as not found
- @e2e tests/e2e/social-domain-consent.spec.ts

### Requirement: A case list can be exported anonymised (REQ-SDC-ANON-01)

The list export SHALL offer an anonymised variant that removes or generalises every field the case type marks as identifying (names, BSN, addresses to postcode area, birth dates to year) and SHALL record the export in the processing log.

#### Scenario: The anonymised export holds no BSN

- **GIVEN** a filtered list of 20 Participatiewet cases
- **WHEN** the handler exports it anonymised
- **THEN** the file SHALL contain no BSN, no name and birth years only
- @e2e tests/e2e/social-domain-consent.spec.ts
