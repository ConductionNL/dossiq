<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Board DqVthSettings' last band, "Workflows, voorbeeldweergave en
  DSO-toewijzing": the package's flows with version and state and their acts
  (activate or deactivate through the lifecycle routes, view in the flow
  editor, download as JSON), its first active checklist as the phone shows
  it, and the DSO field mapping, which integriq keeps.

  @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
-->
<template>
	<div class="dq-workflows-band" data-testid="package-workflows-band">
		<div class="dq-workflows-band__flows">
			<h3 class="dq-workflows-band__heading">
				{{ t('dossiq', 'Workflows') }}
			</h3>
			<p v-if="loading" class="dq-workflows-band__muted">
				{{ t('dossiq', 'Loading workflows…') }}
			</p>
			<p v-else-if="error" class="dq-workflows-band__muted">
				{{ error }}
			</p>
			<p v-else-if="rows.length === 0" class="dq-workflows-band__muted">
				{{ t('dossiq', 'This package installed no workflows here.') }}
			</p>
			<table v-else class="dq-workflows-band__table">
				<thead>
					<tr>
						<th scope="col">{{ t('dossiq', 'Workflow') }}</th>
						<th scope="col">{{ t('dossiq', 'Version') }}</th>
						<th scope="col">{{ t('dossiq', 'Standing') }}</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('dossiq', 'Actions')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in rows"
						:key="row.id"
						data-testid="package-workflow-row">
						<td>{{ row.title }}</td>
						<td>{{ row.version }}</td>
						<td>
							<CnStatusBadge
								:label="row.state"
								:variant="row.active ? 'success' : 'default'"
								size="small" />
						</td>
						<td>
							<div class="dq-workflows-band__acts">
								<NcButton
									v-if="row.act"
									size="small"
									variant="secondary"
									:disabled="busy === row.id"
									@click="runAct(row)">
									{{
										row.act === 'deactivate'
											? t('dossiq', 'Deactivate')
											: t('dossiq', 'Activate')
									}}
								</NcButton>
								<NcButton
									size="small"
									variant="tertiary"
									:href="flowUrl(row.id)">
									{{ t('dossiq', 'View') }}
								</NcButton>
								<NcButton
									size="small"
									variant="tertiary"
									@click="download(row.id)">
									{{ t('dossiq', 'Download JSON') }}
								</NcButton>
							</div>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="dq-workflows-band__muted">
				{{
					t(
						'dossiq',
						'View opens the diagram in the flow editor. A workflow is configuration of the case type, not code.',
					)
				}}
			</p>
		</div>

		<div class="dq-workflows-band__preview">
			<h3 class="dq-workflows-band__heading">
				{{ t('dossiq', 'Mobile preview of a checklist') }}
			</h3>
			<div
				v-if="checklist"
				class="dq-workflows-band__phone"
				data-testid="package-checklist-preview">
				<p class="dq-workflows-band__phone-title">
					{{ checklist.name }}
				</p>
				<ol class="dq-workflows-band__questions">
					<li v-for="question in questions" :key="question.number">
						{{ question.label }}
						<span class="dq-workflows-band__muted"
							>({{
								question.required
									? t('dossiq', '{kind}, required', {
											kind: question.kind,
										})
									: question.kind
							}})</span
						>
						<span v-if="question.help" class="dq-workflows-band__help">{{
							t('dossiq', 'Help text: {text}', { text: question.help })
						}}</span>
					</li>
				</ol>
			</div>
			<p v-else-if="!loading" class="dq-workflows-band__muted">
				{{ t('dossiq', 'No active checklist to preview.') }}
			</p>
		</div>

		<div class="dq-workflows-band__dso">
			<h3 class="dq-workflows-band__heading">
				{{ t('dossiq', 'DSO field mapping') }}
			</h3>
			<p v-if="!integriqUrl" class="dq-workflows-band__muted">
				{{
					t(
						'dossiq',
						'The {app} app is not installed, so there is nothing to list here.',
						{ app: 'integriq' },
					)
				}}
			</p>
			<p v-else>
				<a :href="integriqUrl">{{
					t('dossiq', 'Manage the field mapping in integriq')
				}}</a>
			</p>
		</div>
	</div>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import {
	previewChecklist,
	previewQuestions,
	workflowRows,
} from '../../../utils/packageWorkflows.js'

const OBJECTS = '/apps/openregister/api/objects/dossiq'

export default {
	name: 'PackageWorkflowsBand',

	components: {
		CnStatusBadge,
		NcButton,
	},

	props: {
		/**
		 * The installed package as the server lists it, `{ lists: { flows, checklists } }`.
		 */
		pkg: {
			type: Object,
			required: true,
		},

		/**
		 * Where integriq keeps the DSO mapping, or '' when integriq is not installed.
		 */
		integriqUrl: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			flows: [],
			checklists: [],
			loading: true,
			error: '',
			busy: '',
		}
	},

	computed: {
		rows() {
			return workflowRows(this.pkg?.lists?.flows, this.flows)
		},

		checklist() {
			return previewChecklist(this.pkg?.lists?.checklists, this.checklists)
		},

		questions() {
			return previewQuestions(this.checklist)
		},
	},

	created() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the package's flows and checklists, one list request each.
		 *
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const [flows, checklists] = await Promise.all([
					axios.get(generateUrl(`${OBJECTS}/workflowTemplate`), {
						params: { _limit: 500 },
					}),
					axios.get(
						generateUrl(`${OBJECTS}/inspectionChecklistTemplate`),
						{ params: { _limit: 200 } },
					),
				])
				this.flows = flows.data?.results ?? []
				this.checklists = checklists.data?.results ?? []
			} catch {
				this.error = t('dossiq', 'The workflows could not be read.')
			} finally {
				this.loading = false
			}
		},

		flowUrl(id) {
			return generateUrl(`/apps/dossiq/flows/${encodeURIComponent(id)}`)
		},

		/**
		 * Activate a draft (publish) or deactivate an active flow (deprecate),
		 * through the lifecycle routes that guard both.
		 *
		 * @param {{id: string, act: string, title: string}} row The row.
		 * @return {Promise<void>}
		 */
		async runAct(row) {
			const route = row.act === 'deactivate' ? 'deprecate' : 'publish'
			this.busy = row.id
			try {
				await axios.post(
					generateUrl(
						`/apps/dossiq/api/workflow-definitions/${encodeURIComponent(row.id)}/${route}`,
					),
				)
				showSuccess(
					row.act === 'deactivate'
						? t('dossiq', '{name} is no longer active.', {
								name: row.title,
							})
						: t('dossiq', '{name} is active.', { name: row.title }),
				)
				await this.load()
			} catch (e) {
				showError(
					e?.response?.data?.message
						|| e?.response?.data?.error
						|| t('dossiq', 'That change could not be saved.'),
				)
			} finally {
				this.busy = ''
			}
		},

		/**
		 * Save one flow as a JSON file, as it is stored.
		 *
		 * @param {string} id The flow id.
		 * @return {void}
		 * @spec openspec/specs/vth-admin-settings/spec.md
		 */
		download(id) {
			const flow = this.flows.find((object) => String(object?.id) === id)
			if (!flow) {
				return
			}
			const blob = new Blob([JSON.stringify(flow, null, 2)], {
				type: 'application/json',
			})
			const link = document.createElement('a')
			link.href = URL.createObjectURL(blob)
			link.download = `${
				(flow.title || id)
					.replace(/[^\p{L}\p{N}]+/gu, '-')
					.replace(/^-|-$/g, '')
					.toLowerCase() || id
			}.json`
			link.click()
			URL.revokeObjectURL(link.href)
		},
	},
}
</script>

<style scoped>
.dq-workflows-band {
	display: grid;
	grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
	gap: calc(var(--default-grid-baseline, 4px) * 6);
}

.dq-workflows-band__flows {
	grid-column: 1 / -1;
}

@media (max-width: 768px) {
	.dq-workflows-band {
		grid-template-columns: minmax(0, 1fr);
	}
}

.dq-workflows-band__heading {
	margin: 0 0 calc(var(--default-grid-baseline, 4px) * 2);
	font-size: var(--default-font-size);
	font-weight: bold;
}

.dq-workflows-band__table {
	width: 100%;
	border-collapse: collapse;
}

.dq-workflows-band__table th {
	text-align: start;
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	background: var(--color-background-dark);
}

.dq-workflows-band__table th,
.dq-workflows-band__table td {
	padding: calc(var(--default-grid-baseline, 4px) * 2);
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.dq-workflows-band__acts {
	display: flex;
	flex-wrap: nowrap;
	gap: var(--default-grid-baseline, 4px);
	justify-content: flex-end;
}

.dq-workflows-band__phone {
	max-width: 280px;
	padding: calc(var(--default-grid-baseline, 4px) * 4);
	border: 2px solid var(--color-border-dark);
	border-radius: calc(var(--border-radius-large, 12px) * 2);
}

.dq-workflows-band__phone-title {
	font-weight: bold;
}

.dq-workflows-band__questions {
	padding-inline-start: calc(var(--default-grid-baseline, 4px) * 5);
}

.dq-workflows-band__help {
	display: block;
	color: var(--color-text-maxcontrast);
}

.dq-workflows-band__muted {
	color: var(--color-text-maxcontrast);
}
</style>
