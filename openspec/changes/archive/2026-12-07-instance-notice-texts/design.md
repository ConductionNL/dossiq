# Design: instance-notice-texts

## D1. The instance text is a noticeTemplate row

The acknowledgement and the information reminder already render from `noticeTemplate` rows (key + language, register over shipped, `NoticeTemplates::find`). The card writes those rows; it does not introduce an app config key or a second store. Saving upserts the row for (key, `nl`) in the register; restoring writes the shipped wording back (no delete, so nothing disappears from the register an administrator did not ask to remove).

## D2. The four notices

| Board label | Key | Sent by |
| --- | --- | --- |
| Ontvangstbevestiging | `ontvangstbevestiging` | `AcknowledgementService` (statutory, Awb 4:3a) |
| Statuswijziging | `status-changed` | `MessageMomentJob` fallback |
| Termijnherinnering | `hersteltermijn-reminder` | the term notice run |
| Besluit verzonden | `decision-made` | `MessageMomentJob` fallback |

## D3. Precedence (decision 2026-12-07T04:26:23Z, option (a))

`MessageMomentJob::send` first sends the case type's active e-mail templates on the moment, as before. Only when there are none does it look at the instance text, and only when the case type declares the moment in `notificationMoments` with `enabled` not false (`ApplicantMessage::declares`). The moment names differ between the two vocabularies: `status-changed` declares `status-changed`; `decision-made` is declared as `case-decided`. `case-closed` has no instance text.

The send goes through `ApplicantMessage::send` (address on the case, portal inbox when there is none, public timeline line), with a dedupe key `message-moment:<moment>:instance:<occurrence>` so a retried job sends once.

## D4. Keys

The board writes keys as `{naam}`/`{zaaknummer}`. The decision asks for the existing vocabulary, not a new one. The rows use `{reference}` (case number), `{subject}` (the case title) and, for a status change, `{status}` (the status name). The editor lists each key with its meaning in words; nothing is renamed.
