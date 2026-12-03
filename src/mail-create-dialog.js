// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * On Mail's page: offer dossiq's own New case dialog to OpenRegister's Mail
 * panel, so "+ New case from this mail" opens the same dialog as New case in
 * dossiq (the case type questions, the requester picker, the duplicate check)
 * instead of OpenRegister's generic form.
 *
 * The panel reads `window.OCA.OpenRegister.mailCreateDialogs` when the button
 * is pressed, so it does not matter which script loads first. This entry only
 * registers; the dialog's code loads on the press. The entry carries the case
 * schema's name in the reader's language, which the panel uses to title the
 * case section.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 */

import './publicPath.js'

// Nextcloud core's global t(), which reads the catalogue the listener adds to
// Mail's page. Importing @nextcloud/l10n here would make this entry wait on
// the shared nc-vue chunk, which Mail's page never loads.
const translate = typeof window.t === 'function' ? window.t : (app, text) => text

window.OCA = window.OCA || {}
window.OCA.OpenRegister = window.OCA.OpenRegister || {}
window.OCA.OpenRegister.mailCreateDialogs = window.OCA.OpenRegister.mailCreateDialogs || []
window.OCA.OpenRegister.mailCreateDialogs.push({
	register: 'dossiq',
	schema: 'case',
	// The panel titles this schema's section with it (Zaak in a Dutch UI).
	title: translate('dossiq', 'Case'),
	open: async (context) => {
		const { openNewCaseDialog } = await import(/* webpackChunkName: "mail-create-dialog-app" */ './mailCreateDialog/openNewCaseDialog.js')
		return openNewCaseDialog(context)
	},
})
