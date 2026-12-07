<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
	The cards a case type declares for its Overview tab (`overviewSections`).

	A case type is configuration, so a complaint, a tender and a grant get their
	own cards without a component of their own: each section names a title and
	rows, and a row reads a field of the case. Text on the rows comes from the
	case type as an organisation wrote it.

	@spec openspec/specs/case-page/spec.md
-->
<template>
	<div v-if="sections.length > 0" class="case-overview-sections" data-testid="case-overview-sections">
		<section
v-for="section in sections"
			:key="section.id"
			class="case-overview-sections__card"
			:aria-labelledby="`case-section-${section.id}`"
			data-testid="case-overview-section">
			<div class="case-overview-sections__head">
				<h3 :id="`case-section-${section.id}`">
					{{ section.title }}
				</h3>
				<span v-if="section.pill" class="case-overview-sections__pill">{{ section.pill }}</span>
			</div>
			<p v-if="section.intro" class="case-overview-sections__note">
				{{ section.intro }}
			</p>
			<div v-if="section.choice === 'finding'" class="case-overview-sections__choice" data-testid="case-overview-section-choice">
				<p v-if="finding.state === 'error'" class="case-overview-sections__note">
					{{ t('dossiq', 'The verdicts could not be read.') }}
				</p>
				<div
v-else-if="finding.verdicts.length > 0"
					role="radiogroup"
					class="case-overview-sections__options"
					:aria-labelledby="`case-section-${section.id}`">
					<label
v-for="verdict in finding.verdicts"
						:key="verdict.key"
						class="case-overview-sections__option"
						:class="{ 'case-overview-sections__option--chosen': chosenVerdict === verdict.key }"
						data-testid="case-overview-section-option">
						<input
type="radio"
							:name="`case-section-${section.id}-choice`"
							:value="verdict.key"
							:checked="chosenVerdict === verdict.key"
							:disabled="finding.saving"
							@change="pickVerdict(verdict.key)">
						<span>
							<strong>{{ verdict.label }}</strong>
							<span v-if="verdict.hint" class="case-overview-sections__option-hint">{{ verdict.hint }}</span>
						</span>
					</label>
				</div>
				<p v-if="recordedFinding && !verdictPending" class="case-overview-sections__note" data-testid="case-overview-section-recorded">
					{{ t('dossiq', 'Recorded on {date}: {motivation}', { date: recordedDate, motivation: recordedFinding.motivation || '—' }) }}
				</p>
				<template v-if="verdictPending">
					<NcTextArea
						:model-value="finding.motivation"
						data-testid="case-overview-section-motivation"
						:label="t('dossiq', 'Motivation')"
						resize="vertical"
						@update:model-value="finding.motivation = $event" />
					<div class="case-overview-sections__actions">
						<NcButton
							data-testid="case-overview-section-record"
							variant="primary"
							:disabled="finding.saving || finding.motivation.trim() === ''"
							@click="recordVerdict">
							{{ finding.saving ? t('dossiq', 'Saving…') : t('dossiq', 'Record finding') }}
						</NcButton>
						<NcButton data-testid="case-overview-section-cancel" :disabled="finding.saving" @click="cancelVerdict">
							{{ t('dossiq', 'Cancel') }}
						</NcButton>
					</div>
				</template>
				<p v-if="finding.error" class="case-overview-sections__error" role="alert">
					{{ finding.error }}
				</p>
			</div>
			<dl
v-if="section.rows.length > 0"
				class="case-overview-sections__rows"
				:class="{ 'case-overview-sections__rows--two': section.columns === 2 }">
				<div v-for="row in section.rows" :key="row.label">
					<dt>{{ row.label }}</dt>
					<dd :class="{ 'case-overview-sections__value--muted': row.muted }">
						{{ row.value }}
					</dd>
				</div>
			</dl>
			<div v-if="section.table" class="case-overview-sections__table" data-testid="case-overview-section-table">
				<h4 v-if="section.table.title" :id="`case-section-${section.id}-table`">
					{{ section.table.title }}
				</h4>
				<p v-if="section.table.state === 'error'" class="case-overview-sections__note">
					{{ t('dossiq', 'This list could not be read.') }}
				</p>
				<p v-else-if="section.table.state === 'ready' && section.table.rows.length === 0" class="case-overview-sections__note">
					{{ section.table.empty }}
				</p>
				<table v-else-if="section.table.rows.length > 0" :aria-labelledby="section.table.title ? `case-section-${section.id}-table` : null">
					<thead>
						<tr>
							<th v-for="(column, index) in section.table.columns" :key="index" scope="col">
								{{ column }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(row, rowIndex) in section.table.rows" :key="rowIndex">
							<td v-for="(cell, index) in row" :key="index">
								<span v-if="toneOf(section.table, rowIndex, index)" class="case-overview-sections__cell-pill" :class="[`case-overview-sections__cell-pill--${toneOf(section.table, rowIndex, index)}`]">{{ cell }}</span>
								<template v-else>
									{{ cell }}
								</template>
								<span v-if="subOf(section.table, rowIndex, index)" class="case-overview-sections__cell-sub">{{ subOf(section.table, rowIndex, index) }}</span>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<NcButton
v-if="section.pendingAction"
				class="case-overview-sections__pending"
				disabled
				data-testid="case-overview-section-pending-action">
				{{ section.pendingAction }}
			</NcButton>
			<p v-if="section.note" class="case-overview-sections__note">
				{{ section.note }}
			</p>
			<p v-for="(paragraph, index) in section.notes" :key="`note-${index}`" class="case-overview-sections__note">
				{{ paragraph }}
			</p>
		</section>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import { formatDate } from '../../../utils/caseHelpers.js'
import { choiceOf, lookupParamsOf, lookupPathOf, recordSchemasOf, resolveOverviewSections, rowSourcePathOf, rowSourcesOf } from '../../../utils/caseOverviewSections.js'

export default {
	name: 'CaseOverviewSections',

	components: { NcButton, NcTextArea },

	inject: {
		// The records the detail page's `visibilityContext` read beside the case
		// (`@context.caseType`), the same row this widget's `visibleWhen` asks.
		// Null outside a detail page.
		cnDetailVisibilityRows: { default: null },
	},

	props: {
		/** The case, as the detail page loaded it. */
		objectData: {
			type: Object,
			default: null,
		},
	},

	data() {
		return {
			declared: [],
			records: {},
			lookups: {},
			sources: {},
			// The verdict choice (`choice: finding`): what the case type offers, the case's findings, the reader's pick.
			finding: { state: 'idle', verdicts: [], findings: [], picked: null, motivation: '', saving: false, error: '' },
		}
	},

	computed: {
		/**
		 * The case and whether a section lets the reader choose a verdict, as one key to watch.
		 *
		 * @return {string}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		findingKey() {
			const id = this.objectData?.id ?? this.objectData?.uuid ?? ''
			const chooses = (this.contextSections ?? this.declared).some((section) => choiceOf(section) === 'finding')
			return chooses && id ? String(id) : ''
		},

		/**
		 * @return {object|null} The case's newest finding, or null.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		recordedFinding() {
			return this.finding.findings[0] ?? null
		},

		/**
		 * @return {string|null} The verdict the radio group shows: the reader's pick, else the newest finding's.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		chosenVerdict() {
			return this.finding.picked ?? this.recordedFinding?.verdict ?? null
		},

		/**
		 * @return {boolean} Whether the reader picked a verdict that is not recorded yet.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		verdictPending() {
			return this.finding.picked !== null && this.finding.picked !== (this.recordedFinding?.verdict ?? null)
		},

		/**
		 * @return {string} The day the newest finding was recorded, in words.
		 */
		recordedDate() {
			const at = this.recordedFinding?.recordedAt
			return typeof at === 'string' && at !== '' ? formatDate(at) : '—'
		},

		/**
		 * @return {Array<object>} The sections with their rows filled from the case.
		 *
		 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
		 */
		sections() {
			return resolveOverviewSections(this.contextSections ?? this.declared, this.objectData, this.records, this.lookups, this.sources)
		},

		/**
		 * The sections of the case type the page already read for its
		 * `@context` rows, so the widget sends no read of its own; null when the
		 * page has no such row (outside a detail page), and the widget reads it.
		 *
		 * @return {Array<object>|null} The declared sections, or null.
		 *
		 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
		 */
		contextSections() {
			if (!this.cnDetailVisibilityRows) {
				return null
			}
			const rows = this.cnDetailVisibilityRows.value
			if (!rows || !Object.hasOwn(rows, 'caseType')) {
				// On their way, or the page names no caseType row: draw nothing yet
				// when the rows are pending, read it ourselves when none is named.
				return rows ? null : []
			}
			const declared = rows.caseType?.overviewSections
			return Array.isArray(declared) ? declared : []
		},

		/**
		 * The case and the record schemas its sections name, as one key to watch.
		 *
		 * @return {string}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		recordKey() {
			const id = this.objectData?.id ?? this.objectData?.uuid ?? ''
			return `${id}|${recordSchemasOf(this.contextSections ?? this.declared).join(',')}`
		},

		/**
		 * The case and the case endpoints its rows read, as one key to watch.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
		 */
		sourceKey() {
			const id = this.objectData?.id ?? this.objectData?.uuid ?? ''
			return `${id}|${rowSourcesOf(this.contextSections ?? this.declared).join(',')}`
		},

		/**
		 * Each lookup section with the query it sends, as one key to watch: a
		 * changed case property reads it again.
		 *
		 * @return {string}
		 *
		 * @spec openspec/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
		 */
		lookupKey() {
			const sections = (this.contextSections ?? this.declared).filter((section) => section?.id && section.lookup)
			return JSON.stringify(sections.map((section) => [section.id, lookupPathOf(section), lookupParamsOf(section, this.objectData)]))
		},
	},

	watch: {
		findingKey: {
			immediate: true,
			/**
			 * Read the verdicts and findings again for the new case.
			 *
			 * @return {void}
			 *
			 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
			 */
			handler() {
				this.loadFindings()
			},
		},

		sourceKey: {
			immediate: true,
			/**
			 * Read the case endpoints again for the new case or sections.
			 *
			 * @return {void}
			 *
			 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
			 */
			handler() {
				this.loadSources()
			},
		},

		lookupKey: {
			immediate: true,
			/**
			 * Look the case up again for the new sections or case data.
			 *
			 * @return {void}
			 *
			 * @spec openspec/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
			 */
			handler() {
				this.loadLookups()
			},
		},

		/**
		 * Read the newest record of each schema a section names once the
		 * sections or the case are known.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 * @return {void}
		 */
		recordKey: {
			immediate: true,
			/**
			 * Read the records again for the new case or sections.
			 *
			 * @return {void}
			 *
			 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
			 */
			handler() {
				this.loadRecords()
			},
		},

		'objectData.caseType': {
			immediate: true,
			/**
			 * Reload the sections when the case's type changes.
			 *
			 * @spec openspec/specs/case-page/spec.md
			 * @return {void}
			 */
			handler() {
				this.load()
			},
		},

		/**
		 * Read the case type ourselves once the page's rows turn out to name
		 * no caseType row.
		 *
		 * @param {Array<object>|null} value The sections from the page's rows.
		 * @return {void}
		 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
		 */
		contextSections(value) {
			if (value === null) {
				this.load()
			}
		},
	},

	methods: {
		t,

		/**
		 * The case's findings route.
		 *
		 * @return {string}
		 */
		findingsUrl() {
			return generateUrl('/apps/dossiq/api/cases/' + encodeURIComponent(this.findingKey) + '/findings')
		},

		/**
		 * Read the verdicts the case type offers and the findings the case
		 * holds; a failed read says so in the card.
		 *
		 * @return {Promise<void>} Resolves when read.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async loadFindings() {
			const key = this.findingKey
			this.finding = { state: 'idle', verdicts: [], findings: [], picked: null, motivation: '', saving: false, error: '' }
			if (!key) {
				return
			}
			this.finding.state = 'loading'
			try {
				const { data } = await axios.get(this.findingsUrl())
				if (key !== this.findingKey) {
					return
				}
				this.finding.verdicts = Array.isArray(data?.verdicts) ? data.verdicts : []
				this.finding.findings = Array.isArray(data?.findings) ? data.findings : []
				this.finding.state = 'ready'
			} catch {
				if (key === this.findingKey) {
					this.finding.state = 'error'
				}
			}
		},

		/**
		 * The reader picks a verdict; it is recorded once they wrote why.
		 *
		 * @param {string} key The verdict's key.
		 * @return {void}
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		pickVerdict(key) {
			this.finding.picked = key
			this.finding.error = ''
		},

		/**
		 * Drop the pick; the group shows the recorded verdict again.
		 *
		 * @return {void}
		 */
		cancelVerdict() {
			this.finding.picked = null
			this.finding.motivation = ''
			this.finding.error = ''
		},

		/**
		 * Record the picked verdict with its motivation as a finding on the
		 * case; a refusal (no right to change the case, an undeclared verdict)
		 * stays in the card with the server's reason.
		 *
		 * @return {Promise<void>} Resolves when recorded or refused.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async recordVerdict() {
			if (!this.verdictPending || this.finding.motivation.trim() === '') {
				return
			}
			this.finding.saving = true
			this.finding.error = ''
			try {
				const { data } = await axios.post(this.findingsUrl(), { verdict: this.finding.picked, motivation: this.finding.motivation.trim() })
				this.finding.findings = [data, ...this.finding.findings]
				this.finding.picked = null
				this.finding.motivation = ''
				showSuccess(t('dossiq', 'Finding recorded.'))
			} catch (e) {
				this.finding.error = e?.response?.data?.message || t('dossiq', 'The finding could not be recorded.')
			} finally {
				this.finding.saving = false
			}
		},

		/**
		 * A table cell's muted second line, or ''.
		 *
		 * @param {object} table The resolved table.
		 * @param {number} row The row's index.
		 * @param {number} column The column's index.
		 * @return {string} The line.
		 */
		subOf(table, row, column) {
			return table.subs?.[row]?.[column] || ''
		},

		/**
		 * The tone of a table cell drawn as a pill, or '' for plain text.
		 *
		 * @param {object} table The resolved table.
		 * @param {number} row The row's index.
		 * @param {number} column The column's index.
		 * @return {string} The tone.
		 */
		toneOf(table, row, column) {
			return table.tones?.[row]?.[column] || ''
		},

		/**
		 * Read each case endpoint a row names (`source`); one that cannot be
		 * read is null, so its rows show dashes.
		 *
		 * @return {Promise<void>} Resolves when every endpoint is read.
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
		 */
		async loadSources() {
			const key = this.sourceKey
			const caseId = this.objectData?.id ?? this.objectData?.uuid ?? ''
			const names = rowSourcesOf(this.contextSections ?? this.declared)
			if (!caseId || names.length === 0) {
				this.sources = {}
				return
			}
			const read = await Promise.all(names.map(async (name) => {
				try {
					const { data } = await axios.get(generateUrl(rowSourcePathOf(name, caseId)))
					return [name, data && typeof data === 'object' ? data : null]
				} catch {
					return [name, null]
				}
			}))
			if (key === this.sourceKey) {
				this.sources = Object.fromEntries(read)
			}
		},

		/**
		 * Read what each lookup section finds in its register. A section whose
		 * case data is missing reads nothing; a failed read is null.
		 *
		 * @return {Promise<void>} Resolves when every lookup is read.
		 *
		 * @spec openspec/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register
		 */
		async loadLookups() {
			const key = this.lookupKey
			const sections = (this.contextSections ?? this.declared).filter((section) => section?.id && section.lookup)
			this.lookups = {}
			const read = await Promise.all(sections.map(async (section) => {
				const params = lookupParamsOf(section, this.objectData)
				if (params === null) {
					return [section.id, null]
				}
				try {
					const { data } = await axios.get(generateUrl(lookupPathOf(section)), { params })
					return [section.id, Array.isArray(data?.results) ? data.results : []]
				} catch {
					return [section.id, null]
				}
			}))
			if (key === this.lookupKey) {
				this.lookups = Object.fromEntries(read)
			}
		},

		/**
		 * Read the case's newest record of each schema a section names. A
		 * schema that cannot be read leaves its section's rows as dashes.
		 *
		 * @return {Promise<void>} Resolves when the records are read.
		 *
		 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async loadRecords() {
			const caseId = this.objectData?.id ?? this.objectData?.uuid ?? ''
			const schemas = recordSchemasOf(this.contextSections ?? this.declared)
			if (!caseId || schemas.length === 0) {
				this.records = {}
				return
			}

			const read = await Promise.all(schemas.map(async (schema) => {
				try {
					const { data } = await axios.get(
						generateUrl('/apps/openregister/api/objects/dossiq/' + encodeURIComponent(schema)),
						{ params: { case: caseId, _limit: 1, '_order[@self.created]': 'DESC' } },
					)
					const rows = Array.isArray(data?.results) ? data.results : []
					return [schema, rows[0] ?? {}]
				} catch {
					return [schema, {}]
				}
			}))
			this.records = Object.fromEntries(read)
		},

		/**
		 * Read the sections of the case's type. A case type that cannot be read
		 * draws no sections; the page gates this widget on the same list.
		 *
		 * @return {Promise<void>} Resolves when the sections are known.
		 *
		 * @spec openspec/specs/case-page/spec.md#requirement-a-case-type-declares-its-overview-cards
		 */
		async load() {
			if (this.contextSections !== null) {
				// The page reads the case type for its `@context` rows: share that read.
				return
			}
			const caseType = this.objectData?.caseType
			const id = typeof caseType === 'object' ? caseType?.id : caseType
			if (!id) {
				this.declared = []
				return
			}

			try {
				const { data } = await axios.get(
					generateUrl('/apps/openregister/api/objects/dossiq/caseType/' + encodeURIComponent(id)),
				)
				this.declared = data?.overviewSections || []
			} catch {
				this.declared = []
			}
		},
	},
}
</script>

<style scoped>
/* DqGrant Bewijsstukken: a small data table inside the card, header muted. */
.case-overview-sections .case-overview-sections__table h4 {
	margin: 4px 0 8px;
	color: var(--color-main-text) !important;
	font-size: 14px;
	font-weight: 600;
}

.case-overview-sections .case-overview-sections__table table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}

.case-overview-sections .case-overview-sections__table th,
.case-overview-sections .case-overview-sections__table td {
	padding: 8px 12px 8px 0;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: top;
}

.case-overview-sections .case-overview-sections__table th {
	color: var(--color-text-maxcontrast);
	font-weight: 400;
}

/* DqGrant: the file's checksum muted under its name, the archive state a pill. */
.case-overview-sections .case-overview-sections__cell-sub {
	display: block;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.case-overview-sections .case-overview-sections__cell-pill {
	display: inline-block;
	padding: 3px 10px;
	border-radius: 12px;
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.case-overview-sections .case-overview-sections__cell-pill--success {
	background: color-mix(in srgb, var(--color-success-text, var(--color-success)) 10%, var(--color-main-background));
	color: var(--color-success-text, var(--color-success));
}

.case-overview-sections .case-overview-sections__cell-pill--warning {
	background: color-mix(in srgb, var(--color-warning-text, var(--color-warning)) 10%, var(--color-main-background));
	color: var(--color-warning-text, var(--color-warning));
}

.case-overview-sections .case-overview-sections__cell-pill--error {
	background: color-mix(in srgb, var(--color-error-text, var(--color-error)) 10%, var(--color-main-background));
	color: var(--color-error-text, var(--color-error));
}

/* DqComplaints: label and value side by side in one grid, two pairs a line when
   the section declares two columns. Each selector starts at the widget's root
   class, so it outweighs Nextcloud's bare dt and dd rules (130px wide,
   end-aligned, 12px padding). */
.case-overview-sections {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.case-overview-sections .case-overview-sections__card {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 20px 22px;
	border: 1px solid var(--color-border);
	border-radius: 12px;
	background: var(--color-main-background);
}

.case-overview-sections .case-overview-sections__head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
}

.case-overview-sections .case-overview-sections__head h3 {
	margin: 0;
	/* The theme sets every heading's colour with !important. */
	color: var(--color-text-maxcontrast) !important;
	font-size: 15px;
	font-weight: 600;
	line-height: 1.2;
}

.case-overview-sections .case-overview-sections__pill {
	padding: 3px 10px;
	border-radius: 12px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 13px;
	font-weight: 600;
}

.case-overview-sections .case-overview-sections__rows {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 10px 20px;
	margin: 0;
	padding: 0;
	font-size: 14px;
}

.case-overview-sections .case-overview-sections__rows--two {
	grid-template-columns: max-content 1fr max-content 1fr;
}

.case-overview-sections .case-overview-sections__rows > div {
	display: contents;
}

.case-overview-sections .case-overview-sections__rows dt,
.case-overview-sections .case-overview-sections__rows dd {
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
	font-size: 14px;
	line-height: 1.5;
}

.case-overview-sections .case-overview-sections__rows dt {
	color: var(--color-text-maxcontrast);
	font-weight: 400;
}

.case-overview-sections .case-overview-sections__rows dd {
	color: var(--color-main-text);
	font-weight: 500;
}

.case-overview-sections .case-overview-sections__note {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

/* DqComplaints Oordeel: the verdicts as a radio group, two a line, each its
   label in bold over a muted hint. */
.case-overview-sections .case-overview-sections__choice {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.case-overview-sections .case-overview-sections__options {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 10px;
}

.case-overview-sections .case-overview-sections__option {
	display: flex;
	align-items: flex-start;
	gap: 10px;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: 10px;
	font-size: 14px;
	cursor: pointer;
}

.case-overview-sections .case-overview-sections__option--chosen {
	border-color: var(--color-primary-element);
}

.case-overview-sections .case-overview-sections__option input {
	margin: 3px 0 0;
	accent-color: var(--color-primary-element);
}

.case-overview-sections .case-overview-sections__option strong {
	display: block;
}

.case-overview-sections .case-overview-sections__option-hint {
	color: var(--color-text-maxcontrast);
}

.case-overview-sections .case-overview-sections__actions {
	display: flex;
	gap: 8px;
}

.case-overview-sections .case-overview-sections__rows dd.case-overview-sections__value--muted {
	color: var(--color-text-maxcontrast);
}

.case-overview-sections .case-overview-sections__pending {
	align-self: flex-start;
}

.case-overview-sections .case-overview-sections__error {
	margin: 0;
	color: var(--color-error-text);
	font-size: 14px;
}

@media (max-width: 720px) {
	.case-overview-sections .case-overview-sections__options {
		grid-template-columns: minmax(0, 1fr);
	}

	.case-overview-sections .case-overview-sections__rows--two {
		grid-template-columns: max-content 1fr;
	}
}
</style>
