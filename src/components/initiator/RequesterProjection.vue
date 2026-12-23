<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Headless on purpose: nothing to draw. The card this came out of is
	     gone from the page; only its back-fill stays. -->
	<span
		class="requester-projection"
		hidden
		aria-hidden="true"
		data-testid="requester-projection" />
</template>

<script>
import { subscribe, unsubscribe } from '@nextcloud/event-bus'
import { objectStoreAccess } from '../../mixins/objectStore.js'
import { companyResult, personResult } from '../../services/initiatorSearch.js'
import { storesReady } from '../../store/store.js'

/**
 * Derive a case's requester projection from its canonical `requester` uuid.
 *
 * A FALLBACK. The server writes the projection in the save that sets the
 * requester (CaseRequesterProjectionListener), so a case saved since then
 * already carries the right one and this writes nothing. It still compares and
 * rewrites, for cases saved before the listener existed.
 *
 * Two writers reach `case.requester`: the picker, which writes the projection
 * (`initiatorType`, `initiatorSourceId`, `initiatorDisplayName`) alongside
 * it, and the ns#Case semantic handoff, which writes the reference alone.
 * The case list's Requester column and its filter read the projection, so
 * without this a handed-off case lists as having no requester at all. The
 * initiator card used to do this as a side effect of rendering; the card
 * left the page on 2026-09-12 and the back-fill stays, mounted through the
 * page's actions slot so it runs on every case page load.
 *
 * @spec openspec/specs/initiator-display/spec.md
 */
const PAGE_REFRESH = 'cn:page:refresh'

// The register sets a requester uuid can come from, asked in this order, each
// with what a row of it carries. OpenRegister answers a uuid under any schema
// path of the register, so a company read as a brpPerson comes back as the
// company; without the check it was projected as a person with no name and no
// number, and that save wiped the case's requester.
const REQUESTER_SOURCES = [
	[
		'brpPerson',
		personResult,
		'person',
		(row) =>
			!hasKvkNumber(row)
			&& Boolean(
				row.citizenServiceNumber
				|| row.citizen_service_number
				|| row.name
				|| row.displayName,
			),
	],
	['kvkCompany', companyResult, 'company', hasKvkNumber],
]

/**
 * Whether a register row carries a KVK number, as a kvkCompany row does.
 *
 * @param {object} row The row.
 * @return {boolean}
 */
function hasKvkNumber(row) {
	return Boolean(row?.kvkNumber || row?.kvk_number)
}

/**
 * The projection fields of one shaped requester row.
 *
 * @param {object} result The row as an initiator result.
 * @param {string} type The initiator type.
 * @return {object} The projection.
 */
function projectionOf(result, type) {
	return {
		initiatorType: type,
		initiatorSourceId: String(result.sourceId || ''),
		initiatorDisplayName: result.displayName || '',
	}
}

/**
 * Whether the projection's number is not the number: shown masked
 * ("*****7609") or not at all.
 *
 * @param {object} projection The projection.
 * @return {boolean} True for an unknown number.
 */
function hasUnknownNumber(projection) {
	return (
		projection.initiatorSourceId === ''
		|| projection.initiatorSourceId.includes('*')
	)
}

/**
 * Whether the case already names the projection's requester.
 *
 * @param {object} caseObject The case.
 * @param {object} projection The projection.
 * @return {boolean} True for the same type and name.
 */
function isSameRequester(caseObject, projection) {
	return (
		String(caseObject.initiatorType ?? '') === projection.initiatorType
		&& String(caseObject.initiatorDisplayName ?? '')
			=== projection.initiatorDisplayName
	)
}

/**
 * Leave out an unknown number: the case keeps the one it holds for the same
 * requester rather than storing the mask over it, and a new requester gets
 * an empty one.
 *
 * @param {object} projection The projection, changed in place.
 * @param {object} caseObject The case.
 * @return {object} The projection.
 */
function keepKnownNumber(projection, caseObject) {
	const unknownNumber = hasUnknownNumber(projection)
	if (unknownNumber && isSameRequester(caseObject, projection)) {
		delete projection.initiatorSourceId
	} else if (unknownNumber) {
		projection.initiatorSourceId = ''
	}
	return projection
}

/**
 * Whether the case already carries every projection field.
 *
 * @param {object} caseObject The case.
 * @param {object} projection The projection.
 * @return {boolean} True when nothing would change.
 */
function projectionUnchanged(caseObject, projection) {
	return Object.keys(projection).every(
		(key) => String(caseObject[key] ?? '') === projection[key],
	)
}

/**
 * The id a case object carries, at the top or in its `@self`.
 *
 * @param {object|null} caseObject The case.
 * @return {string} The id, or '' when it carries none.
 * @spec openspec/specs/initiator-display/spec.md
 */
function caseIdOf(caseObject) {
	return String(caseObject?.id || caseObject?.['@self']?.id || '')
}

export default {
	name: 'RequesterProjection',

	mixins: [objectStoreAccess],

	props: {
		/**
		 * The case the detail page already holds: CnDetailPage's `actions`
		 * slot binds its resolved record here. `null` while the page is
		 * still reading it; left `undefined` only when something mounts this
		 * without the page's slot props, and then the component reads the
		 * case on the route itself.
		 *
		 * Taking the page's copy saves the second read of the same case on
		 * every case open (one request, ~80-100 ms server time, measured
		 * live 20 Dec: CaseDetail's read settles before this one starts, so
		 * the library's shared read cannot join them).
		 */
		object: {
			type: Object,
			default: undefined,
		},
	},

	data() {
		return {
			// `<case id>|<requester>` of the page case last checked, so a page
			// refresh that leaves the requester alone reads no register rows.
			checkedKey: null,
			// Set once the app's stores are ready; nothing reads before.
			started: false,
		}
	},

	computed: {
		/**
		 * Whether the page hands this component its case.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		pageProvidesCase() {
			return this.object !== undefined
		},
	},

	watch: {
		'$route.params.id': function () {
			this.onCaseChanged()
		},

		/**
		 * The page re-reads its record on `cn:page:refresh` and on a route
		 * change, so a new copy arriving here covers both.
		 *
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		object() {
			this.onCaseChanged()
		},
	},

	/**
	 * A case edited in place (the case-core form) is saved without a route
	 * change; the page asks its widgets to read again, and so does this
	 * when it reads the case itself.
	 *
	 * @spec openspec/specs/initiator-display/spec.md
	 */
	created() {
		subscribe(PAGE_REFRESH, this.onPageRefresh)
	},

	beforeUnmount() {
		unsubscribe(PAGE_REFRESH, this.onPageRefresh)
	},

	/**
	 * Wait for the app's start-up, then write the projection.
	 *
	 * @spec openspec/specs/initiator-display/spec.md
	 */
	async mounted() {
		// The manifest mounts this before App.vue's initializeStores() has
		// resolved the app-config, so the 'case' object type may not be
		// registered yet. Wait for that start-up rather than run a second
		// one: a second initializeStores() read /api/settings again on every
		// case page (two settings reads on open, measured live 25 Nov).
		await storesReady
		this.started = true
		await this.onCaseChanged()
	},

	methods: {
		/**
		 * The route's case changed, or a new copy of it arrived from the page.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async onCaseChanged() {
			if (!this.started) {
				return
			}
			if (!this.pageProvidesCase) {
				await this.run()
				return
			}
			const caseObject = this.pageCase()
			// A null case: the page is still reading the route's case; its
			// copy arrives through the `object` watcher.
			if (caseObject === null || !this.markChecked(caseObject)) {
				return
			}
			await this.run(caseObject)
		},

		/**
		 * Remember the case and requester about to be checked.
		 *
		 * @param {object} caseObject The page's case.
		 * @return {boolean} False when that pair was already checked.
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		markChecked(caseObject) {
			const key =
				caseIdOf(caseObject) + '|' + String(caseObject.requester ?? '')
			if (key === this.checkedKey) {
				return false
			}
			this.checkedKey = key
			return true
		},

		/**
		 * A `cn:page:refresh`: read the case again, unless the page does, in
		 * which case its new copy reaches the `object` watcher.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async onPageRefresh() {
			if (this.started && !this.pageProvidesCase) {
				await this.run()
			}
		},

		/**
		 * The case id in the route, or '' when it carries none.
		 *
		 * @return {string} The id.
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		routeCaseId() {
			return String(this.$route?.params?.id ?? '')
		},

		/**
		 * The page's case when it is the one on the route, else null.
		 *
		 * @return {object|null} The case.
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		pageCase() {
			const routeId = this.routeCaseId()
			if (!this.object || routeId === '') {
				return null
			}
			const ids = [caseIdOf(this.object), String(this.object.uuid ?? '')]
			return ids.includes(routeId) ? this.object : null
		},

		/**
		 * Write the case's projection when it has a requester and the
		 * projection it carries is not that requester's.
		 *
		 * @param {object} [given] The case, when the page already holds it;
		 *   read from the route otherwise.
		 * @return {Promise<void>}
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async run(given) {
			const caseObject = given ?? (await this.loadRouteCase())
			if (!caseObject?.requester) {
				return
			}
			const projection = await this.requesterProjection(caseObject)
			// Written only when it differs: a requester replaced in a form
			// still carries the old one's name and type until this runs.
			if (projection === null || projectionUnchanged(caseObject, projection)) {
				return
			}
			await this.writeProjection(caseObject, projection)
		},

		/**
		 * The case on the route, or null when there is none or it did not load.
		 *
		 * @return {Promise<object|null>} The case.
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async loadRouteCase() {
			const caseId = this.$route?.params?.id
			if (!caseId) {
				return null
			}
			try {
				return (await this.objectStore.fetchObject('case', caseId)) || {}
			} catch {
				// Nothing to project from a case that did not load; the page's
				// own widgets report that failure where a reader looks.
				return null
			}
		},

		/**
		 * The projection of the case's requester from the first register set
		 * that holds it, or null when neither does.
		 *
		 * @param {object} caseObject The case.
		 * @return {Promise<object|null>} The projection.
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async requesterProjection(caseObject) {
			// A uuid says nothing about which register set it came from, so
			// both are asked in turn.
			for (const [schema, shape, type, owns] of REQUESTER_SOURCES) {
				const row = await this.fetchRow(schema, caseObject.requester)
				if (row && owns(row)) {
					return keepKnownNumber(
						projectionOf(shape(row), type),
						caseObject,
					)
				}
			}
			return null
		},

		/**
		 * Save the case with its projection.
		 *
		 * @param {object} caseObject The case.
		 * @param {object} projection The projection.
		 * @return {Promise<void>}
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async writeProjection(caseObject, projection) {
			try {
				await this.objectStore.saveObject('case', {
					...caseObject,
					...projection,
					// saveObject PUTs only when the payload names an id; an
					// OpenRegister object carries it in @self as well as at
					// the top level, and without it the back-fill would
					// CREATE a second case.
					id: caseObject.id || caseObject['@self']?.id,
				})
			} catch {
				// Written again on the next load: a refused write leaves
				// the case exactly as it was, and there is no reader here
				// to tell.
			}
		},

		/**
		 * One row by uuid, or null when this register set does not hold it.
		 *
		 * @param {string} schema The schema slug.
		 * @param {string} uuid The row's uuid.
		 * @return {Promise<object|null>} The row.
		 * @spec openspec/specs/initiator-display/spec.md
		 */
		async fetchRow(schema, uuid) {
			try {
				return await this.objectStore.fetchObject(schema, uuid)
			} catch {
				return null
			}
		},
	},
}
</script>
