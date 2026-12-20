// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

import { createApp } from 'vue'

/**
 * Mount a dialog on its own host at the end of the page, for a row or bulk
 * action that has no page component to render it in.
 *
 * @param {object} component The dialog component.
 * @param {function(function(): void): object} propsFor Its props, given the close that unmounts it and removes its host.
 * @return {void}
 *
 * @spec openspec/specs/case-bulk-status-transition/spec.md
 */
export function mountDialog(component, propsFor) {
	const host = document.createElement('div')
	document.body.appendChild(host)

	let app = null
	const close = () => {
		app.unmount()
		host.remove()
	}

	app = createApp(component, propsFor(close))
	app.mount(host)
}
