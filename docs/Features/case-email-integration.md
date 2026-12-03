# Case Email Integration

A mail that belongs on a case ends up on it from Nextcloud Mail, where you read
it. You don't download the mail and upload it again. The message and its
attachments become documents of the case.

## From a mail in Nextcloud Mail

Open a mail in Nextcloud Mail and press **Connections**. OpenRegister's
Connections panel opens beside the message. It offers two things for a case.

![Connecting a mail to a case from Nextcloud Mail](/screenshots/case-email-connect-from-mail.png)

### File the mail on a case that exists

Type a case number or words from its title under **Case** and pick the case.
The panel connects the mail to it. Dossiq then files the mail on the case:

- the message itself as an `.eml` document of type **E-mail**,
- each attachment as a document of type **Bijlage**,

all marked incoming, each in the case's folder and joined to the case. When a
party of the case has the sender's address, that party is the documents'
correspondent.

### Make a new case from the mail

Press **New case from this mail**. Dossiq's own New case dialog opens, the same
one as **New case** in dossiq: the case type questions, the requester picker and
the duplicate check. The subject is already filled in as the title, the text as
the description and email as the intake channel. When you create the case, the
panel connects the mail to it, and the mail and its attachments are filed on the
new case the same way.

![The mail and its attachment on the case](/screenshots/case-email-filed-on-the-case.png)

### What you can rely on

- **Your own mail only.** The message is read as you, from your own Mail
  account, message and folder. Connecting a reference to somebody else's mail
  files nothing.
- **Filed once.** Connecting a mail the case already has files nothing again.
- **Filing never undoes the connection.** If a file cannot be stored, the mail
  stays connected and the server log names the file.
- **The case shows it.** The mail is listed on the case's **Email** tab, and the
  `.eml` and the attachments on its **Files** tab.

## A shared mailbox

A postbus can feed dossiq directly. You pick a Nextcloud Mail account in the
dossiq mail settings, each message goes through the intake filters, and every
message leaves a line in the intake log. A handler can file a logged message on
a case they pick, or make a new case from it. See
[Inbound mail filters](inbound-mail-filters.md).

## Writing to the requester

Each case type can carry email templates. A template fills a Nextcloud Mail
draft with the case's values. Dossiq does not send mail itself: you check the
draft and send it from Mail.

## What it needs

- The Nextcloud Mail app with an account for the person who files mail.
- OpenRegister, which provides the Connections panel in Mail.

Behaviour is specified in `openspec/specs/case-email-integration/spec.md` and
`openspec/specs/friendly-case-create-form/spec.md` (REQ-FCF-011). The flows are
proven end to end by `tests/e2e/mail-to-case.spec.ts`.
