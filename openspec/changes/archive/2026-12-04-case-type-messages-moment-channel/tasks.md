# Tasks: case-type-messages-moment-channel

- [x] 1.1 emailTemplate moment + channel (fragment, schema digest)
- [x] 1.2 Shipped templates name theirs
- [x] 1.3 Service + controller store them; a new version keeps unnamed ones (PHPUnit EmailTemplateMomentChannelTest, contract test)
- [x] 1.4 Editor selects (vitest emailTemplateMomentChannel)
- [x] 1.5 Messages table on Phases and tasks, editor on an overflow tab (vitest caseTypeMessagesTable; phase tab tests follow)
- [x] 1.6 l10n en + nl
- [x] 1.7 An explicit null clears moment or channel; an absent one keeps it (service + contract tests)
- [x] 2.1 Send a template on its moment (separate change)
  - [moved: message-template-sent-on-its-moment] (4 Dec 2026, helper-dossiq-3): the proposal leaves sending out
    ("Not in this change"); the declared moment and channel shipped here, sending on them is its own change.
