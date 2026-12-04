# Proposal: message-template-sent-on-its-moment

## Why

`case-type-messages-moment-channel` (archived 2026-12-04) gave a message template a `moment` (case-received,
status-changed, information-requested, term-extended, decision-made, case-closed) and a `channel`
(mailbox-then-email, mailbox, email, portal, post), and board DqCaseType's "Berichten aan de aanvrager" table reads
them. It left sending out on purpose: a template still only prefills a Nextcloud Mail draft, so the table says when a
message goes out while nothing sends it. A handler reads the table as a promise the case type does not keep.

## What changes

- When a case reaches a template's moment, the case type's active template with that moment is sent to the
  applicant through its channel, once per case and moment, and filed on the case as an outgoing message.
- Sending reuses what exists: the transition action `SendTemplateMessageHandler` and the case mail path through the
  Mail account; the moment is mapped to the case events dossiq already emits. No procedure names in code.
- An applicant who opted out of non-statutory messages receives only what the law requires, as the table's note says.

## What already sends on a moment (read before building)

Three senders exist, each with its own idea of a moment; this change joins them rather than adding a fourth:

- `AcknowledgementService` owns the statutory receipt (`CaseTypeAcknowledgement::MOMENT_RECEIVED`), queued by
  `AcknowledgementOnCreateListener`.
- `Notification\ApplicantMessage` sends what a case type declares in `notificationMoments` (switched on per moment),
  used by `Intake\AdmissibilityJudgement`; it never fails the act that asked for it.
- `Notification\RequesterNoticeSender` sends the term notices (`MOMENTS`, REQ-WRN-006).

So the likely shape: an emailTemplate's `moment` names which template `ApplicantMessage` renders for a declared
`notificationMoments` entry, and the receipt keeps its own path. Map the six emailTemplate moments onto those names.

## Not decided here

Which moments are statutory (and so sent despite an opt-out), and whether a template without a channel falls back to
e-mail, are product questions for the build; the build records the answer as a DECISION line.

## Reach

PHP: a listener per case event or one dispatcher, `SendTemplateMessageHandler`. No schema change: the moment and
channel exist on emailTemplate 1.3.0.
