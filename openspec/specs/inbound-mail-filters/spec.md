---
status: done
status-note: Synced 2026-11-24 from the archived change inbound-mail-filters; the e2e scenarios are written and run in the nightly.
---
# inbound-mail-filters Specification

## Purpose
Defines how dossiq takes in mail it can trust: it reads the account Nextcloud Mail holds (no IMAP password in dossiq), filters bounces, auto-replies, out-of-office answers, its own notification loops, junk and blocked senders before a message can open or join a case, logs every verdict so a wrong one can be found and corrected, and sends case mail through the picked Mail account so it is filed in that account's sent folder.

## Requirements

### Requirement: Intake reads the account Nextcloud Mail holds (REQ-IMF-01)

dossiq SHALL read inbound mail from a Nextcloud Mail account an
administrator selects, through one gateway class. dossiq SHALL NOT open an
IMAP connection, SHALL NOT store a mailbox password, and SHALL NOT
implement an OAuth 2.0 flow. Upgrading SHALL delete any stored
`email_imap_password`. When Nextcloud Mail is absent, intake SHALL report
that it is unavailable and SHALL NOT throw on the scheduled run.

#### Scenario: an administrator picks the account instead of typing a password
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a Nextcloud Mail account the instance can reach
- **WHEN** an administrator opens the dossiq mail settings
- **THEN** they SHALL pick that account
- **AND** no password field SHALL be offered

#### Scenario: the stored password is deleted on upgrade
@e2e exclude An upgrade step, not a browser act; covered by tests/Unit/Repair/RetireImapCredentialsTest.php.

- **GIVEN** an instance carrying `email_imap_password`
- **WHEN** the upgrade runs
- **THEN** the value SHALL be removed

#### Scenario: only one file names the Mail app
@e2e exclude drift: no test can assert this, because it is not true of the code. `OCA\Mail` symbols appear in nine files, the gateway NextcloudMailGateway and its helpers under lib/Service/Email (MailServices, MailOutboxDelivery, MailSenderChecks, MailEntityValues, MailMessageCalls, ConnectedMessageReader, MailDraftHandoff) and lib/Listener/NewMessagesSynchronizedListener. The scenario wants rewording (for example: only lib/Service/Email and the sync listener) by whoever owns the spec, before an architecture test can hold it

- **GIVEN** the dossiq tree
- **WHEN** it is read for `OCA\Mail` symbols
- **THEN** they SHALL appear in the gateway class only

#### Scenario: intake is unavailable rather than broken when Mail is gone
@e2e exclude Needs the Mail app disabled under the suite; covered by tests/Unit/Service/Email/InboundMailIntakeTest.php and NextcloudMailGatewayTest.php.

- **GIVEN** an instance where the Mail app is disabled
- **WHEN** the intake run fires
- **THEN** it SHALL report intake unavailable
- **AND** it SHALL NOT throw

### Requirement: Every message walks a declared filter pipeline (REQ-IMF-02)

Every inbound message SHALL pass a pipeline of named filters in a declared
order before it can become a case. Each filter SHALL answer `accept`,
`reject`, `quarantine`, `forward` or `pass`. dossiq SHALL record the
filter that decided and its reason. A message reaching the end of the
pipeline with no decision SHALL be accepted.

#### Scenario: an auto-reply does not open a case
@e2e exclude Needs a mail server to deliver one; covered by tests/Unit/Service/Email/FilterPipelineTest.php.

- **GIVEN** a message carrying an out-of-office auto-submitted header
- **WHEN** intake runs
- **THEN** no case SHALL be created
- **AND** the intake log SHALL name the filter that decided

#### Scenario: a bounce does not open a case
@e2e exclude Needs a mail server to generate one; covered by tests/Unit/Service/Email/FilterPipelineTest.php.

- **GIVEN** a permanent delivery failure notification
- **WHEN** intake runs
- **THEN** no case SHALL be created

#### Scenario: our own notification coming back does not open a case
@e2e exclude Needs a mail server to deliver it back; covered by tests/Unit/Service/Email/FilterPipelineTest.php.

- **GIVEN** a message dossiq itself sent, delivered back to the intake folder
- **WHEN** intake runs
- **THEN** no case SHALL be created
- **AND** no loop SHALL start

#### Scenario: a message nothing objects to is accepted
@e2e exclude Needs a mail server to deliver one; covered by tests/Unit/Service/Email/FilterPipelineTest.php.

- **GIVEN** a message no filter decides on
- **WHEN** intake runs
- **THEN** it SHALL be accepted and offered to case matching

### Requirement: Bounce and move are named, recorded acts (REQ-IMF-03)

dossiq SHALL offer `bounce`, which sends a message on to another address
with its original intact, and `move`, which files it in another folder of
the same account. A bounce SHALL record the address it went to and the
reason. A bounce SHALL NOT create a case and SHALL NOT reject the message
back to its sender.

#### Scenario: a misdirected aanvraag is sent on, per Awb 2:3
@e2e exclude covered by tests/Unit/Service/Email/BounceActionTest.php::testAMisdirectedAanvraagIsSentOnAndRecorded and ::testABounceCreatesNoCase (phpunit)

- **GIVEN** a message for another administrative body
- **WHEN** a handler bounces it to that body's address
- **THEN** the original SHALL be forwarded intact
- **AND** the forwarding SHALL be recorded with the address and the reason
- **AND** no case SHALL exist for it

#### Scenario: a bounce is not a rejection
@e2e exclude covered by tests/Unit/Service/Email/BounceActionTest.php::testABounceIsNotARejection (phpunit)

- **GIVEN** a bounced message
- **WHEN** the sender's mailbox is read
- **THEN** no delivery failure SHALL have been sent to them

#### Scenario: a message is filed in another folder
@e2e exclude Needs a mail account with folders; covered by tests/Unit/Service/Email/BounceActionTest.php.

- **GIVEN** an account with a second folder
- **WHEN** a message is moved to it
- **THEN** it SHALL be in that folder on the mail server

### Requirement: Nothing is dropped (REQ-IMF-04)

A message that matches no case and no case type SHALL land in an intake
inbox carrying its verdict. dossiq SHALL NOT discard an inbound message,
and SHALL NOT leave one unaccounted for.

#### Scenario: an unmappable request is waiting for somebody
@e2e exclude Needs intake to run over a mailbox; covered by tests/Unit/Service/Email/InboundMailIntakeTest.php.

- **GIVEN** a message matching no case and no case type
- **WHEN** intake runs
- **THEN** it SHALL appear in the intake inbox with its verdict

#### Scenario: every processed message is accounted for
@e2e exclude Needs a delivered batch; covered by tests/Unit/Service/Email/InboundMailIntakeTest.php.

- **GIVEN** a batch of inbound messages
- **WHEN** intake has run
- **THEN** every message SHALL be a case, a bounce, an inbox entry or a recorded refusal

### Requirement: Every message carries four authentication results (REQ-IMF-05)

dossiq SHALL record an SPF, a DKIM, a DMARC and a threading result on
every inbound message. Each SHALL be `pass`, `fail`, `none` or
`unavailable`. SPF and DMARC SHALL be read from the message's
authentication-results header and SHALL be `unavailable` when it is
absent. DKIM SHALL come from Nextcloud Mail's DKIM service. dossiq SHALL
NOT report `unavailable` as `pass`.

#### Scenario: an unsigned message is not reported as authenticated
@e2e exclude covered by tests/Unit/Service/Email/AuthenticationVerdictTest.php::testAnUnsignedMessageIsNotReportedAsAuthenticated (phpunit)

- **GIVEN** a message with no authentication-results header
- **WHEN** intake runs
- **THEN** the SPF and DMARC results SHALL be `unavailable`
- **AND** neither SHALL be `pass`

#### Scenario: a signed message passes
@e2e exclude covered by tests/Unit/Service/Email/AuthenticationVerdictTest.php::testASignedMessagePasses (phpunit)

- **GIVEN** a message whose headers carry SPF pass, DKIM pass and DMARC pass
- **WHEN** intake runs
- **THEN** three results SHALL be `pass`

### Requirement: A threading claim is checked against this account (REQ-IMF-06)

When a message carries `In-Reply-To` or `References`, dossiq SHALL check
whether any referenced message id is held by this account. The threading
result SHALL be `pass` on a match, `fail` when a reference is present and
matches nothing, and `none` when no threading header is present. dossiq
SHALL NOT link a message to a case on a subject tag alone when its
threading result is `fail`.

#### Scenario: a forged reference does not reach somebody else's case
@e2e exclude Needs a forged message delivered; covered by tests/Unit/Service/Email/ThreadingCheckTest.php and InboundMailIntakeTest.php.

- **GIVEN** a message whose `In-Reply-To` names a message id this account never held
- **AND** whose subject carries another person's case tag
- **WHEN** intake runs
- **THEN** the threading result SHALL be `fail`
- **AND** the message SHALL NOT be linked to that case

#### Scenario: a genuine reply reaches its case
@e2e exclude Needs a threaded reply delivered; covered by tests/Unit/Service/Email/ThreadingCheckTest.php and InboundMailIntakeTest.php.

- **GIVEN** a reply to a message this account sent about a case
- **WHEN** intake runs
- **THEN** the threading result SHALL be `pass`
- **AND** the message SHALL be linked to that case

#### Scenario: a first message makes no threading claim
@e2e exclude covered by tests/Unit/Service/Email/ThreadingCheckTest.php::testAFirstMessageMakesNoThreadingClaim (phpunit)

- **GIVEN** a message with no threading header
- **WHEN** intake runs
- **THEN** the threading result SHALL be `none`
- **AND** it SHALL NOT be treated as a failure

### Requirement: Each case type decides what a failed verdict means (REQ-IMF-07)

A case type SHALL declare its intake policy for a failing authentication
verdict: `accept`, `quarantine` or `refuse`. The default SHALL be
`quarantine`. A quarantined message SHALL be releasable by a named role
and SHALL NOT be deleted. A refusal SHALL be recorded and SHALL tell the
sender.

#### Scenario: a bezwaar from an unauthenticated sender waits for a human
@e2e exclude covered by tests/Unit/Service/Email/InboundMailIntakeTest.php::testTheDefaultPolicyHoldsTheMessageForAPerson and tests/Unit/Service/Email/IntakePolicyCaseTypeTest.php::testAnUnknownOrAbsentDeclarationQuarantines (phpunit)

- **GIVEN** a bezwaar case type with the default policy
- **AND** a message whose DMARC result is `fail`
- **WHEN** intake runs
- **THEN** the message SHALL be quarantined
- **AND** no case SHALL be created yet

#### Scenario: a melding from an unauthenticated sender is normal
@e2e exclude covered in part by tests/Unit/Service/Email/IntakePolicyTest.php::testAMeldingFromAnUnauthenticatedSenderIsNormal (a case type declaring `accept` answers accept for a failed DMARC result); the case being created from the message is not asserted here (phpunit)

- **GIVEN** a melding case type declaring `accept`
- **AND** a message whose DMARC result is `fail`
- **WHEN** intake runs
- **THEN** a case SHALL be created
- **AND** the verdict SHALL be recorded on it

#### Scenario: a released message becomes a case
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a quarantined message
- **WHEN** the intake role releases it
- **THEN** a case SHALL be created
- **AND** the release SHALL be recorded with the person who made it

### Requirement: The intake log holds the original and the verdict (REQ-IMF-08)

dossiq SHALL keep a readable log of every message the mailbox processed,
holding its original source, its authentication results, the filter that
decided, the verdict, and the case it became or the reason it did not. The
log SHALL be readable only by the role that runs intake and SHALL obey the
case type's retention rule.

#### Scenario: somebody says they mailed us
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a message processed last week that became no case
- **WHEN** the intake role searches the log by sender
- **THEN** the message SHALL be found with its original and its reason

#### Scenario: the log is not readable by everyone
@e2e exclude covered by tests/Unit/Controller/MailIntakeControllerTest.php::testEveryEndpointRefusesAReaderWithoutTheIntakeRole (phpunit): every intake-log endpoint answers 403 to a caller without the intake role; it fails when the role check is removed

- **GIVEN** a user without the intake role
- **WHEN** they open the intake log
- **THEN** access SHALL be refused

### Requirement: Who may open a case by mail is administered (REQ-IMF-09)

dossiq SHALL read Nextcloud Mail's trusted-sender list as its allow half,
and SHALL hold its own block list for senders who may not open a case.
Blocking a sender in dossiq SHALL NOT change whether that sender can mail
anyone else on the instance. Every block decision SHALL be recorded in the
intake log.

#### Scenario: a blocked sender opens no case
@e2e exclude covered by tests/Unit/Service/Email/FilterPipelineTest.php::testABlockedSenderOpensNoCase and tests/Unit/Service/Email/InboundMailIntakeTest.php::testARejectedMessageIsRecordedAsRefused (phpunit)

- **GIVEN** a blocked sender address
- **WHEN** a message arrives from it
- **THEN** no case SHALL be created
- **AND** the block SHALL be recorded in the log

#### Scenario: blocking in dossiq does not block the mailbox

- **GIVEN** a sender blocked in dossiq
- **WHEN** they mail a colleague on the same instance
- **THEN** that message SHALL be unaffected
- @e2e exclude covered by tests/Unit/Service/Email/SenderBlocklistTest.php::testBlockingInDossiqDoesNotBlockTheMailbox (phpunit)

### Requirement: A junk verdict comes from a rule somebody can read (REQ-IMF-10)

A message classified as junk SHALL carry the rule that classified it, and
an administrator SHALL be able to read that rule. A person SHALL be able
to mark a message as junk or as not junk, and that SHALL be recorded.

#### Scenario: an administrator reads why a message was junked
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a message classified as junk
- **WHEN** an administrator opens it in the intake log
- **THEN** the rule that classified it SHALL be named

#### Scenario: a person corrects a wrong junk verdict
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a message wrongly classified as junk
- **WHEN** the intake role marks it as not junk
- **THEN** it SHALL re-enter the pipeline
- **AND** the correction SHALL be recorded

### Requirement: Outbound mail leaves through the same account, with no dossiq credential (REQ-IMF-11)

Which transport each kind of outbound mail leaves through SHALL be
configuration (`mail_transport_by_kind`, decisions 165 and 182), not code:
`mail-account` sends through a Nextcloud Mail account an administrator
selected, using that account's own authentication, through Nextcloud
Mail's outbox; `imailer` sends through Nextcloud's IMailer with the RFC 8058
`List-Unsubscribe` headers. With nothing configured, a message a handler
writes about a case (`case-mail`) SHALL leave through the Mail account, and
notices and other service mail (`notice`, `service`) SHALL leave through
IMailer, because Nextcloud Mail takes no custom header. A message sent
through the Mail account SHALL carry its unsubscribe link in the body. An
unknown configured value SHALL keep the default rather than send nothing.
dossiq SHALL NOT store an SMTP password, SHALL NOT implement an OAuth 2.0
flow for sending, and SHALL NOT open its own SMTP connection. Upgrading
SHALL delete any stored outbound mail credential. A sent case mail SHALL
be filed in the account's sent folder. Where the account cannot be
reached, sending SHALL report unavailable and SHALL NOT silently drop the
message. When Nextcloud Mail accepts custom headers, all mail moves to the
Mail account (decision 147, change
`case-mail-through-the-mail-account-with-rfc-8058`).

#### Scenario: nothing in dossiq holds a sending password
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** the dossiq mail settings
- **WHEN** an administrator opens them
- **THEN** no outbound password field SHALL be offered

#### Scenario: a case mail goes out on the account's own authentication
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a selected Nextcloud Mail account on a modern authentication grant
- **WHEN** dossiq sends a message about a case
- **THEN** it SHALL be sent through that account
- **AND** dossiq SHALL NOT have performed an authentication of its own

#### Scenario: sent mail is filed in the mailbox
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a message dossiq sent about a case
- **WHEN** the account's sent folder is read
- **THEN** the message SHALL be in it

#### Scenario: the stored SMTP credential is deleted on upgrade
@e2e exclude covered by tests/Unit/Service/Email/OutboundThroughMailAccountTest.php::testTheStoredSmtpCredentialIsDeletedOnUpgrade (phpunit)

- **GIVEN** an instance carrying a stored outbound mail credential
- **WHEN** the upgrade runs
- **THEN** the value SHALL be removed

#### Scenario: an unreachable account does not lose the message
@e2e exclude Needs a Mail account whose server is down under the suite; covered by tests/Unit/Service/Email/OutboundThroughMailAccountTest.php and tests/Unit/Controller/EmailControllerTest.php.

- **GIVEN** an account dossiq cannot reach
- **WHEN** a case message is sent
- **THEN** sending SHALL report unavailable
- **AND** the message SHALL stay queued and visible on the case

#### Scenario: a term notice keeps its unsubscribe headers
@e2e exclude covered by tests/Unit/Service/Term/TermNoticeDeliveryTest.php::testADueReminderIsMailedOnceWithTheUnsubscribeLink (phpunit)

- **GIVEN** a term notice or other service mail
- **WHEN** dossiq sends it
- **THEN** it SHALL leave through Nextcloud's IMailer
- **AND** it SHALL carry the RFC 8058 `List-Unsubscribe` and `List-Unsubscribe-Post` headers

#### Scenario: the transport of a kind is configuration
@e2e exclude covered by tests/Unit/Service/Email/OutboundThroughMailAccountTest.php::testAKindConfiguredToTheMailerLeavesThroughIt (phpunit)

- **GIVEN** `mail_transport_by_kind` sets `case-mail` to `imailer`
- **WHEN** a handler sends a case mail
- **THEN** it SHALL leave through Nextcloud's IMailer from the configured sender address
- **AND** nothing SHALL be handed to the Mail account

### Requirement: A team's mail carries that team's sender identity (REQ-IMF-12)

A case type SHALL be able to declare which mail account a team's case
messages leave from, so a message about a bezwaar can carry Juridische
Zaken as its sender rather than one instance-wide address. The declared
account SHALL be one an administrator selected in Nextcloud Mail. Where
the declared account does not resolve, publishing the case type SHALL be
refused, naming the account. dossiq SHALL NOT set a From address that no
selected account holds.

#### Scenario: a bezwaar goes out from Juridische Zaken
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a case type declaring the Juridische Zaken account
- **WHEN** dossiq sends a message about a case of that type
- **THEN** it SHALL be sent from that account

#### Scenario: a case type with no declaration uses the default account
@e2e tests/e2e/inbound-mail-filters.spec.ts

- **GIVEN** a case type declaring no account
- **WHEN** a message about it is sent
- **THEN** the instance default account SHALL be used

#### Scenario: an unresolvable account refuses publication
@e2e exclude covered by tests/Unit/Service/Email/SenderIdentityPerCaseTypeTest.php::testAnUnresolvableAccountRefusesPublication (phpunit)

- **GIVEN** a case type declaring an account that does not resolve
- **WHEN** it is published
- **THEN** publication SHALL refuse
- **AND** it SHALL name the account

#### Scenario: dossiq does not forge a sender
@e2e exclude HTTP contract: the refusal (422 sender-not-held) is the send endpoint's answer to a From no account holds; no page lets a user type a From, so a browser cannot ask for one. Asserted over HTTP in tests/e2e/inbound-mail-filters.spec.ts and in SenderIdentityPerCaseTypeTest.

- **GIVEN** a From address no selected account holds
- **WHEN** dossiq is asked to send from it
- **THEN** it SHALL be refused
