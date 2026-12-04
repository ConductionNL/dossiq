# Tasks: dashboard-widgets-translations-on-demand

- [x] 1.1 The registrar's file name holds "l10n" (`webpack.config.js`, `DashboardPageWidget::load()`)
- [x] 1.2 The registrar loads the catalogue with the widgets module, once, before the first mount (`src/dashboardWidgets.js`)
- [x] 1.3 Tests (`tests/vitest/dashboardWidgetsOnDemand.spec.js`)
- [x] 2.1 Live: core Dashboard before/after on the sandbox reference stack, and a drawn dossiq widget shows its Dutch texts (PR body)
- [x] 3.1 Mail's page: the entry is `dossiq-mail-create-dialog-l10nOnDemand.js`, `MailCreateDialogListener` carries the case title (`mailCaseTitle`) instead of adding the catalogue, and the dialog loads it on open (`src/mail-create-dialog.js`, shared loader `src/l10nOnDemand.js`)
- [x] 3.2 Tests (`tests/vitest/mailCreateDialog.spec.js`, `tests/Unit/Listener/MailCreateDialogListenerTest.php`)
