<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Bulk reassignment modal (handler-vervanging-waarneming) — isolated CnDialog
  per ADR-004. Coordinator transfers all (or a case-type-filtered subset of) a
  departing handler's open cases and tasks to another handler. A mandatory
  non-mutating preview is shown before execute; per-item results are displayed
  after. The backend gate-checks the coordinator role.

  @spec openspec/specs/handler-vervanging-waarneming/spec.md
-->
<template>
	<CnDialog
		:name="t('dossiq', 'Hand over work')"
		:open="true"
		size="large"
		@update:open="onDialogClose"
		@closing="$emit('close')">
		<div class="bulk-reassign">
			<div class="form-row">
				<div class="form-group">
					<NcTextField
						v-model="fromUser"
						:label="t('dossiq', 'Hand over from')"
						:placeholder="t('dossiq', 'Departing handler…')"
						:helperText="t('dossiq', 'Their closed and archived cases stay in their name.')" />
				</div>
				<div class="form-group">
					<NcTextField
						v-model="toUser"
						:label="t('dossiq', 'Hand over to')"
						:placeholder="t('dossiq', 'Receiving handler…')"
						:helperText="t('dossiq', 'Gets one digest message, not one per case or task.')" />
				</div>
			</div>

			<div class="form-group">
				<NcSelect
					v-model="selectedCaseType"
					:options="caseTypes"
					:inputLabel="t('dossiq', 'Case type only (optional)')"
					:placeholder="t('dossiq', 'All case types')"
					:aria-label-combobox="t('dossiq', 'Limit to case type')"
					label="title"
					trackBy="id" />
			</div>

			<NcButton
				variant="secondary"
				:disabled="!fromUser || loadingPreview"
				@click="loadPreview">
				<template v-if="loadingPreview" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ t('dossiq', 'Preview affected work') }}
			</NcButton>

			<!-- Mandatory preview table -->
			<div
				v-if="preview"
				class="bulk-reassign__preview"
				data-testid="reassign-preview">
				<h4>
					{{
						t('dossiq', 'What moves: {cases} and {tasks}', {
							cases: n('dossiq', '{count} open case', '{count} open cases', previewCaseCount, { count: previewCaseCount }),
							tasks: n('dossiq', '{count} open task', '{count} open tasks', previewTaskCount, { count: previewTaskCount }),
						})
					}}
				</h4>
				<p class="bulk-reassign__note">
					{{ t('dossiq', 'See first, then execute. This preview changes nothing.') }}
				</p>
				<NcEmptyContent
					v-if="previewCount === 0"
					:name="t('dossiq', 'No open work to reassign')" />
				<table v-else class="bulk-reassign__table">
					<thead>
						<tr>
							<th scope="col">{{ t('dossiq', 'Type') }}</th>
							<th scope="col">{{ t('dossiq', 'Title') }}</th>
							<th scope="col">{{ t('dossiq', 'Case type') }}</th>
							<th scope="col">{{ t('dossiq', 'Status') }}</th>
							<th scope="col">{{ t('dossiq', 'Next deadline') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in previewRows"
							:key="`${row.type}-${row.id}`">
							<td>
								{{
									row.type === 'case'
										? t('dossiq', 'Case')
										: t('dossiq', 'Task')
								}}
							</td>
							<td>{{ row.title }}</td>
							<td>{{ row.caseTypeName }}</td>
							<td>{{ row.status }}</td>
							<td>{{ row.deadline || '—' }}</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Per-item execution results -->
			<div
				v-if="results"
				class="bulk-reassign__results"
				data-testid="reassign-results">
				<h4>{{ t('dossiq', 'Reassignment result') }}</h4>
				<p>
					{{
						t(
							'dossiq',
							'{ok} succeeded, {fail} failed (batch {batch})',
							{
								ok: results.succeeded,
								fail: results.failed,
								batch: results.batchId,
							},
						)
					}}
				</p>
				<ul>
					<li
						v-for="r in results.results"
						:key="`${r.type}-${r.id}`"
						:class="r.success ? 'ok' : 'fail'">
						{{ r.title || r.id }} —
						{{
							r.success
								? t('dossiq', 'reassigned')
								: t('dossiq', 'failed')
						}}
					</li>
				</ul>
			</div>

			<p v-if="serverError" class="form-error form-error--server" role="alert">
				{{ serverError }}
			</p>
		</div>

		<template #actions>
			<NcButton variant="tertiary" @click="$emit('close')">
				{{ t('dossiq', 'Close') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!canExecute" @click="execute">
				<template v-if="executing" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ t('dossiq', 'Reassign all') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { getLanguage } from '@nextcloud/l10n'
import {
	NcButton,
	NcEmptyContent,
	NcLoadingIcon,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import { modalForm } from '../mixins/modalForm.js'
import {
	executeReassignment,
	previewReassignment,
} from '../services/substitutionApi.js'
import { taskStateLabel } from '../utils/taskStateLabel.js'

/**
 * A preview date as the board draws it: day and short month in the reader's language ('12 nov').
 *
 * @param {string} value An ISO date or date-time.
 * @return {string} The date, or '' when there is none.
 */
function shortDate(value) {
	const day = String(value || '').slice(0, 10)
	const date = new Date(`${day}T12:00:00`)
	if (day === '' || Number.isNaN(date.getTime())) {
		return ''
	}
	return date.toLocaleDateString(String(getLanguage() || 'en').replace('_', '-'), { day: 'numeric', month: 'short' })
}

export default {
	name: 'BulkReassignModal',
	components: {
		NcButton,
		CnDialog,
		NcEmptyContent,
		NcLoadingIcon,
		NcSelect,
		NcTextField,
	},

	mixins: [modalForm],

	emits: ['reassigned', 'close'],
	data() {
		return {
			fromUser: '',
			toUser: '',
			selectedCaseType: null,
			caseTypes: [],
			caseTypeMap: {},
			statusTypeMap: {},
			preview: null,
			results: null,
			loadingPreview: false,
			executing: false,
			serverError: '',
		}
	},

	computed: {
		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		previewCount() {
			if (!this.preview) {
				return 0
			}
			return this.preview.cases.length + this.preview.tasks.length
		},

		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		previewCaseCount() {
			return this.preview ? this.preview.cases.length : 0
		},

		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		previewTaskCount() {
			return this.preview ? this.preview.tasks.length : 0
		},

		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		previewRows() {
			if (!this.preview) {
				return []
			}
			const caseRows = this.preview.cases.map((c) => ({
				type: 'case',
				id: c.id,
				title: c.title || '—',
				caseTypeName: this.caseTypeMap[c.caseType] || '',
				status: this.statusTypeMap[c.status] || c.status || '',
				deadline: shortDate(c.deadline),
			}))
			const taskRows = this.preview.tasks.map((tk) => ({
				type: 'task',
				id: tk.id,
				title: tk.title || '—',
				caseTypeName: '',
				status: taskStateLabel(tk.status),
				deadline: shortDate(tk.dueDate),
			}))
			return [...caseRows, ...taskRows]
		},

		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		canExecute() {
			return (
				!!this.fromUser
				&& !!this.toUser
				&& !!this.preview
				&& this.previewCount > 0
				&& !this.executing
			)
		},
	},

	async mounted() {
		await Promise.all([this.loadCaseTypes(), this.loadStatusTypes()])
	},

	methods: {
		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		async loadCaseTypes() {
			try {
				const results = await this.objectStore.fetchCollection('caseType', {
					_limit: 200,
				})
				this.caseTypes = Array.isArray(results) ? results : []
				const map = {}
				for (const ct of this.caseTypes) {
					map[ct.id] = ct.title
				}
				this.caseTypeMap = map
			} catch {
				this.caseTypes = []
			}
		},

		/**
		 * The status type names, so a case's status reads as a name and not as its id.
		 *
		 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
		 */
		async loadStatusTypes() {
			try {
				const results = await this.objectStore.fetchCollection('statusType', { _limit: 500 })
				const map = {}
				for (const st of (Array.isArray(results) ? results : [])) {
					if (st && st.id) {
						map[st.id] = st.name || st.title || ''
					}
				}
				this.statusTypeMap = map
			} catch {
				this.statusTypeMap = {}
			}
		},

		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		async loadPreview() {
			this.serverError = ''
			this.results = null
			this.loadingPreview = true
			try {
				this.preview = await previewReassignment(
					this.fromUser.trim(),
					this.selectedCaseType ? this.selectedCaseType.id : undefined,
				)
			} catch (err) {
				this.serverError =
					err?.response?.data?.error
					|| err?.message
					|| t('dossiq', 'Preview failed.')
			} finally {
				this.loadingPreview = false
			}
		},

		/** @spec openspec/specs/handler-vervanging-waarneming/spec.md */
		async execute() {
			this.serverError = ''
			this.executing = true
			try {
				this.results = await executeReassignment(
					this.fromUser.trim(),
					this.toUser.trim(),
					this.selectedCaseType ? this.selectedCaseType.id : undefined,
				)
				this.preview = null
				this.$emit('reassigned', this.results)
			} catch (err) {
				this.serverError =
					err?.response?.data?.error
					|| err?.message
					|| t('dossiq', 'Reassignment failed.')
			} finally {
				this.executing = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use './modalForm.scss' as form;

.bulk-reassign {
	@include form.form-stack;
}

@include form.form-rows;

@include form.form-group;

.bulk-reassign__note {
	margin: 0 0 8px;
	color: var(--color-text-maxcontrast);
}

.bulk-reassign__table {
	width: 100%;
	border-collapse: collapse;
	font-size: 0.875rem;
}

.bulk-reassign__table th,
.bulk-reassign__table td {
	text-align: left;
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
}

.bulk-reassign__results .ok {
	color: var(--color-success);
}

.bulk-reassign__results .fail {
	color: var(--color-error);
}

@include form.form-errors;
</style>
