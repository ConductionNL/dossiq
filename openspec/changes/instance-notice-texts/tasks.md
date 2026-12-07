# Tasks: instance-notice-texts

## 1. Notice rows and letters

- [ ] 1.1 Ship `status-changed` and `decision-made` noticeTemplate rows (nl, en) in `lib/Settings/register.d/67-term-notices.json`; `TermLetters` writes both; `TermNotificationService::TEMPLATES` lists both
  - Spec ref: specs/burger-notifications/spec.md, "A declared moment without a case-type template gets the instance text"
  - Test: tests/Unit/Service/Term/TermLettersInstanceNoticesTest.php

## 2. Fallback on the moment

- [ ] 2.1 `MessageMomentJob` sends the instance text through `ApplicantMessage` when the case type has no e-mail template on status-changed / decision-made and declares the moment (status-changed / case-decided) switched on; once per case, moment and occurrence
  - Spec ref: specs/burger-notifications/spec.md
  - Test: tests/Unit/BackgroundJob/MessageMomentJobInstanceTextTest.php (template wins; undeclared sends nothing; declared and off sends nothing; declared sends the instance text)

## 3. Admin card

- [ ] 3.1 `ResidentNoticeTexts` service and `ResidentNoticeTextsController` (admin only): list the four notices with their current and standard wording, save one, restore the standard text, preview with a case number
  - Spec ref: specs/admin-settings/spec.md, "An administrator edits the text of each resident notice"
  - Test: tests/Unit/Service/Notification/ResidentNoticeTextsTest.php, tests/Unit/Controller/ResidentNoticeTextsControllerTest.php
- [ ] 3.2 Card 'Resident notice texts' on the General tab (DqSettingsGeneral 'Tekst per melding'): table, inline editor with key buttons, restore, preview; strings in l10n
  - Test: tests/vitest/residentNoticeTexts.spec.js

## 4. Live

- [ ] 4.1 Live: the card on the General tab against the board (compdiff), a status change on a case type that declares status-changed and has no template sends the instance text once
