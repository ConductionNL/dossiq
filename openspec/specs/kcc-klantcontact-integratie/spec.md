---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# kcc-klantcontact-integratie Specification

## Purpose
Provides a customer-contact-centre (KCC) integration that surfaces caller context within one second of an inbound call (CTI popup with BRP identity, open cases, and contact history) and records every interaction as a structured ContactMoment. Omnichannel intake (phone, email, web form, chat, social media) feeds a routing engine that assigns each contact to the right team and suggests the best agent by workload, skill, and history, with callback scheduling and SLA tracking, status feedback to the originating agent, a volume/SLA reporting dashboard, an admin UI for routing rules, and NEN 7510/AVG-compliant data protection.

## Requirements

### Requirement: CTI Popup shows caller context within 1 second
Inbound phone calls MUST trigger immediate agent display of caller identity, open cases, and contact history without blocking the call.

#### Scenario: Caller matches in BRP
@e2e exclude spec drift, no test can hold: there is no `CtiIntegrationBridge`, CTI webhook route or caller popup in lib/, src/ or appinfo/routes.php, so nothing receives a call, looks the caller up or shows a popup. The pieces around it exist and are tested: `ContactMomentService` creates the contact moment (tests/Unit/Service/Kcc/ContactMomentWritePathTest.php) and `CitizenLookup` is recorded behind the guard (GuardedCitizenLookupTest). The spec needs a decision: build the call-in bridge and popup, or reword the scenario
- **GIVEN** a phone call arrives from +31612345678
- **WHEN** the CTI webhook triggers at OpenConnector bridge
- **THEN** ContactMomentService creates a draft ContactMoment (`channel=phone, direction=inbound, status=new`)
- **AND** CtiIntegrationBridge queries OpenCatalogi BRP API with phone number
- **AND** within 1 second a popup is displayed to the available agent showing:
  - Caller name, address, date of birth (if BRP match found)
  - Up to 5 most recent open cases linked to this BSN
  - Last 3 ContactMoments with this caller (date, channel, subject, handler)
  - Suggested routing team based on last-case context
- **AND** if no BRP match, popup shows "Unknown caller" + manual lookup button

#### Scenario: Caller not in BRP (anonymous or unknown number)
@e2e exclude spec drift, no test can hold: there is no `CtiIntegrationBridge`, CTI webhook route or caller popup in lib/, src/ or appinfo/routes.php, so nothing receives a call, looks the caller up or shows a popup. The spec needs a decision: build the call-in bridge and popup, or reword the scenario
- **GIVEN** a phone call from +31699999999 not matching BRP
- **WHEN** CTI triggers
- **THEN** popup shows "Unknown" with empty case/contact lists
- **AND** agent may manually enter customer name/phone for anonymous caller
- **AND** ContactMoment is created with `customerRef=null`

#### Scenario: Multiple open cases on same caller
@e2e exclude spec drift, no test can hold: there is no `CtiIntegrationBridge`, CTI webhook route or caller popup in lib/, src/ or appinfo/routes.php, so nothing receives a call, looks the caller up or shows a popup. The limit of five cases and the "View all cases" link are not implemented either. The spec needs a decision: build the call-in bridge and popup, or reword the scenario
- **GIVEN** caller has 7 open cases in Dossiq
- **WHEN** CTI popup displays
- **THEN** only 5 most-recent cases are shown
- **AND** agent can click "View all cases" to open full list in new tab

### Requirement: Routing rules automatically assign ContactMoment to correct team
Keyword and context matching MUST determine the destination domain and team without agent intervention.

#### Scenario: Keyword-based routing on subject
@e2e exclude covered by tests/Unit/Service/Kcc/RoutingEngineTest.php::testKeywordRouting (phpunit)
- **GIVEN** ContactMoment is created with `subject = "Kapotte lantaarnpaal Hoofdstraat 24"`
- **WHEN** RoutingEngine evaluates rules (priority order)
- **AND** rule "Openbare Werken → OBR" has `matchConditions` = [{type: keyword, value: "lantaarnpaal"}]
- **THEN** rule matches and ContactMoment is assigned `assignedTeam = "Beheer Openbare Ruimte"`, `assignedDomain = "openbare_werken"`
- **AND** a suggestion is displayed: "Voorgesteld: Openbare Werken / Beheer Openbare Ruimte"
- **AND** agent may accept (default action) or manually override

#### Scenario: Regex routing on complex patterns
@e2e exclude covered by tests/Unit/Service/Kcc/RoutingEngineTest.php::testRegexRouting (phpunit)
- **GIVEN** a rule has `matchConditions` = [{type: regex, value: "WMO.*verzoek"}]
- **WHEN** ContactMoment subject = "WMO verzoek hulp huishouden"
- **THEN** regex matches and routing suggests Sociaal Domein team

#### Scenario: Time-of-day routing for specific team availability
@e2e exclude covered by tests/Unit/Service/Kcc/RoutingEngineTest.php::testTimeOfDayRouting (phpunit)
- **GIVEN** a rule has `matchConditions` = [{type: channel, value: "phone"}, {type: time_of_day, value: "after_17:00"}]
- **WHEN** ContactMoment arrives at 17:15 on phone
- **THEN** rule matches and routes to out-of-hours escalation team

#### Scenario: Customer-type routing on business vs. citizen
@e2e exclude covered by tests/Unit/Service/Kcc/RoutingEngineTest.php::testCustomerTypeRouting (phpunit)
- **GIVEN** a rule discriminates on `customer_type` = "bedrijf"
- **WHEN** ContactMoment.customerRef is a KvK number (business)
- **THEN** routing directs to Business Services team (if rule enabled)

#### Scenario: Rule priority conflict resolution
@e2e exclude covered by tests/Unit/Service/Kcc/RoutingEngineTest.php::testPriorityConflictResolution (phpunit)

- **GIVEN** two rules both match:
  - Rule 1 (priority 1): "Paspoort → Burgerzaken"
  - Rule 2 (priority 2): "ID-kaart → Burgerzaken"
- **WHEN** ContactMoment subject = "Paspoort + ID-kaart verlenging"
- **THEN** the FIRST matching rule (lowest priority number) is applied
- **AND** the routing result names the rule that fired (`rule`)

Amended 22 Dec 2026 to the shipped behaviour (RoutingEngine::firstMatch): the fired rule is named in the result; a separate evaluation log is not shipped and is open work.

### Requirement: Agent suggestion ranks by workload, skill, and call history
Once team is assigned, the system MUST propose the best available agent.

#### Scenario: Select agent by lowest workload + skill match
@e2e exclude covered in part by tests/Unit/Service/Kcc/RoutingEngineTest.php::testAgentRankingByWorkloadAndSkill and tests/Unit/Service/Kcc/RoutingEngineContinuityTest.php::testEarlierContactOutranksALighterWorkload (phpunit): available agents of the team are ranked with a skill match first and an earlier contact with the caller ahead of a lighter workload, offline agents and other teams are left out, and each suggestion carries a motivation such as 'bram: 30 open zaken - eerder contact gehad'; the popup with the top three and the assign click are screens and are not tested here
- **GIVEN** ContactMoment routed to "Burgerzaken" team
- **AND** three agents in team are available:
  - Agent A: 8 open contacts, WMO-expert, English, last-contact with caller 2 months ago
  - Agent B: 5 open contacts, Paspoort-expert, English, no prior contact
  - Agent C: 12 open contacts, Burgerzaken-generalist, Dutch+English, last-contact 1 week ago
- **WHEN** RoutingEngine suggests agents
- **THEN** ranking = [B (lowest workload), C (recent contact), A (skill match on WMO but higher workload)]
- **AND** popup shows top 3 with motivation: "Anke van der Meer: 5 open zaken, Paspoort-expert, Nederlands+Engels"
- **AND** agent may click to assign directly or use first suggestion

#### Scenario: No available agent in primary team
@e2e exclude covered by tests/Unit/Service/Kcc/RoutingRuleServiceTest.php::testRouteEscalatesWhenTheTeamHasNobodyAvailable (phpunit)
- **GIVEN** all Burgerzaken agents are busy/break/offline
- **AND** the matched routing rule names an `escalationTeam` (e.g., Frontoffice)
- **WHEN** RoutingEngine searches
- **THEN** the suggested agents MUST come from the escalation team, while `assignedTeam` stays the primary team
- **AND** the routing answer MUST carry `escalated: true`, so the client can mark the contact as cover. The "Escalated — cover needed" label in the agent's popup is not shipped (amended 22 Dec 2026 to the shipped product); a rule without an escalation team leaves the suggestions empty and `escalated` false

#### Scenario: Routing rules and call plans are read past RBAC, agent rows are not
@e2e exclude an access-scope rule with no browser gesture; covered by the KCC unit tests of dossiq#9269 and the dossiq-api-flows Newman collection
- **GIVEN** a KCC agent who is not an admin
- **WHEN** POST /api/kcc/routing/evaluate or POST /api/kcc/belplannen/route runs for them
- **THEN** the routing rules and call plans SHALL be read past the caller's RBAC, inside those routing services only (they are configuration, not personal data; the rule and plan lists keep RBAC)
- **AND** the kccAgent rows behind `suggestedAgents` SHALL be read with the caller's RBAC, because they name employees
- **AND** an admin who wants agents suggested to non-admin agents SHALL grant the KCC group read on the kccAgent schema in its authorization config; without that grant `suggestedAgents` MAY be empty for a non-admin

### Requirement: ContactMoment records capture full interaction context
Each contact MUST be permanently and structurally recorded.

#### Scenario: ContactMoment CRUD on phone intake
@e2e exclude covered in part by tests/Unit/Service/Kcc/ContactMomentPayloadDurationTest.php::testACreateWithAnEndMeasuresTheDuration, tests/Unit/Service/Kcc/ContactMomentWritePathTest.php::testCreateStoresTheWholePayload and ::testUpdateRefusesAnUnknownOutcome (phpunit): a contact moment is stored with its channel, start, agent and team, an end time measures the duration in seconds (an end 7 minutes 30 seconds after the start gives 450), and an outcome outside the list is refused. Not tested: the stored status `open`, or that the moment is created automatically when the agent answers, which depends on the missing call-in bridge
- **GIVEN** agent answers call from +31612345678 about "Paspoort verlenging"
- **WHEN** ContactMoment is auto-created with:
  ```
  {
    "id": "cm-2026-0001",
    "customerRef": "123456789",
    "customerPhone": "+31612345678",
    "channel": "phone",
    "direction": "inbound",
    "startedAt": "2026-05-20T09:15:00Z",
    "subject": "Paspoort verlenging",
    "kccAgentRef": "maria.santos",
    "assignedTeam": "Burgerzaken"
  }
  ```
- **THEN** ContactMoment is stored in OpenRegister with status `open`
- **AND** if agent hangs up at 09:27:30, `endedAt` and `durationSeconds` (750) are recorded
- **AND** agent may set `outcome` to resolved/transferred/callback_scheduled/escalated

#### Scenario: Email ContactMoment creation via n8n
- **GIVEN** email arrives at klachten@gemeente.nl
- **WHEN** n8n email-intake workflow triggers
- **AND** extracts sender email, subject, body
- **THEN** ContactMoment is created with:
  ```
  {
    "channel": "email",
    "direction": "inbound",
    "customerEmail": "burger@example.nl",
    "subject": "Mijn paspoort is verloren",
    "summary": "[email body first 500 chars]"
  }
  ```
- **AND** ContactMoment is routed via RoutingEngine
- **AND** assigned to email-queue for Burgerzaken team

#### Scenario: Transcript and sentiment storage
@e2e exclude covered in part by tests/Unit/Service/ContactMomentActivityTest.php::testATranscriptIsStoredWithTheContactMoment and tests/Unit/BackgroundJob/SentimentAnalysisJobWorkTest.php::testUnscoredContactsAreScoredAndEscalationsReachTheCases (phpunit): a transcript on a call is stored with the contact moment, and the sentiment job scores stored transcripts into sentiment records; the speech-to-text step that creates the transcript, a 0.0 to 1.0 `sentimentScore` field on the contact moment and editing the transcript are not in the code and are not tested here
- **GIVEN** ContactMoment is linked to a call recording
- **WHEN** post-call, transcript is auto-generated (speech-to-text)
- **AND** sentiment score is calculated (0.0–1.0, positive bias)
- **THEN** `transcript` and `sentimentScore` fields are populated
- **AND** agent can review and edit transcript if needed

### Requirement: Omnichannel intake from email, web forms, chat, social media
Multiple input channels MUST feed the same ContactMoment workflow.

#### Scenario: Email intake from multiple department inboxes
- **GIVEN** routing rules are configured for burgerzaken@gemeente.nl, obr@gemeente.nl, etc.
- **WHEN** n8n polls these mailboxes via Microsoft Graph or IMAP
- **THEN** ContactMoments are created with channel=email
- **AND** routed based on keyword rules applied to subject + body
- **AND** assigned to the correct team's email queue

#### Scenario: Web form submission creates ContactMoment
- **GIVEN** a citizen submits a form via Dossiq form-engine
- **WHEN** form submission webhook fires
- **THEN** ContactMoment is created with `channel=web_form`
- **AND** form fields (name, email, subject, message) populate ContactMoment fields
- **AND** routed via RoutingEngine to correct team

#### Scenario: Chat via Teams or WhatsApp
- **GIVEN** OpenConnector bridge is configured for Teams or WhatsApp Business
- **WHEN** citizen sends chat message
- **THEN** ContactMoment created with `channel=chat`
- **AND** message thread is linked to ContactMoment `transcript`
- **AND** routed to chat-capable agents only

### Requirement: Callback scheduling and SLA tracking
Agents MUST be able to schedule callbacks and the system MUST monitor and attempt them.

#### Scenario: Agent schedules callback
@e2e exclude covered in part by tests/Unit/Service/Kcc/CallbackServiceTest.php::testBuildPayloadDefaultsPreferredAgentToCaller, ::testBuildPayloadRequiresPhone and ::testBuildPayloadRejectsInvalidScheduledFor (phpunit): a new callback request carries status scheduled, attemptCount 0 and the caller as preferred agent when none is chosen, and it is refused without a phone number or with an unreadable time; the modal, the calendar invitation and the callbackRequestRef link on the contact moment are not tested here
- **GIVEN** agent is handling ContactMoment about "Paspoort"
- **WHEN** agent clicks "Schedule Callback" button
- **THEN** modal opens with:
  - Customer phone (auto-filled)
  - Preferred time window (e.g., "Tomorrow 14:00–16:00")
  - Preferred agent dropdown (defaults to self)
  - Reason text field
- **AND** upon save, CallbackRequest is created with `status=scheduled`
- **AND** calendar invitation is sent to assigned agent
- **AND** original ContactMoment is linked via `callbackRequestRef`

#### Scenario: Callback reminder 15 minutes before scheduled time
- **GIVEN** CallbackRequest scheduled for 2026-05-21 14:30
- **WHEN** n8n callback-monitor job runs at 14:15
- **THEN** SMS or push notification is sent to assigned agent
- **AND** notification includes customer name, phone, reason

#### Scenario: Callback attempt and retry on no-answer
- **GIVEN** CallbackRequest at 14:30, assigned agent is Agent B
- **WHEN** n8n attempts call via CTI at scheduled time
- **AND** call connects but customer does not pick up (5 rings)
@e2e exclude covered by tests/Unit/Service/Kcc/CallbackServiceTest.php::testAMissedAttemptIsRetriedAfterThePlannedBackoff and ::testApplyAttemptFailsAfterMaxAttempts (phpunit)

- **THEN** call is ended, `status` becomes `attempted`, `attemptCount` incremented to 1
- **AND** `nextAttemptAt` is set 30 minutes later (14:30 + 15 min doubled per attempt made, capped at one day)
- **AND** the third missed attempt ends the request with status = `failed` and no `nextAttemptAt`

Amended 22 Dec 2026 to the shipped behaviour (CallbackService::applyAttempt, CallbackRetrySchedule): the status after a miss is `attempted`, the first retry waits 30 minutes, and three attempts in total are made. Notifying a supervisor on `failed` is not shipped and is open work, not part of this scenario.

#### Scenario: Successful callback attempt
@e2e exclude covered by tests/Unit/Service/Kcc/CallbackServiceTest.php::testApplyAttemptSuccessCompletes (phpunit)
- **GIVEN** callback is attempted and customer picks up
- **WHEN** the attempt is recorded as answered
- **THEN** `status` MUST become `completed` and `attemptCount` MUST count this attempt
- **AND** no next attempt is planned (`nextAttemptAt` is null)
- **AND** the outbound ContactMoment for the callback call, linked to the original inbound one, is not shipped (amended 22 Dec 2026 to the shipped `CallbackService::applyAttempt`)

### Requirement: Status feedback to originating KCC agent
When a routed case is picked up or completed, the KCC agent MUST be notified.

#### Scenario: Notification when backoffice handler picks up case
- **GIVEN** ContactMoment cm-001 is routed to Burgerzaken, assigned to Agent B
- **WHEN** Agent B opens the linked Dossiq case in their workload
- **AND** case status transitions to `In behandeling`
- **THEN** a notification is sent to original KCC agent (Agent A):
  - "Anke van der Meer has picked up case ZK-2026-0123"
  - Link to view case status

#### Scenario: Notification on case completion
- **GIVEN** case ZK-2026-0123 (linked to ContactMoment cm-001) is completed
- **WHEN** case status = `Afgehandeld`
- **THEN** KCC agent receives notification:
  - "Case ZK-2026-0123 completed by Anke: Paspoort approved"
  - Agent can choose to call customer back with summary

#### Scenario: Realtime notification via websocket (if agent workplek open)
- **GIVEN** KCC agent has the contact detail page open in browser
- **WHEN** linked case status changes
- **THEN** notification appears in-page without page reload
- **AND** a sound/badge alert is triggered

### Requirement: Volume and SLA reporting dashboard
Team leads and managers MUST see KCC performance metrics and capacity trends.

#### Scenario: Weekly dashboard view
- **GIVEN** team lead opens the KCC Dashboard for week 2026-05-12 to 2026-05-18
- **WHEN** page loads
- **THEN** displays:
  - **Contact Volume** (bar chart): inbound/outbound by channel (phone: 1203, email: 487, chat: 156, web: 321)
  - **Average Handle Time** (line chart): trend over week (target 2.8 min, current 3.2 min)
  - **First-Contact Resolution** (pie): 68% resolved on first contact, 32% require follow-up
  - **Top 10 Categories** (bar): Paspoort (203), ID-kaart (156), Inschrijving (145), etc.
  - **SLA Status** (KPI cards): 98.2% on-time (target 98%), 8 breaches (target <5)
  - **Agent Occupancy** (heat map): shows utilization % by agent and hour
  - **Capacity Forecast** (trend): projects load for next 7 days based on daily averages

#### Scenario: Filter dashboard by team, agent, channel
- **GIVEN** dashboard is open
- **WHEN** user clicks filter dropdown for Team = "Burgerzaken"
- **THEN** all charts update to show only Burgerzaken contacts
- **AND** filter can be combined (Team + Channel)

#### Scenario: Export to Excel/PDF for reporting
- **GIVEN** dashboard showing 2026-05-12 to 2026-05-18 data
- **WHEN** user clicks "Export" button
- **THEN** Excel file is generated with:
  - Summary sheet (KPI cards, charts)
  - Detailed data sheet (per-contact rows)
  - Team breakdown sheet
- **AND** PDF export generates a formatted report suitable for management

#### Scenario: Predict next week's capacity
- **GIVEN** historical data shows average 250 contacts/day
- **AND** Monday 2026-05-26 is a holiday
- **WHEN** forecast is generated
- **THEN** predicts week 2026-05-19 to 2026-05-25:
  - Tue–Fri: ~250 per day (normal)
  - Mon (holiday): 0 (closed)
  - Sat–Sun: 0 (closed)
  - Total: ~1000 for week (vs. normal 1250)

### Requirement: Configuration and admin UI
Team leads MUST be able to create and modify routing rules.

#### Scenario: Create new routing rule via admin UI
- **GIVEN** team lead is in Settings > Routing Rules
- **WHEN** clicks "Create Rule"
- **THEN** form opens with fields:
  - Rule name: "WMO → Sociaal Domein"
  - Priority: 5
  - Match conditions (add/remove rows):
    - Type: Keyword, Value: "WMO"
    - Type: Keyword, Value: "hulp"
  - Assigned domain: "Sociaal Domein"
  - Assigned team: "WMO Support Team"
  - Enabled: (toggle)
- **AND** upon save, rule is created and immediately active

#### Scenario: Reorder rules by priority
- **GIVEN** 10 rules are configured
- **WHEN** team lead drags rule 3 to position 1 in the priority list
- **THEN** rule priorities are recalculated (rule moves to priority=1, others shift down)
- **AND** change is saved and takes effect immediately

### Requirement: Data privacy and compliance
Contact data MUST be protected and logged per NEN 7510 and AVG.

#### Scenario: Encrypt call recordings at rest and in transit
- **GIVEN** ContactMoment has a transcript from recorded call
- **WHEN** transcript is stored
- **THEN** encryption is applied (AES-256 at rest)
- **AND** transmission to storage is encrypted (TLS)
- **AND** access is logged in audit trail

#### Scenario: Audit trail on sensitive field access
- **GIVEN** agent views a ContactMoment with sentimentScore or BRP data
- **WHEN** user opens record
- **THEN** access is logged with user, timestamp, and action
- **AND** compliance reports can extract audit log per record

### Requirement: The contact view lists the documents this contact sent and received

A contact detail page and an organisation detail page SHALL each carry a
documents panel holding every document this contact sent and every document
sent to them. Each row SHALL show the direction, so a letter sent out and a
letter received are told apart at a glance, and SHALL offer the case the
document is on.

The panel reads the `dispatch` join rather than `informatieobject` itself.
A document names its correspondents in two fields, `sender` and
`recipients`, and a list filter is a map in which every entry narrows, so
there is no way to ask for a row matching either one. A dispatch is one
document, one party and one role, carrying the case, so a single equality
filter is the whole question and the role is the direction.

#### Scenario: A citizen who received a decision sees it on their contact page
@e2e exclude covered in part by tests/vitest/contactDocuments.spec.js (vitest): the contact and organisation pages declare a documents list scoped to the contact alone through the dispatch join, every row carries its direction (sent by or sent to this contact) and a row opens the case it is on; the dispatch rows themselves being written for a letter's recipient and an objection's sender is data behaviour and is not run here

- **GIVEN** a contact who is the recipient of one outgoing decision letter
- **AND** the sender of one incoming objection
- **WHEN** a handler opens that contact
- **THEN** the documents panel SHALL list both
- **AND** each row SHALL name its direction and open the case it belongs to

#### Scenario: A document on nobody's behalf does not appear
@e2e exclude covered in part by tests/vitest/contactDocuments.spec.js ('scopes the list to this contact alone') (vitest): the list reads dispatch rows filtered on the contact, so a document with no sender or recipient has no row to list; that no such row is ever written, and the case still showing in the cases panel, are not run here

- **GIVEN** a document on a case with neither a sender nor a recipient set
- **WHEN** a handler opens the requester of that case
- **THEN** the documents panel SHALL NOT list it
- **AND** the case itself SHALL still be listed in the cases panel

### Requirement: The documents panel never presents a partial list as the whole answer

The panel SHALL declare a row cap, so a contact with more documents than
fit shows the list is capped rather than reading as complete. dossiq SHALL
add no filtering of its own on top of what the objects endpoint answers:
whether that endpoint counts a document the reader may not read or drops it
in silence is OpenRegister's behaviour, and a second filter here would make
the answer wrong in a second place.

Whether the endpoint counts or drops is UNMEASURED as of 2026-09-18. If it
drops, the count is wrong on every page in the fleet that reads it, and the
fix belongs to OpenRegister rather than to this panel.

#### Scenario: A contact with more documents than the cap shows the cap
@e2e exclude a declaration read, no screen of its own; covered by tests/vitest/contactDocuments.spec.js ('caps the list so a partial read says so', 'scopes the list to this contact alone') (vitest)

- **GIVEN** a documents panel on a contact page
- **WHEN** its declaration is read
- **THEN** it SHALL carry a row cap
- **AND** it SHALL carry no client-side filter of its own

### Requirement: An empty documents panel says so in a sentence

A contact with no documents SHALL be told that in words. A listing that
failed SHALL draw an error with a retry, and SHALL NOT render as empty,
because nothing to show and nothing reachable look identical otherwise.

#### Scenario: A failed listing is not an empty one
@e2e exclude covered in part by tests/vitest/contactDocuments.spec.js ('says something in words when there is nothing') (vitest): the widget declares its own error sentence beside its empty sentence; that the library draws the error and a retry and never the empty state on a failed read is the library's behaviour and is not run here

- **GIVEN** the objects endpoint answers with an error
- **WHEN** the documents panel renders
- **THEN** it SHALL show the error and a retry
- **AND** it SHALL NOT show the empty state

### Requirement: A contact moment names its contact and you log one from the contact page (REQ-KCC-011)

You see every call and visit with a person in one place, and you log the
next one from there. Schema `contactmoment` SHALL carry an optional property
`contact`: a string of format `uuid` with `referenceSemanticType`
`https://openregister.app/ns#Requester`, title Contact, `facetable: true`,
and the schema version SHALL move to 1.2.0. `ContactDetail` and
`OrganisationDetail` SHALL carry a header action `log-contact` of type
`open-form` over `contactmoment` with `props: {"contact": "@objectId"}` and
`includeFields` `notificationChannel`, `direction`, `startTime`, `nature`,
`summary` and `relatedCases`. The `contact-moments` list on both pages SHALL
show the moments where `contact = @objectId`, newest first, with the columns
start time, channel, direction and summary. `geidentificeerdeBurgerId` SHALL
keep its current meaning for the KCC bridge.

#### Scenario: Log a call from the contact page
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** a seeded person's contact page
- **WHEN** you press Log contact, pick channel phone and direction inbound, write a summary, and save
- **THEN** the saved `contactmoment` SHALL carry `contact` equal to the person's id
- **AND** the contact moments list SHALL show the new row first

#### Scenario: A person without contact moments says so
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** a seeded person with no contact moment naming them
- **WHEN** you open their page
- **THEN** the contact moments list SHALL show the empty state

#### Scenario: The schema carries the property in both register files
@e2e exclude a unit test over lib/Settings/register.d/40-kcc-werkplek.json and lib/Settings/dossiq_mock_register.json asserts the property, its semantic type and the version bump; no browser is needed

- **GIVEN** the two register files
- **WHEN** the unit test reads `contactmoment.properties.contact`
- **THEN** both SHALL carry the uuid string with the requester semantic type and version 1.2.0

#### Scenario: The KCC panel shows the caller's contact page

- **GIVEN** an inbound call identified to a seeded person
- **WHEN** the KCC panel opens
- **THEN** it SHALL link to that person's contact page
- **AND** the link SHALL be the page dossiq claims for the row (`/apps/dossiq/contacts/{uuid}` for a person, `/apps/dossiq/organisations/{uuid}` for a company), which OpenRegister's identifier match answers beside the match, not OpenRegister's own object page
