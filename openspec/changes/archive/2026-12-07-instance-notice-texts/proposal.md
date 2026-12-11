---
kind: code
depends_on: []
---

# Proposal: instance-notice-texts

The board DqSettingsGeneral draws a 'Tekst per melding' card: one instance-wide text per resident notice (Ontvangstbevestiging, Statuswijziging, Termijnherinnering, Besluit verzonden), each with a subject, a body with keys in braces, its channels, an inline editor, 'Standaardtekst terugzetten' and a preview with a case. The live pass (live-dossiq-3, 7 Dec 2026, pixel/dossiq-2026-12-07-live-dossiq-3.md) found the card missing on the General tab and nowhere else in admin.

Decided (FINISH-ORDER DECISIONS 2026-12-07T04:26:23Z, coordinator under Ruben's delegation, option (a)): the instance-wide text is the fallback only for a moment the case type declares but has no own template for; the case type's template wins; no mail goes where none went before.

## Why

dossiq already keeps instance-wide resident wording: the `noticeTemplate` rows (one-term-capability D5) hold the acknowledgement of receipt and the reminder for missing information, shipped in `register.d/67-term-notices.json` and overridable in the register. Nobody can edit them without the OpenRegister object screens, and the two moments a case type sends through its own `emailTemplate` (a status change, a decision) have no instance-wide wording at all, so a case type that declares those moments in `notificationMoments` but has no template sends nothing.

## What changes

1. **Two new notice rows.** `status-changed` and `decision-made` ship as `noticeTemplate` rows (nl and en) beside the existing ones, with `{reference}`, `{subject}` and `{status}` keys, and `TermLetters` writes them.
2. **The fallback.** When a case reaches status-changed or decision-made (`MessageMoments`), and its case type has no active e-mail template on that moment, `MessageMomentJob` sends the instance text through `ApplicantMessage`, but only when the case type declares that moment in `notificationMoments` (status-changed, case-decided) and has it switched on. Once per case, moment and occurrence, as a template is.
3. **The card.** General tab, card 'Resident notice texts' (board: 'Tekst per melding'): a row per notice (notice, subject, text, channels), Edit opens an inline editor with the keys as buttons, Save writes the instance-wide row in the register, 'Restore standard text' writes the shipped wording back, and a preview renders the text with a case number.

No new recipients: an instance text never goes out on a moment the case type did not declare, and a case type with its own template keeps it. The keys are the notice template vocabulary (`{reference}` is the case number), the one these rows already use; the card names each key in words.

## Out of scope

- Channels per notice stay what the send path does (e-mail, the portal inbox, digital post through `RequesterNoticeSender`); the card shows them, it does not configure them.
- Per-language editing: the card edits the instance's Dutch wording (the board's language); English rows stay as shipped.
