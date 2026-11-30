# Tasks: portal-conversation-live-pass

The build tasks of `communication-portal-conversation-on-the-case` are done
(archived 10 Oct 2026). What is owed is the pass against a live instance with
portaliq, then the row update.

## 1. Live pass

- [x] 1.1 On :8080 with portaliq enabled, send a message with one attachment
      from a case through the `message-applicant` action
      (`src/dialogs/PortalMessageDialog.vue`), open it as the resident in the
      portal inbox, reply, and check the read stamp and the contact moment on
      the case's contact tab (REQ-PORTAL-RT-01)
      29 Nov 2026 walk, live lane sandbox (NC 34.0.6 MariaDB, OpenRegister main
      ac28fe08, portaliq and dossiq development, resident via portaliq
      dev-login): the handler's message from More > Message the applicant
      reaches the resident's inbox with body, date and its file (`_files`);
      opening and Mark as read stamps `readByRecipientAt`; the reply is
      written onto the case. Open: the reply reached neither the timeline
      (fixed, #7207, merged) nor the Contact tab (its thread reads `contactmoment`
      only; QUESTION queued 29 Nov), and the dialog could not attach a file
      (fixed, #7212). Stays open until the Contact tab question is settled.
      30 Nov 2026, live lane sandbox (NC 34.0.6 MariaDB, php -S, OpenRegister
      main, portaliq and dossiq development): decided 29 Nov (option b), the
      Contact tab's thread reads the case's portal messages beside its contact
      moments through GET /api/cases/{id}/resident-thread (#7564). A resident's
      portal reply (portaalBericht citizen_to_handler, written as portaliq
      writes it) shows in the thread; an answer logged as a contact moment
      shows once. reply-logs-a-contact-moment.spec.ts 3/3 with LIVE_SEND,
      portal-conversation-on-the-case.spec.ts 1/1.
- [x] 1.2 Run `tests/e2e/portal-conversation-on-the-case.spec.ts` against
      :8080 and record the exit code here
      29 Nov 2026, live lane sandbox (NC 34.0.6, MariaDB, php -S, OpenRegister
      main, dossiq development 7423f610): exit 0, 1 passed (20.7 s). It was red
      on three stale selectors, fixed in the spec to the app: the case tab is
      `History` (was `Case history`), the timeline is the library's
      `cn-timeline-*` (was `case-timeline-*`, reply is the `reply` action
      `cn-timeline-action-reply-<id>`), and NcTextArea carries the test id on
      the textarea itself.
- [x] 1.3 Each defect the pass finds gets its own fix PR with a test that
      fails before the fix; list the PR numbers here
      #7207 (a resident's portal reply reaches the case timeline;
      CaseTimelineTest red before the fix), #7212 (the handler attaches files
      to a portal message; portalMessageDialog.spec.js). The Contact tab
      defect: #7564 (the Contact tab thread reads portal messages;
      reply-logs-a-contact-moment 'a resident portal reply shows in the
      Contact tab thread' red on development's layout, green with the fix).

## 2. Close the row

- [x] 2.1 Set row 6.7 in `openspec/parity/capabilities.json` to built with
      the files the pass reached as evidence, and repoint portaliq rows
      `sib-dossiq-6-7` and `dem-tnd-portal-talk-on-case` in portaliq's
      `openspec/parity/capabilities.json` the same way
      30 Nov 2026: dossiq row 6.7 set to built (#7564). The two portaliq rows
      are portaliq's repository; left for the portaliq lane (FOR the portaliq
      builder: repoint them to dossiq row 6.7's evidence).
      30 Nov 2026: both portaliq rows repointed to row 6.7's evidence and
      read built (portaliq#3210).
