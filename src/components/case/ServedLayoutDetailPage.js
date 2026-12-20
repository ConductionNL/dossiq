/**
 * The detail page, with the layout buildiq serves for the record laid over it.
 *
 * Registered as the `detail` page type in place of the library's, and a pure
 * pass-through for every page that declares no `servedLayout`: those render
 * the library's detail page with exactly the props they were given.
 *
 * A page that declares `config.servedLayout` (`{ leaf, taskList: { tabsWidget,
 * host, widget, label? } }`) renders at once from its manifest config, asks
 * the leaf for the record it shows, and lays the served layout over it
 * (`applyServedLayout`: the served tabs and header fields first, then the task
 * list where the served panel puts it). The tabs widget is the declaration's
 * `tabsWidget`, else its task list's. A missing or failed answer leaves the
 * manifest page as it is, so the page never waits on buildiq.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { defineComponent, h, ref, watch } from 'vue'
import {
	applyServedLayout,
	fetchServedPageLayout,
	PAGE_LAYOUT_LEAF,
} from '../../services/servedPageLayout.js'

/**
 * The served-layout page around a detail page component.
 *
 * @param {object} base The detail page component to render.
 * @return {object} The page component.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function servedLayoutDetailPage(base) {
	return defineComponent({
		name: 'ServedLayoutDetailPage',
		inheritAttrs: false,
		// Declared, so the page hears them change (attrs are not reactive);
		// each is handed on to the detail page except `servedLayout`.
		props: {
			servedLayout: { type: Object, default: null },
			register: { type: String, default: undefined },
			schema: { type: String, default: undefined },
			objectId: { type: [String, Number], default: undefined },
		},
		setup(props, { attrs, slots }) {
			const served = ref(null)
			let asked = 0

			watch(
				() => [
					props.servedLayout?.leaf,
					props.register,
					props.schema,
					props.objectId,
				],
				async () => {
					const ask = ++asked
					served.value = null
					const declared = props.servedLayout
					if (!declared || typeof declared !== 'object') {
						return
					}
					const layout = await fetchServedPageLayout(
						servedRecord(props),
						declared.leaf || PAGE_LAYOUT_LEAF,
					)
					// A later record took the page while this one was asked.
					if (ask === asked) {
						served.value = layout
					}
				},
				{ immediate: true },
			)

			return () => {
				const rest = passedProps(props, attrs)
				if (!props.servedLayout || served.value === null) {
					return h(base, rest, slots)
				}
				return h(
					base,
					applyServedLayout(rest, served.value, props.servedLayout),
					slots,
				)
			}
		},
	})
}

/**
 * The record a served layout is asked for: its register, schema and id as text.
 *
 * @param {{register: (string|undefined), schema: (string|undefined), objectId: (string|number|null|undefined)}} props The page's props.
 * @return {{register: (string|undefined), schema: (string|undefined), objectId: string}} The record.
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function servedRecord(props) {
	return {
		register: props.register,
		schema: props.schema,
		objectId:
			props.objectId === undefined || props.objectId === null
				? ''
				: String(props.objectId),
	}
}

/**
 * What the base page receives: the attributes, plus the record props that were given.
 *
 * @param {object} props The page's props.
 * @param {object} attrs The attributes passed through.
 * @return {object} The props for the base page.
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */
export function passedProps(props, attrs) {
	const rest = { ...attrs }
	for (const key of ['register', 'schema', 'objectId']) {
		if (props[key] !== undefined) {
			rest[key] = props[key]
		}
	}
	return rest
}
