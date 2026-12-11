# Tasks: case-mail-through-the-mail-account-with-rfc-8058

Blocked on the nextcloud/mail headers issue (TODO: issue number). Decision 147.

- [x] 1.0 Prepare the upstream issue text and the Nextcloud Mail patch (RUBEN-DECISIONS answer 2): `upstream/nextcloud-mail-issue.md`, `upstream/nextcloud-mail-extra-headers.patch` (applies to nextcloud/mail main e281b3f with `git am`; Mail's MessageSendTest 17/17 and ImapTransmissionConnectorTest 39/39 on Nextcloud 34.0.7, 4 + 1 new tests red without the change; the migration adds `mail_local_messages.extra_headers` on enable).
- [ ] 1.1 Record the upstream issue number here and in the proposal once Ruben posts it.
  - Ruben posts the issue and opens the pull request; Nextcloud asks for a DCO sign-off, so apply with `git am --signoff`.
  - When the patch lands, 1.2 sets `LocalMessage::setExtraHeaders()` on the outbox row when the method exists (dossiq builds the row itself), else keeps the current split.
- [ ] 1.2 `NextcloudMailGateway::sendMessage()` passes `List-Unsubscribe` and `List-Unsubscribe-Post` through the header option Mail ships; a Mail release without it keeps the current split.
  - `tests/Unit/Service/Email/OutboundThroughMailAccountTest.php`
- [x] 1.3 `TermNoticeSender` sends through `OutboundCaseMail` with kind `notice`, so `mail_transport_by_kind` decides its transport; configured to `mail-account`, a notice leaves through the account with the link in its body.
  - `lib/Service/Term/TermNoticeSender.php`, `tests/Unit/Service/Term/TermNoticeDeliveryTest.php` (testANoticeConfiguredToTheMailAccountLeavesThroughIt, testANoticeFollowsItsOwnKindNotCaseMail, testAnUnreachableMailAccountKeepsNoClaim)
- [ ] 1.3b Flip the default for `notice` and `service` to `mail-account` once 1.2 ships, so term notices are filed in the account's sent folder with their headers (a configuration change).
- [ ] 1.4 Case mail through the Mail account carries the RFC 8058 headers as well as the body link.
- [ ] 1.5 Live: a term notice and a case mail both land in the sent folder with both headers (live pass, decision 139).
