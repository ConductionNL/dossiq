# portal-contribution delta: a-report-without-an-account-is-a-case-type

## ADDED Requirements

### Requirement: A case type declares that it takes reports filed without an account (REQ-RWA-CT-001)

A case type SHALL declare, in `portalReportDeclaration`, the group whose members may reveal a reporter (`custodianGroup`), the group that reads and answers the reports (`handlerGroup`), and the acknowledgement and feedback terms in days the reporter is shown (`acknowledgementDays`, `feedbackDays`). The key SHALL be the one portaliq reads, so the declaration is one thing across both apps. A case type that declares no custodian group SHALL take no reports.

#### Scenario: The example case type declares the report
- GIVEN the package `melding-misstand` is installed
- WHEN portaliq reads the case type "Melding van een vermoeden van een misstand"
- THEN its declaration names the custodian group `vertrouwenspersonen`, the handler group `integriteit`, an acknowledgement term of 7 days and a feedback term of 91 days
- @e2e exclude a declaration read across two apps; covered by PHPUnit `PortalReportPackageTest::testTheExampleCaseTypeDeclaresTheReport`

#### Scenario: A declaration without a custodian takes no reports
- GIVEN a case type whose declaration names a handler group and no custodian group
- WHEN dossiq checks whether it takes reports
- THEN it does not
- @e2e exclude a configuration check; covered by PHPUnit `PortalReportCaseTest::testOnlyADeclarationNamingACustodianCounts`

### Requirement: A report filed without an account opens a case that holds the report reference only (REQ-RWA-CT-002)

When portaliq stores a report naming a case type that declares it takes reports, dossiq SHALL open one case of that case type holding the report reference (`portalReportRef`), the case type's title and the day the report was received, assigned to the declared handler group. The case SHALL carry no requester, no portal subject, no party and nothing the reporter wrote or gave about themselves. A report naming a case type without the declaration SHALL open no case, and that refusal SHALL be logged. A report heard twice SHALL open one case.

#### Scenario: A report opens its case
- GIVEN the case type "Melding van een vermoeden van een misstand" declares it takes reports, with handler group `integriteit`
- WHEN a report is filed without an account on 2 December 2026 naming that case type
- THEN one case of that type is opened with the report reference, start date 2026-12-02 and assigned group `integriteit`
- AND the case has no requester, portal subject, party, contact reference, subject, body or answers
- @e2e exclude needs a portal report filed through portaliq on the same instance (task T07, live); covered by PHPUnit `PortalReportCaseTest::testAReportOpensACaseHoldingTheReferenceOnly` and `PortalReportReceivedListenerTest::testACreatedReportOpensItsCase`

#### Scenario: A case type without the declaration is refused
- GIVEN the case type "Omgevingsvergunning" declares nothing about reports
- WHEN a report names it
- THEN no case is opened and the refusal is logged
- @e2e exclude a refusal no screen shows; covered by PHPUnit `PortalReportCaseTest::testACaseTypeWithoutTheDeclarationIsRefused`

#### Scenario: A report heard twice opens one case
- GIVEN a report whose case was already opened
- WHEN the report is heard again
- THEN no second case is opened
- @e2e exclude an event delivered twice cannot be staged from a browser; covered by PHPUnit `PortalReportCaseTest::testAReportHeardTwiceOpensOneCase`

### Requirement: The report case types are offered to portaliq's report block (REQ-RWA-CT-003)

The citizen contribution SHALL declare, in `reportCaseTypes` (portaliq REQ-RWA-008), every current case type whose `portalReportDeclaration` names a custodian group, each as `{id, label, register, schema}`: the uuid of the version nothing supersedes, its title, and the register and schema the case type lives in. A case type without the declaration, and a superseded version, SHALL NOT be offered. The case type catalogue SHALL be read once per manifest, shared with the startable case types and the joint filings.

#### Scenario: An author places a report block
- GIVEN the case type "Melding van een vermoeden van een misstand" declares it takes reports, in versions 1 and 2 of which 2 is current
- AND "Omgevingsvergunning" declares nothing about reports
- WHEN portaliq reads dossiq's contribution
- THEN `reportCaseTypes` holds one entry, version 2 of "Melding van een vermoeden van een misstand" with dossiq's register and case type schema
- @e2e exclude a declaration read by portaliq's page designer; covered by PHPUnit `IntakeCaseTypesReportableTest::testOnlyTheCurrentDeclaringVersionIsOffered` and `PortalContributionProviderTest::testTheCitizenContributionOffersTheReportCaseTypes`

### Requirement: The reporter sees the case fields the case type declares (REQ-RWA-CT-004)

A case type that takes reports SHALL declare, in `portalReportDeclaration.reporterFields`, which case fields the reporter sees on the portal thread: `status`, the public step the case sits in, and `deadline`, the day the case is due. The citizen contribution SHALL name `reportThreadFacts` (portaliq REQ-RWA-003), the provider method portaliq calls with a report id, and that method SHALL answer only the declared fields of the case that report opened: nothing for a case type that declares none, and nothing for a report that opened no case.

#### Scenario: The reporter sees where the case stands
- GIVEN "Melding van een vermoeden van een misstand" declares `reporterFields: ["status"]`
- AND a report opened a case that sits in the step "In behandeling"
- WHEN the reporter opens the thread with the code
- THEN portaliq shows "In behandeling" as the pill beside the subject, and no other case field
- @e2e exclude a declaration read across two apps; covered by PHPUnit `PortalReportFactsTest` and portaliq `ReportThreadFactsTest`
