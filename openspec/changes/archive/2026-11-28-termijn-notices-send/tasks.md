# Tasks: termijn-notices-send

- [x] 1.1 Tests first through the real path: PauseChaseService to TermijnNotificationService to TermNoticeSender to OptOutGate. Two triggers mail once, an opted-out person gets nothing and it is logged, the ontvangstbevestiging is statutory, a missing integriq refuses and retries later.
  - files: `tests/Unit/Service/Termijn/TermNoticeDeliveryTest.php`, `tests/Support/InMemoryTermNoticeLedger.php`
  - test: `vendor/bin/phpunit --no-coverage --filter TermNoticeDeliveryTest`
- [x] 1.2 `TermNoticeSender` and `TermNoticeLedger`, the `dossiq_term_notices` migration, and the version bump.
  - spec_ref: `specs/burger-notifications/spec.md#requirement-a-term-notice-is-mailed-after-integriq-allows-it-req-term-070`, `#requirement-a-term-notice-is-sent-once-per-deadline-req-term-071`
- [x] 1.3 `TermijnNotificationService` sends through it; `PauseChaseService` names each reminder.
- [x] 1.4 Live: a reminder due on a paused term is mailed once to a normal citizen and not to one who opted out for `service`.
  - done 2026-11-28 (b-humaniq helper, cloud sandbox: NC 34 on MariaDB, OpenRegister main 4d96808d, integriq and dossiq development, an SMTP sink). Two cases of one case type declaring the `aanvulling-aanvrager` reason (chase every 5 days, budget 2) and the `hersteltermijn-reminder` message, each with an open aanvullingsverzoek and a paused term; integriq holds an instance opt-out with purpose `service` for the second applicant only. `PauseChaseJob` run through `occ background-job:execute --force-execute`:
  - first run: one mail to the normal citizen ("Herinnering over zaak LIVE-1", the chase text, the date, the unsubscribe line, `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`); its term reads `chasesSent: 1`. The opted-out applicant gets nothing: log "a reminder could not be sent, so nothing was counted" with "This address opted out (instance).", term stays at `chasesSent: 0`, ledger row `refused:opted-out`.
  - three more runs, the last after resetting the first term to `chasesSent: 0` and no `lastChasedAt`: still one mail in the sink; `dossiq_term_notices` holds one `sent` and one `refused:opted-out` row.
  - sandbox note: the job needs `background_service_account` set to a member of `dossiq-background-service`; without it every run logs "no usable background service account" and sends nothing (by design).
