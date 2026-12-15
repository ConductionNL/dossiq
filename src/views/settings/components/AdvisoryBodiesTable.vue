<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The advisory bodies card on Advanced (board DqAdminAdvanced 'Adviesinstanties'):
  every department and outside body that can receive an advice request, as the
  `advisoryBody` objects in OpenRegister. A search on name or specialisation
  puts the matching bodies on top and leaves the rest to choose; Add and Edit
  open one form that saves the object itself.

  @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
-->
<template>
	<div class="advisory-bodies" data-testid="advisory-bodies">
		<div class="advisory-bodies__toolbar">
			<NcTextField
				v-model="search"
				class="advisory-bodies__search"
				:label="t('dossiq', 'Search by name or specialisation')"
				data-testid="advisory-bodies-search" />
			<NcButton
				variant="secondary"
				data-testid="advisory-bodies-add"
				@click="openForm(null)">
				{{ t('dossiq', 'Add advisory body') }}
			</NcButton>
		</div>

		<p
			v-if="matchNote"
			class="advisory-bodies__note"
			data-testid="advisory-bodies-match-note">
			{{ matchNote }}
		</p>

		<NcLoadingIcon v-if="loading" :size="24" />
		<p
			v-else-if="loadError"
			class="advisory-bodies__note"
			data-testid="advisory-bodies-error">
			{{ loadError }}
		</p>
		<p
			v-else-if="bodies.length === 0"
			class="advisory-bodies__note"
			data-testid="advisory-bodies-empty">
			{{
				t(
					'dossiq',
					'No advisory bodies yet. Add the departments and outside bodies a handler can ask for advice.',
				)
			}}
		</p>
		<table v-else class="advisory-bodies__table">
			<thead>
				<tr>
					<th scope="col">{{ t('dossiq', 'Name') }}</th>
					<th scope="col">{{ t('dossiq', 'Kind') }}</th>
					<th scope="col">{{ t('dossiq', 'Contact group') }}</th>
					<th scope="col">{{ t('dossiq', 'E-mail address') }}</th>
					<th scope="col">{{ t('dossiq', 'Specialisations') }}</th>
					<th scope="col">
						<span class="hidden-visually">{{
							t('dossiq', 'Actions')
						}}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="row in shownRows"
					:key="row.id"
					:class="{ 'advisory-bodies__row--inactive': !row.active }"
					data-testid="advisory-bodies-row">
					<td class="advisory-bodies__name">
						{{ row.name }}
						<span v-if="!row.active" class="advisory-bodies__inactive">{{
							t('dossiq', 'inactive')
						}}</span>
					</td>
					<td>{{ row.kind }}</td>
					<td>{{ row.group }}</td>
					<td>{{ row.email }}</td>
					<td>{{ row.specialisations }}</td>
					<td class="advisory-bodies__actions">
						<NcButton
							variant="tertiary"
							size="small"
							data-testid="advisory-bodies-edit"
							@click="openForm(row.body)">
							{{ t('dossiq', 'Edit') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>

		<p
			v-if="!loading && bodies.length > 0"
			class="advisory-bodies__footer"
			data-testid="advisory-bodies-footer">
			{{ footer }}
		</p>

		<CnDialog
			v-if="form"
			:name="
				editing
					? t('dossiq', 'Edit advisory body')
					: t('dossiq', 'Add advisory body')
			"
			:error="saveError"
			:loading="saving"
			:showClose="true"
			:primaryLabel="t('dossiq', 'Save')"
			:primaryDisabled="problem !== ''"
			data-testid="advisory-body-dialog"
			@primary="save"
			@close="closeForm"
			@closing="closeForm">
			<div class="advisory-bodies__form">
				<NcTextField
					v-model="form.name"
					:label="t('dossiq', 'Name')"
					data-testid="advisory-body-name" />
				<fieldset class="advisory-bodies__kind">
					<legend>{{ t('dossiq', 'Kind') }}</legend>
					<NcCheckboxRadioSwitch
						v-model="form.type"
						type="radio"
						value="internal"
						name="advisory-body-kind">
						{{ t('dossiq', 'Internal department') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						v-model="form.type"
						type="radio"
						value="external"
						name="advisory-body-kind">
						{{ t('dossiq', 'External organisation') }}
					</NcCheckboxRadioSwitch>
				</fieldset>
				<NcTextField
					v-model="form.defaultGroup"
					:label="t('dossiq', 'Contact group')"
					:helperText="
						t(
							'dossiq',
							'The Nextcloud group that receives a request to this department.',
						)
					"
					data-testid="advisory-body-group" />
				<NcTextField
					v-model="form.email"
					type="email"
					:label="t('dossiq', 'E-mail address')"
					:helperText="
						t(
							'dossiq',
							'An outside body without a Nextcloud account receives the request here.',
						)
					"
					data-testid="advisory-body-email" />
				<NcTextField
					v-model="form.specializations"
					:label="t('dossiq', 'Specialisations')"
					:helperText="
						t(
							'dossiq',
							'Separate them with commas, for example fire safety, events.',
						)
					"
					data-testid="advisory-body-specialisations" />
				<NcCheckboxRadioSwitch
					v-model="form.active"
					data-testid="advisory-body-active">
					{{
						t(
							'dossiq',
							'Active: a handler can choose it for an advice request',
						)
					}}
				</NcCheckboxRadioSwitch>
				<p
					v-if="problem"
					class="advisory-bodies__note"
					data-testid="advisory-body-problem">
					{{ problem }}
				</p>
			</div>
		</CnDialog>
	</div>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import {
	ADVISORY_BODIES_SHOWN,
	advisoryBodyForm,
	advisoryBodyPayload,
	advisoryBodyProblem,
	advisoryBodyRow,
	orderAdvisoryBodies,
	specialisationMatches,
} from '../advisoryBodies.js'

/** OpenRegister's list of dossiq's advisory bodies. */
const ADVISORY_BODIES_URL = '/apps/openregister/api/objects/dossiq/advisoryBody'

export default {
	name: 'AdvisoryBodiesTable',

	components: {
		CnDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcTextField,
	},

	data() {
		return {
			loading: true,
			loadError: '',
			bodies: [],
			search: '',
			form: null,
			editing: null,
			saving: false,
			saveError: '',
		}
	},

	computed: {
		/**
		 * The rows the card shows: the first few in search order.
		 *
		 * @return {Array<object>} The rows, each with its body.
		 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
		 */
		shownRows() {
			return orderAdvisoryBodies(this.bodies, this.search)
				.slice(0, ADVISORY_BODIES_SHOWN)
				.map((body) => ({ ...advisoryBodyRow(t, body), body }))
		},

		/**
		 * What a search on specialisation found, said once under the search.
		 *
		 * @return {string} The sentence, or '' without a search.
		 */
		matchNote() {
			const query = this.search.trim()
			if (query === '' || this.bodies.length === 0) {
				return ''
			}
			const count = specialisationMatches(this.bodies, query)
			return n(
				'dossiq',
				'On "{query}" the body with that specialisation is on top; all {total} stay to choose.',
				'On "{query}" the {count} bodies with that specialisation are on top; all {total} stay to choose.',
				count,
				{ query, count, total: this.bodies.length },
			)
		},

		/**
		 * How many of how many the card shows, and how an outside body gets its request.
		 *
		 * @return {string} The sentence.
		 */
		footer() {
			return t(
				'dossiq',
				'{shown} of {total}. An outside body without a Nextcloud account receives the request by e-mail: number, subject, question, term and a secure answer link with which it uploads the advice and chooses the outcome.',
				{ shown: this.shownRows.length, total: this.bodies.length },
			)
		},

		/**
		 * What keeps the form from being saved.
		 *
		 * @return {string} The problem, or ''.
		 */
		problem() {
			return this.form ? advisoryBodyProblem(t, this.form) : ''
		},
	},

	/**
	 * Read the bodies on opening.
	 *
	 * @return {Promise<void>}
	 */
	async mounted() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * Read every advisory body, active or not.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
		 */
		async load() {
			this.loading = true
			this.loadError = ''
			try {
				const { data } = await axios.get(generateUrl(ADVISORY_BODIES_URL), {
					params: { _limit: 500 },
				})
				this.bodies = Array.isArray(data?.results) ? data.results : []
			} catch {
				this.bodies = []
				this.loadError = t(
					'dossiq',
					'The advisory bodies could not be read.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Open the form for a body, or for a new one.
		 *
		 * @param {object|null} body The body, or null.
		 * @return {void}
		 */
		openForm(body) {
			this.editing = body
			this.form = advisoryBodyForm(body)
			this.saveError = ''
		},

		/**
		 * Close the form without saving.
		 *
		 * @return {void}
		 */
		closeForm() {
			this.form = null
			this.editing = null
			this.saving = false
		},

		/**
		 * Save the form as the body's object in OpenRegister, then read the list again.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-07-advisory-bodies-in-the-admin-settings/specs/admin-settings/spec.md#requirement-an-administrator-keeps-the-advisory-bodies-on-the-advanced-tab
		 */
		async save() {
			if (this.form === null || this.problem !== '') {
				return
			}
			this.saving = true
			this.saveError = ''
			const payload = advisoryBodyPayload(this.form)
			const id = this.editing ? advisoryBodyRow(t, this.editing).id : ''
			try {
				if (id !== '') {
					await axios.put(
						generateUrl(
							`${ADVISORY_BODIES_URL}/${encodeURIComponent(id)}`,
						),
						payload,
					)
				} else {
					await axios.post(generateUrl(ADVISORY_BODIES_URL), payload)
				}
				this.closeForm()
				await this.load()
			} catch (error) {
				this.saving = false
				this.saveError =
					error?.response?.data?.message
					|| error?.response?.data?.error
					|| t('dossiq', 'The advisory body could not be saved.')
			}
		},
	},
}
</script>

<style scoped>
.advisory-bodies__toolbar {
	display: flex;
	align-items: flex-end;
	gap: 12px;
	margin-bottom: 10px;
}

.advisory-bodies__search {
	flex: 1 1 auto;
	max-width: 420px;
}

.advisory-bodies__table {
	width: 100%;
	border-collapse: collapse;
}

.advisory-bodies__table th,
.advisory-bodies__table td {
	padding: 8px 10px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: middle;
}

.advisory-bodies__table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.advisory-bodies__name {
	font-weight: 600;
}

.advisory-bodies__row--inactive td {
	color: var(--color-text-maxcontrast);
}

.advisory-bodies__inactive {
	margin-inline-start: 6px;
	font-weight: normal;
}

.advisory-bodies__actions {
	text-align: end;
}

.advisory-bodies__note,
.advisory-bodies__footer {
	color: var(--color-text-maxcontrast);
	margin: 8px 0;
}

.advisory-bodies__form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.advisory-bodies__kind {
	border: 0;
	padding: 0;
	margin: 0;
}
</style>
