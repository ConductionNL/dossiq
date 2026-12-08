# Tasks: instance-notice-texts

## 1. Notice rows and letters

- [x] 1.1 Ship `status-changed` and `decision-made` noticeTemplate rows (nl, en) in `lib/Settings/register.d/67-term-notices.json`; `TermLetters` writes both; `TermNotificationService::TEMPLATES` lists both
  - Spec ref: specs/burger-notifications/spec.md, "A declared moment without a case-type template gets the instance text"
  - Test: tests/Unit/Service/Term/TermLettersInstanceNoticesTest.php (TermLettersGoldenTest unchanged)

## 2. Fallback on the moment

- [x] 2.1 `MessageMomentJob` sends the instance text through `ApplicantMessage` when the case type has no e-mail template on status-changed / decision-made and declares the moment (status-changed / case-decided) switched on; once per case, moment and occurrence
  - Spec ref: specs/burger-notifications/spec.md
  - Files: lib/Service/Notification/InstanceNoticeFallback.php, lib/Service/Notification/MomentTemplates.php, lib/BackgroundJob/MessageMomentJob.php
  - The fallback also honours the case type's `automaticMessages`: an explicit list without `status-changed` / `decision-made` keeps the type silent; both names join `CaseTypeHandling::MESSAGES` and the schema enum
  - Test: tests/Unit/Service/Notification/InstanceNoticeFallbackTest.php, tests/Unit/BackgroundJob/MessageMomentJobTest.php (template on any channel wins; undeclared, switched off, left out of automaticMessages send nothing; declared sends the instance text)

## 3. Admin card

- [x] 3.1 `ResidentNoticeTexts` service and `ResidentNoticeTextsController` (admin only): list the four notices with their current and standard wording, save one, restore the standard text, preview with a case number
  - Spec ref: specs/admin-settings/spec.md, "An administrator edits the text of each resident notice"
  - Test: tests/Unit/Service/Notification/ResidentNoticeTextsTest.php, tests/Unit/Controller/ResidentNoticeTextsControllerTest.php
- [x] 3.2 Card 'Resident notice texts' on the General tab (DqSettingsGeneral 'Tekst per melding'): table, inline editor with key buttons, restore, preview; strings in l10n
  - Files: src/views/settings/components/ResidentNoticeTexts.vue, src/services/noticeTextsApi.js, src/views/settings/AdminRoot.vue, l10n/source (en, nl), openapi.json
  - Test: tests/vitest/residentNoticeTexts.spec.js

## 4. Live

- [x] 4.1 Live: the card on the General tab against the board (compdiff), a status change on a case type that declares status-changed and has no template sends the instance text once
  - Live 7 Dec 2026 (NC 34 + PG 16, OpenRegister main, live-6). Card against DqSettingsGeneral 'Tekst per melding': the table ran past the card (the board look sets tables to nowrap; Kanalen and Bewerken were cut off), the first column read 'Aankondiging', two notices 'Herinnering' and 'Beschikking verzonden', and Edit had no frame. Fixed: cells wrap, 'Melding', 'Termijnherinnering', 'Besluit verzonden', Bewerken as a framed button with the pencil, names in normal weight, and the card's line says what the board says about keys. Edit, Save, the preview with zaak 2026-0110 and 'Standaardtekst terugzetten' each answered 200; an unknown key ({zaaknummer}) was refused 400 with its name.
  - Melding openbare ruimte declared status-changed with no template. A case filed with the applicant on initiatorSourceId moved from Ontvangen to In behandeling: one mail 'Uw zaak 2026-4846 heeft een nieuwe status' with the instance text reached the applicant; more cron runs sent nothing more.
  - Found and fixed: ApplicantMessage read the applicant's address from the contact lists only, which today's case schema does not declare, so every case answered 'no address'. It now reads the applicant's own address first (verzoekerEmail, an e-mail-shaped initiatorSourceId), as the template path does.
  - Sandbox only, not changed: integriq is absent, so the opt-out check was switched off (outbound_optout_check=false) and dossiq's email_from_address set for the run.
  - Left as is: the board's channels per notice differ (portaal, e-mail) from what the send path offers; per the proposal the card shows the send path. The board's keys are Dutch ({zaaknummer}); the card keeps the notice template vocabulary ({reference}), as the proposal decided.
