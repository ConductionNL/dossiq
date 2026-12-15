<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<template>
	<CnDialog
		v-if="open"
		:name="t('dossiq', 'Version history')"
		width="form"
		size="normal"
		@closing="$emit('close')">
		<div class="dossier-version-panel">
			<NcEmptyContent
				v-if="hasNoFile"
				class="dossier-version-panel__refusal"
				:name="t('dossiq', 'No file to read versions of')"
				:description="refusalDescription">
				<template #icon>
					<History :size="20" />
				</template>
				<template #action>
					<NcButton variant="secondary" @click="showInFiles">
						{{ t('dossiq', 'Show in Files') }}
					</NcButton>
				</template>
			</NcEmptyContent>

			<NcEmptyContent
				v-if="!hasNoFile && !loading && versions.length === 0"
				:name="t('dossiq', 'No previous versions')">
				<template #icon>
					<History :size="20" />
				</template>
			</NcEmptyContent>

			<NcLoadingIcon v-if="loading && !hasNoFile" :size="24" />

			<ul v-if="versions.length > 0" class="dossier-version-panel__list">
				<li
					v-for="version in versions"
					:key="version.id"
					class="dossier-version-panel__item">
					<div class="dossier-version-panel__info">
						<span class="dossier-version-panel__number"
							>{{ t('dossiq', 'Version') }} {{ version.number }}</span
						>
						<span class="dossier-version-panel__meta">
							{{ formatDate(version.timestamp) }} ·
							{{ version.author || t('dossiq', 'Unknown') }}
							<template v-if="formatSize(version.size) !== ''">
								· {{ formatSize(version.size) }}
							</template>
						</span>
					</div>
					<div class="dossier-version-panel__actions">
						<NcButton
							variant="tertiary"
							@click="downloadVersion(version)">
							{{ t('dossiq', 'Download') }}
						</NcButton>
						<NcButton
							variant="tertiary"
							:disabled="restoreDisabled"
							:title="
								restoreDisabled
									? t(
											'dossiq',
											'Final documents cannot be modified',
										)
									: ''
							"
							@click="restoreVersion(version)">
							{{ t('dossiq', 'Restore') }}
						</NcButton>
					</div>
				</li>
			</ul>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import History from 'vue-material-design-icons/History.vue'
import { caseDialogResolved } from '../mixins/caseDialog.js'
import { fileNodeDialog } from '../mixins/fileNodeDialog.js'
import { openable } from '../mixins/openable.js'

/**
 * Version-history modal for one dossier document, over dossiq's case route
 * for the file's versions (the reader's versions WebDAV holds none of them). Each version is downloadable; the restore action is
 * disabled when the informatieobject status is definitief (mirroring the
 * server-side immutability rule).
 *
 * Self-sufficient (documents-on-the-case task 2.2, the CnObjectListWidget
 * swap): opened as a manifest `open-modal` row action, which
 * CnObjectListWidget hands `props.row` — the RAW `zaakinformatieobject` row,
 * `informatieobject` inlined by `content.extend` — rather than the plain
 * `document` object a parent DossierTab used to pass down directly, and no
 * `userId` prop either, since there is no parent to read `getCurrentUser()`
 * for it any more.
 *
 * TWO CALLERS, ONE FILE (document-acts-reach-a-surface REQ-ZAK-020). This
 * panel was registered and named by no manifest action at all between
 * 2026-09-13, when the Documents tab that opened it was retired, and this
 * change. The `case-files` leaf opens it now, and CnFilesBrowser merges the
 * clicked node's `fileId`, `fileName` and `path` onto the action's props
 * rather than a row, so `fileId` is read first and `row.informatieobject`
 * second. Handed NEITHER, it says which file it could not find and offers
 * Show in Files; it does NOT render the empty-versions state, because a file
 * with no history and no file at all are two different sentences and only one
 * of them is about the document.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T07
 * @spec openspec/specs/document-zaakdossier/spec.md
 */
/**
 * The size units, smallest first, each 1024 times the one before.
 *
 * @type {Array<string>}
 */
const SIZE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB']

/**
 * @param {number|null|undefined} bytes A candidate byte count.
 * @return {boolean} Whether it is a finite, non-negative number.
 */
function isByteCount(bytes) {
	return typeof bytes === 'number' && Number.isFinite(bytes) && bytes >= 0
}

/**
 * A byte count scaled down to the largest unit it fills, up to TB.
 *
 * @param {number} bytes The byte count.
 * @return {{value: number, unit: number}} The scaled value and its index in SIZE_UNITS.
 */
function scaledBytes(bytes) {
	let value = bytes
	let unit = 0
	while (value >= 1024 && unit < SIZE_UNITS.length - 1) {
		value /= 1024
		unit += 1
	}
	return { value, unit }
}

export default {
	name: 'VersionHistoryPanel',
	components: {
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		CnDialog,
		History,
	},

	mixins: [openable, fileNodeDialog, caseDialogResolved],

	props: {
		/** The clicked zaakinformatieobject row, with informatieobject extended in. */
		row: {
			type: Object,
			default: () => ({}),
		},
	},

	emits: ['close'],
	data() {
		return {
			versions: [],
			loading: false,
			/** The document's dossier row, read by file id when no row was handed in. */
			record: null,
		}
	},

	computed: {
		/**
		 * The informatieobject the version history belongs to.
		 *
		 * @return {object} The referenced informatieobject, or an empty object.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		document() {
			const informatieobject = this.row && this.row.informatieobject
			if (informatieobject && typeof informatieobject === 'object') {
				return informatieobject
			}
			return this.record && typeof this.record === 'object' ? this.record : {}
		},

		/**
		 * The Nextcloud file id whose versions this panel reads.
		 *
		 * The `fileId` prop wins over the row, because a row action on the
		 * files browser names the node that was clicked while `row` is empty
		 * there.
		 *
		 * @return {number} The file id, or 0 when neither prop carries one.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		resolvedFileId() {
			const fromProp = Number(this.fileId)
			if (Number.isFinite(fromProp) && fromProp > 0) {
				return fromProp
			}
			const fromRow = Number(this.document.fileId)
			return Number.isFinite(fromRow) && fromRow > 0 ? fromRow : 0
		},

		/**
		 * Whether the panel was handed no file at all.
		 *
		 * A panel with no file must SAY so. Rendering the empty-versions state
		 * instead reads as "this file has no previous versions", which is a
		 * different sentence and the wrong one: no versions and no file look
		 * identical to a reader.
		 *
		 * @return {boolean} True when neither prop named a file.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		hasNoFile() {
			return this.resolvedFileId === 0
		},

		/**
		 * Whether the restore action is disabled (definitief documents).
		 *
		 * @return {boolean} True when restore must be blocked.
		 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T07
		 */
		restoreDisabled() {
			return this.document.status === 'final'
		},

		/**
		 * The sentence the refusal shows, naming the file when one was named.
		 *
		 * @return {string} The description.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		refusalDescription() {
			if (this.fileName !== '') {
				return this.t(
					'dossiq',
					'{name} could not be resolved to a file on this server, so its versions cannot be read here.',
					{ name: this.fileName },
				)
			}
			return this.t(
				'dossiq',
				'This panel was opened without a file, so there is nothing to read versions of.',
			)
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * Fetch versions the moment the modal opens.
			 *
			 * @param {boolean} isOpen Whether the modal is showing.
			 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T07
			 */
			handler(isOpen) {
				if (isOpen) {
					this.fetchVersions()
					this.fetchRecord()
				}
			},
		},
	},

	methods: {
		/**
		 * Read the document's dossier row by its file id, for its status.
		 *
		 * The `case-files` leaf hands this panel the clicked node's `fileId`
		 * and no row, so without this read `document.status` was always empty
		 * and Restore stayed active on a final document (REQ-ZAK-006b). The
		 * case's dossier listing carries every visible document with its
		 * `fileId` and `status`, as DocumentMetadataDialog reads it. A handed-in
		 * row wins; a failed or empty read leaves the row as it was.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async fetchRecord() {
			const handed = this.row && this.row.informatieobject
			if (
				(handed && typeof handed === 'object')
				|| this.resolvedFileId === 0
				|| this.resolvedCaseId === ''
			) {
				return
			}
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/dossier`,
					),
				)
				const rows = Array.isArray(data?.informatieobjecten)
					? data.informatieobjecten
					: []
				this.record =
					rows.find((row) => Number(row.fileId) === this.resolvedFileId)
					|| null
			} catch {
				this.record = null
			}
		},

		/**
		 * Fetch the document's earlier versions through the case.
		 *
		 * 🔴 NOT THE READER'S VERSIONS DAV ANY MORE (decision 29 Nov 2026,
		 * option a). OpenRegister keeps every object folder in the
		 * `openregister` account's home and shares nothing with the reader, so
		 * `dav/versions/<reader>/versions/<fileId>` answered no versions for any
		 * dossier file and this panel read "No previous versions" while the
		 * versions backend held them. dossiq's route checks the reader's case
		 * access, then asks the backend as the file's owner.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async fetchVersions() {
			if (this.resolvedFileId === 0 || this.resolvedCaseId === '') {
				this.versions = []
				return
			}
			this.loading = true
			try {
				const { data } = await axios.get(this.versionsUrl())
				this.versions = this.parseVersions(data)
			} catch {
				this.versions = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * The case route for this file's versions, or one version under it.
		 *
		 * @param {string} [revision] The revision id, for one version.
		 * @return {string} The URL.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		versionsUrl(revision = '') {
			const base = `/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/files/${this.resolvedFileId}/versions`
			return generateUrl(
				revision === '' ? base : `${base}/${encodeURIComponent(revision)}`,
			)
		},

		/**
		 * The route's version rows as the panel lists them, numbered newest highest.
		 *
		 * @param {object} data The route's answer, `{versions: [...]}`.
		 * @return {Array} The versions.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		parseVersions(data) {
			const rows = Array.isArray(data?.versions) ? data.versions : []
			const versions = rows.filter(
				(row) =>
					row && typeof row.revision === 'string' && row.revision !== '',
			)
			return versions.map((row, index) => ({
				id: row.revision,
				number: versions.length - index,
				timestamp: typeof row.timestamp === 'string' ? row.timestamp : '',
				author: typeof row.author === 'string' ? row.author : '',
				size: typeof row.size === 'number' ? row.size : null,
			}))
		},

		/**
		 * Format an ISO/HTTP date for display.
		 *
		 * @param {string} dateStr The date string.
		 * @return {string} The localised date.
		 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T07
		 */
		formatDate(dateStr) {
			if (!dateStr) {
				return '---'
			}
			const d = new Date(dateStr)
			if (isNaN(d.getTime())) {
				return dateStr
			}
			return d.toLocaleString('nl-NL')
		},

		/**
		 * Format a version's byte count for the meta line.
		 *
		 * A version whose size the server did not send renders NOTHING
		 * rather than `0 B`: an unsent size and an empty file are different
		 * facts, and only one of them is worth a reader's attention.
		 *
		 * @param {number|null} bytes The byte count, or null when unsent.
		 * @return {string} The formatted size, or an empty string.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		formatSize(bytes) {
			if (!isByteCount(bytes)) {
				return ''
			}
			const { value, unit } = scaledBytes(bytes)
			const rounded = unit === 0 ? value : Math.round(value * 10) / 10
			return `${rounded} ${SIZE_UNITS[unit]}`
		},

		/**
		 * Download one previous version.
		 *
		 * The case route serves the version's bytes after the same case checks
		 * as the list. It is opened rather than fetched because the browser
		 * must own the save dialog.
		 *
		 * @param {object} version The version to download.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		downloadVersion(version) {
			if (!version || !version.id) {
				return
			}
			window.open(this.versionsUrl(version.id), '_blank')
		},

		/**
		 * Open the Files app when this panel has no file of its own to read.
		 *
		 * The panel refuses rather than showing an empty list, and a refusal
		 * that offers nothing to do next is a dead end; the Files app is where
		 * the versions of any node can still be reached.
		 *
		 * @return {void}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		showInFiles() {
			if (typeof window === 'undefined') {
				return
			}
			window.open(generateUrl('/apps/files'), '_blank', 'noopener')
		},

		/**
		 * Restore the open document to one of its previous versions.
		 *
		 * The case route restores it after the case's write checks. The page's
		 * object-list is refetched afterwards because the size and the
		 * modification date both change.
		 *
		 * @param {object} version The version to restore.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async restoreVersion(version) {
			if (!version || !version.id || this.restoreDisabled) {
				return
			}
			try {
				await axios.post(`${this.versionsUrl(version.id)}/restore`)
				showSuccess(this.t('dossiq', 'Version restored'))
				emit('cn:page:refresh')
				await this.fetchVersions()
			} catch {
				showError(this.t('dossiq', 'Could not restore this version'))
			}
		},
	},
}
</script>

<style scoped>
.dossier-version-panel {
	padding: 12px;
}

.dossier-version-panel__list {
	list-style: none;
	padding: 0;
	margin: 0;
}

.dossier-version-panel__item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.dossier-version-panel__info {
	display: flex;
	flex-direction: column;
}

.dossier-version-panel__meta {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
}

.dossier-version-panel__actions {
	display: flex;
	gap: 4px;
}
</style>
