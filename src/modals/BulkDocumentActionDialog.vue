<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
	One dialog, three gestures on a Documents-tab selection — Mark final,
	Change confidentiality, Download ZIP — mirroring how BulkTransitionDialog
	holds four case-list gestures in one component rather than four. `mode`
	picks the fields, the request and the copy; the confirm/cancel shell and
	the busy/result handling are shared.

	Self-sufficient (documents-on-the-case task 2.2, the CnObjectListWidget
	swap): opened as a manifest `open-modal` `bulkActions` entry, which the
	widget hands `props.selectedIds` — see
	CnObjectListWidget.mappedBulkActions in @conduction/nextcloud-vue. There
	is no parent `DossierTab`/`BulkActionsBar` any more to own the request or
	the result reporting, so this dialog makes the call itself, the same
	shape `runBulk()` used to.

	Spec: openspec/specs/document-zaakdossier/spec.md
-->
<template>
	<CnDialog
		width="form"
		:name="title"
		data-testid="bulk-document-dialog"
		:noClose="busy"
		@closing="onClose">
		<div class="bulk-document-dialog">
			<p class="bulk-document-dialog__count">
				{{
					n(
						'dossiq',
						'{count} document selected',
						'{count} documents selected',
						selectedCount,
						{
							count: selectedCount,
						},
					)
				}}
			</p>

			<NcSelect
				v-if="mode === 'confidentiality'"
				v-model="level"
				data-testid="bulk-document-confidentiality"
				:inputLabel="t('dossiq', 'New confidentiality')"
				:options="classificationOptions"
				:reduce="(option) => option.id"
				label="label"
				:clearable="false"
				:disabled="busy" />

			<NcSelect
				v-if="mode === 'copy-to-case'"
				v-model="targetCase"
				data-testid="bulk-document-target-case"
				:inputLabel="t('dossiq', 'Case to copy to')"
				:placeholder="t('dossiq', 'Search by case number or title')"
				:options="caseOptions"
				:filterable="false"
				label="label"
				:clearable="false"
				:disabled="busy"
				@search="searchCases" />
			<p v-if="mode === 'merge-pdf'" class="bulk-document-dialog__intro">
				{{
					t(
						'dossiq',
						'The selected documents are merged into one PDF, in this order, and added to the case.',
					)
				}}
			</p>

			<p v-if="mode === 'zip'" class="bulk-document-dialog__intro">
				{{
					t(
						'dossiq',
						'A ZIP of the selected documents will download to your browser.',
					)
				}}
			</p>

			<NcNoteCard v-if="error" type="error">
				{{ error }}
			</NcNoteCard>

			<NcNoteCard
				v-if="results.length > 0"
				type="success"
				data-testid="bulk-document-results">
				{{
					t('dossiq', '{ok} of {total} succeeded', {
						ok: succeededCount,
						total: results.length,
					})
				}}
			</NcNoteCard>
		</div>

		<template #actions>
			<NcButton :disabled="busy" @click="onClose">
				{{ ranOrFailed ? t('dossiq', 'Close') : t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="results.length === 0"
				variant="primary"
				data-testid="bulk-document-confirm"
				:disabled="
					busy
					|| (mode === 'confidentiality' && !level)
					|| (mode === 'copy-to-case' && !targetCase)
				"
				@click="onConfirm">
				{{ confirmLabel }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard, NcSelect } from '@nextcloud/vue'
import { caseDialogResolved } from '../mixins/caseDialog.js'
import { fileNodeDialog } from '../mixins/fileNodeDialog.js'
import { classificationOptions as buildClassificationOptions } from '../utils/dossierHelpers.js'

/**
 * The gesture each named mode runs on the dialog; any other mode downloads the ZIP.
 *
 * @type {Map<string, function(object): Promise<void>>}
 */
const MODE_GESTURES = new Map([
	[
		'mark-final',
		(dialog) =>
			dialog.runBulk('/apps/dossiq/api/informatieobjecten/bulk/status', {
				status: 'final',
			}),
	],
	[
		'confidentiality',
		(dialog) =>
			dialog.runBulk('/apps/dossiq/api/informatieobjecten/bulk/metadata', {
				metadata: { vertrouwelijkheidaanduiding: dialog.level },
			}),
	],
	[
		'copy-to-case',
		(dialog) =>
			dialog.runBulk('/apps/dossiq/api/informatieobjecten/bulk/copy', {
				targetCaseId: String(dialog.targetCase?.id ?? ''),
			}),
	],
	['merge-pdf', (dialog) => dialog.mergePdf()],
])

/**
 * The ZIP download, the dialog's gesture for every mode without its own.
 *
 * @param {object} dialog The dialog.
 * @return {Promise<void>}
 */
function downloadZipGesture(dialog) {
	return dialog.downloadZip()
}

export default {
	name: 'BulkDocumentActionDialog',
	components: { NcButton, CnDialog, NcNoteCard, NcSelect },

	mixins: [caseDialogResolved, fileNodeDialog],

	props: {
		/**
		 * The selected ZAAKINFORMATIEOBJECT ids, handed in by
		 * CnObjectListWidget's bulk-action dispatch.
		 *
		 * 🔴 THESE ARE JOIN IDS, NOT DOCUMENT IDS. The widget lists
		 * `zaakinformatieobject` and selects by `row.id`, so what arrives here
		 * identifies the link between a case and a document, not the document.
		 * Both bulk endpoints take informatieobject ids, so `resolveDocumentIds`
		 * maps them before either request goes out.
		 */
		selectedIds: {
			type: Array,
			default: () => [],
		},

		/** Which gesture this dialog runs. */
		mode: {
			type: String,
			default: 'mark-final',
			validator: (value) =>
				[
					'mark-final',
					'confidentiality',
					'zip',
					'copy-to-case',
					'merge-pdf',
				].includes(value),
		},

		/**
		 * The Nextcloud file ids of the files ticked in the Files tab, handed
		 * in by CnFilesBrowser's bulk bar.
		 */
		fileIds: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['close'],
	data() {
		return {
			level: '',
			/** The case `copy-to-case` copies to: `{ id, label }`. */
			targetCase: null,
			/** The cases the search found, this case left out. */
			caseOptions: [],
			busy: false,
			error: '',
			results: [],
		}
	},

	computed: {
		/**
		 * How many documents the dialog acts on: the record ids a row menu hands
		 * in, else the files ticked in the Files tab (dossiq #6603).
		 *
		 * @return {number} The number of documents.
		 */
		selectedCount() {
			return this.selectedIds.length > 0
				? this.selectedIds.length
				: this.fileIds.length
		},

		/**
		 * Whether the action has run (a result or an error shows), so the
		 * button closes rather than cancels (dossiq #6604).
		 *
		 * @return {boolean} True once there is something to close.
		 */
		ranOrFailed() {
			return this.results.length > 0 || this.error !== ''
		},

		/**
		 * Confidentiality dropdown options for the `confidentiality` mode.
		 *
		 * @return {Array} The classification options.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		classificationOptions() {
			return buildClassificationOptions(this.t.bind(this))
		},

		/**
		 * The dialog title for the active mode.
		 *
		 * @return {string} The title.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		title() {
			if (this.mode === 'confidentiality')
				return this.t('dossiq', 'Change confidentiality')
			if (this.mode === 'zip') return this.t('dossiq', 'Download ZIP')
			if (this.mode === 'copy-to-case')
				return this.t('dossiq', 'Copy to another case')
			if (this.mode === 'merge-pdf') return this.t('dossiq', 'Merge into PDF')
			return this.t('dossiq', 'Mark as final')
		},

		/**
		 * The confirm button's label for the active mode.
		 *
		 * @return {string} The label.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		confirmLabel() {
			if (this.mode === 'zip') return this.t('dossiq', 'Download')
			if (this.mode === 'copy-to-case') return this.t('dossiq', 'Copy')
			if (this.mode === 'merge-pdf') return this.t('dossiq', 'Merge')
			return this.t('dossiq', 'Apply')
		},

		/**
		 * How many of the bulk endpoint's per-item results succeeded.
		 *
		 * @return {number} The success count.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		succeededCount() {
			return this.results.filter((r) => r && r.success !== false).length
		},
	},

	methods: {
		/**
		 * Run the gesture for the active `mode`.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async onConfirm() {
			const gesture = MODE_GESTURES.get(this.mode) ?? downloadZipGesture
			return gesture(this)
		},

		/**
		 * Find cases to copy to by number or title; this case is left out.
		 *
		 * @param {string} query What the reader typed.
		 * @return {Promise<void>}
		 * @spec openspec/specs/documents-copy-to-case/spec.md#requirement-documents-are-copied-to-a-case-the-caller-may-add-to
		 */
		async searchCases(query) {
			const term = String(query ?? '').trim()
			if (term === '') {
				this.caseOptions = []
				return
			}
			try {
				const url = generateUrl('/apps/openregister/api/objects/dossiq/case')
				const { data } = await axios.get(
					`${url}?_search=${encodeURIComponent(term)}&_limit=20`,
				)
				this.caseOptions = (data?.results || [])
					.filter(
						(row) =>
							row && row.id && String(row.id) !== this.resolvedCaseId,
					)
					.map((row) => ({
						id: String(row.id),
						label: [row.identifier, row.title]
							.filter(Boolean)
							.join(' · '),
					}))
			} catch {
				this.caseOptions = []
			}
		},

		/**
		 * Have the case merge the ticked files, in order, into one PDF.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/documents-merge-pdf/spec.md#requirement-a-cases-documents-are-merged-into-one-pdf-by-filinq
		 */
		async mergePdf() {
			if (this.resolvedCaseId === '') return
			this.busy = true
			this.error = ''
			try {
				const url = generateUrl(
					`/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/dossier/merge`,
				)
				await axios.post(url, { fileIds: [...this.fileIds] })
				showSuccess(this.t('dossiq', 'The PDF was added to the case'))
				emit('cn:page:refresh')
				this.$emit('close')
			} catch (failure) {
				this.error =
					failure?.response?.data?.message
					|| this.t('dossiq', 'The documents could not be merged')
				showError(this.error)
			} finally {
				this.busy = false
			}
		},

		/**
		 * The informatieobject ids behind the selected join rows.
		 *
		 * 🔴 SENDING `selectedIds` STRAIGHT THROUGH IS A SILENT NO-OP, and it
		 * shipped that way. `/api/informatieobjecten/bulk/status` resolves each
		 * id in the `informatieobject` schema, and a `zaakinformatieobject` id
		 * is not in it, so every item came back a miss, the dialog rendered its
		 * per-item results as if something had happened, and both documents
		 * stayed `draft`. The e2e test that reads the stored status after the
		 * confirm is what caught it; the unit test did not, because it mocked
		 * the POST and asserted the ids this component had assumed.
		 *
		 * One GET per selected row is the honest cost of a list over the join.
		 * A selection is a handful of rows, and the widget hands over ids only,
		 * not the extended rows it already holds.
		 *
		 * A row that cannot be resolved is dropped rather than passed on, so a
		 * broken link never reaches an endpoint that would report it as a
		 * document failure.
		 *
		 * @return {Promise<Array<string>>} The document ids to act on.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async resolveDocumentIds() {
			if (this.selectedIds.length === 0) {
				return this.resolveFromFileId()
			}

			const resolved = []

			for (const joinId of this.selectedIds) {
				const url = generateUrl(
					'/apps/openregister/api/objects/{register}/{schema}/{id}',
					{
						register: 'dossiq',
						schema: 'zaakinformatieobject',
						id: joinId,
					},
				)
				const { data } = await axios.get(url)
				const document = (data && data.informatieobject) || ''
				const id =
					typeof document === 'object' && document !== null
						? String(document.id || '')
						: String(document)

				if (id !== '') {
					resolved.push(id)
				}
			}

			return resolved
		},

		/**
		 * The informatieobject ids behind the clicked file node, or behind the
		 * files ticked in the bulk bar.
		 *
		 * The case's dossier listing is the one endpoint that carries every
		 * record together with its `fileId`, which is how DocumentMetadataDialog
		 * finds the record for the same node. A file with no record yet (the
		 * projection listener may not have run) resolves to nothing, and the
		 * act reports that it changed nothing rather than posting an empty id
		 * an endpoint would answer as a miss.
		 *
		 * @return {Promise<Array<string>>} The document ids, or an empty list.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async resolveFromFileId() {
			const wanted = [...this.fileIds, this.fileId]
				.map((value) => Number(value))
				.filter((value) => Number.isFinite(value) && value > 0)
			if (wanted.length === 0 || this.resolvedCaseId === '') {
				return []
			}
			const url = generateUrl(
				`/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/dossier`,
			)
			const { data } = await axios.get(url)
			const rows = Array.isArray(data?.informatieobjecten)
				? data.informatieobjecten
				: []
			return rows
				.filter((row) => wanted.includes(Number(row.fileId)))
				.map((row) => String(row.id || ''))
				.filter((id) => id !== '')
		},

		/**
		 * Run one of the two bulk mutation endpoints and report the per-item
		 * results, mirroring DossierTab's old `runBulk()`.
		 *
		 * @param {string} path The API path.
		 * @param {object} extra The mode-specific request body fields.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async runBulk(path, extra) {
			this.busy = true
			this.error = ''
			try {
				const ids = await this.resolveDocumentIds()

				// 🔴 AN EMPTY ID LIST IS A REFUSAL, NOT A RUN. Both endpoints
				// answer 200 with an empty per-item list for an empty request,
				// which rendered as "0 of 0 document(s) updated" -- a success
				// sentence over an act that never had a document to act on.
				// It happens for real: a file dropped a moment ago has no
				// informatieobject record until the projection listener runs.
				if (ids.length === 0) {
					this.showFailure(this.noDocumentSentence())
					return
				}

				await this.postBulk(path, { ids, ...extra })
			} catch {
				this.showFailure(this.t('dossiq', 'Bulk action failed'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * Keep a failure sentence and show it.
		 *
		 * @param {string} sentence The sentence.
		 * @return {void}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		showFailure(sentence) {
			this.error = sentence
			showError(this.error)
		},

		/**
		 * What to say when the selection names no document record.
		 *
		 * @return {string} The sentence.
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		noDocumentSentence() {
			if (this.fileName === '') {
				return this.t(
					'dossiq',
					'No document record was found, so nothing was changed',
				)
			}
			return this.t(
				'dossiq',
				'No document record was found for {name}, so nothing was changed',
				{ name: this.fileName },
			)
		},

		/**
		 * Post the bulk request, say what it changed, and refresh the page.
		 *
		 * @param {string} path The API path.
		 * @param {object} body The ids and the mode-specific fields.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async postBulk(path, body) {
			const { data } = await axios.post(generateUrl(path), body)
			this.results = data.results || []

			// 🔴 A 200 IS NOT A RESULT. Both endpoints answer 200 with a
			// per-item list, and each entry carries its own `success`, so a
			// request where every single item failed came back 200 and this
			// said "Bulk action applied" over the top of it. That toast is
			// why nothing on screen contradicted the join-id bug for as long
			// as it shipped. The reader is told what actually happened now.
			if (this.results.length > 0 && this.succeededCount === 0) {
				this.showFailure(this.t('dossiq', 'Bulk action changed nothing'))
			} else {
				showSuccess(
					this.n(
						'dossiq',
						'{count} of {total} document updated',
						'{count} of {total} documents updated',
						this.results.length,
						{
							count: this.succeededCount,
							total: this.results.length,
						},
					),
				)
			}

			emit('cn:page:refresh')
		},

		/**
		 * Download the selection as a ZIP, scoped to the current case.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		async downloadZip() {
			if (this.resolvedCaseId === '') return
			this.busy = true
			this.error = ''
			try {
				const url = generateUrl(
					`/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/dossier/zip`,
				)
				const { data } = await axios.post(
					url,
					{ ids: this.selectedIds },
					{ responseType: 'blob' },
				)
				const objectUrl = window.URL.createObjectURL(data)
				const link = document.createElement('a')
				link.href = objectUrl
				link.download = `dossier-${this.resolvedCaseId}.zip`
				link.click()
				window.URL.revokeObjectURL(objectUrl)
				this.$emit('close')
			} catch {
				this.error = this.t('dossiq', 'ZIP export failed')
				showError(this.error)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Close the dialog.
		 *
		 * @return {void}
		 * @spec openspec/specs/document-zaakdossier/spec.md
		 */
		onClose() {
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.bulk-document-dialog {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-block-end: 12px;
}

.bulk-document-dialog__count {
	font-weight: 600;
}

.bulk-document-dialog__intro {
	color: var(--color-text-maxcontrast);
}
</style>
