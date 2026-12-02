<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
	The decisions a case type issues: per kind, the template it is written from
	and the engine that renders it. The engines on offer are the ones filinq
	reports (filinq itself and one per active document vendor source in
	integriq), so a vendor that is not set up cannot be chosen.

	Without an answer from filinq only filinq and the stored engines are
	offered, with a sentence saying why. A stored engine filinq no longer
	reports stays selected and is marked unavailable, so a save never changes
	it behind the administrator's back.

	@spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
-->
<template>
	<div class="case-type-decisions" data-testid="case-type-decisions">
		<p class="case-type-decisions__muted">
			{{
				t(
					'dossiq',
					'Per kind of decision: the template it is written from and what renders it.',
				)
			}}
		</p>

		<NcLoadingIcon v-if="loading" :size="24" />

		<p v-else-if="failed" class="case-type-decisions__error" role="alert">
			{{ t('dossiq', 'The decisions of this case type could not be read.') }}
		</p>

		<p
			v-else-if="rows.length === 0"
			class="case-type-decisions__muted"
			data-testid="case-type-decisions-empty">
			{{ t('dossiq', 'This case type issues no decisions yet.') }}
		</p>

		<template v-else>
			<section
				v-for="row in rows"
				:key="row.kind"
				class="case-type-decisions__row"
				:data-testid="`case-type-decision-${row.kind}`">
				<h4>{{ row.label }}</h4>
				<NcTextField
					:modelValue="row.template"
					:label="t('dossiq', 'Template')"
					@update:modelValue="(v) => edit(row, 'template', v)" />
				<NcSelect
					:modelValue="selectedOption(row)"
					:options="optionsFor(row)"
					label="label"
					:clearable="false"
					:inputLabel="t('dossiq', 'Rendered with')"
					:data-testid="`case-type-decision-engine-${row.kind}`"
					@update:modelValue="(v) => edit(row, 'engine', v?.id ?? '')" />
			</section>

			<p
				class="case-type-decisions__muted"
				data-testid="case-type-decisions-source">
				{{
					engines === null
						? t(
								'dossiq',
								'Filinq did not answer, so only Filinq and the engines already chosen are offered.',
							)
						: t(
								'dossiq',
								'The engines Filinq reports: Filinq itself and each document vendor that is active in Integriq.',
							)
				}}
			</p>

			<p
				v-if="error"
				class="case-type-decisions__error"
				role="alert"
				data-testid="case-type-decisions-error">
				{{ error }}
			</p>
			<p v-if="savedNote" class="case-type-decisions__muted" role="status">
				{{ savedNote }}
			</p>

			<NcButton
				variant="primary"
				data-testid="case-type-decisions-save"
				:disabled="busy"
				@click="save">
				{{ t('dossiq', 'Save') }}
			</NcButton>
		</template>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { caseTypeWidget } from '../../mixins/caseTypeWidget.js'
import {
	decisionRowsFrom,
	engineOptions,
	fetchEngines,
	saveDecisionEngines,
} from '../../services/caseTypeDecisionEngines.js'
import {
	readCaseType,
	refusalSentence,
} from '../../services/caseTypePortalSettings.js'

export default {
	name: 'CaseTypeDecisionsWidget',

	components: { NcButton, NcLoadingIcon, NcSelect, NcTextField },

	mixins: [caseTypeWidget],

	data() {
		return {
			loading: true,
			failed: false,
			caseType: {},
			rows: [],
			engines: null,
			busy: false,
			error: '',
			savedNote: '',
		}
	},

	watch: {
		caseTypeId: {
			immediate: true,
			/** @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,

		/**
		 * Read the case type and the engines filinq reports.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
		 */
		async load() {
			if (this.caseTypeId === '') {
				this.loading = false
				return
			}
			this.loading = true
			this.failed = false
			try {
				const [caseType, engines] = await Promise.all([
					readCaseType(this.caseTypeId),
					fetchEngines(),
				])
				this.caseType = caseType
				this.rows = decisionRowsFrom(caseType)
				this.engines = engines
			} catch {
				this.failed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * The engine choices of one row, labelled for the select.
		 *
		 * @param {object} row The row.
		 * @return {Array<{id: string, label: string}>} The choices.
		 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
		 */
		optionsFor(row) {
			return engineOptions(this.engines, row.engine).map((option) => ({
				id: option.id,
				label: option.available
					? option.name
					: t('dossiq', '{engine} (not available)', {
							engine: option.name,
						}),
			}))
		},

		/**
		 * The choice a row has selected.
		 *
		 * @param {object} row The row.
		 * @return {{id: string, label: string}|undefined} The choice.
		 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
		 */
		selectedOption(row) {
			return this.optionsFor(row).find((option) => option.id === row.engine)
		},

		/**
		 * Change one value of a row.
		 *
		 * @param {object} row The row.
		 * @param {string} key `template` or `engine`.
		 * @param {string} value The new value.
		 * @return {void}
		 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
		 */
		edit(row, key, value) {
			if (key === 'engine' && value === '') {
				return
			}
			row[key] = String(value ?? '')
			this.savedNote = ''
		},

		/**
		 * Write the templates and engines onto the case type.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md#requirement-a-decision-template-may-render-through-a-document-vendor-req-bg-vendor-01
		 */
		async save() {
			this.busy = true
			this.error = ''
			this.savedNote = ''
			try {
				this.caseType = await saveDecisionEngines(
					this.caseTypeId,
					this.caseType,
					this.rows,
				)
				this.rows = decisionRowsFrom(this.caseType)
				this.savedNote = t('dossiq', 'Decisions saved.')
			} catch (error) {
				this.error =
					refusalSentence(error)
					|| t('dossiq', 'The decisions could not be saved.')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.case-type-decisions {
	display: flex;
	flex-direction: column;
	gap: 10px;

	&__row {
		display: flex;
		flex-direction: column;
		gap: 6px;

		h4 {
			margin: 0;
		}
	}

	&__muted {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__error {
		margin: 0;
		color: var(--color-error-text);
	}
}
</style>
