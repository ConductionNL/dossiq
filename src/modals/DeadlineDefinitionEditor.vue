<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnDialog :name="title" width="form" size="normal" @closing="$emit('close')">
		<div class="deadline-definition-editor">
			<div class="form-group">
				<label class="required" for="td-zaaktype">{{
					t('dossiq', 'Zaaktype')
				}}</label>
				<NcSelect
					id="td-zaaktype"
					:modelValue="selectedZaaktype"
					:options="zaaktypeOptions"
					:taggable="true"
					:inputLabel="t('dossiq', 'Zaaktype')"
					:placeholder="t('dossiq', 'Select or type a zaaktype slug')"
					@update:modelValue="
						(v) => (form.case_type = v ? v.id || v.label || v : '')
					" />
				<span v-if="errors.case_type" class="field-error">{{
					errors.case_type
				}}</span>
			</div>

			<div class="form-group">
				<label class="required" for="td-grondslag">{{
					t('dossiq', 'Legal basis')
				}}</label>
				<NcTextField
					id="td-grondslag"
					:modelValue="form.basis"
					:placeholder="t('dossiq', 'e.g. AWB art. 4:13 lid 2')"
					@update:modelValue="(v) => (form.basis = v)" />
				<span v-if="errors.basis" class="field-error">{{
					errors.basis
				}}</span>
			</div>

			<div class="form-group">
				<label class="required" for="td-duur">{{
					t('dossiq', 'Duration (days)')
				}}</label>
				<NcTextField
					id="td-duur"
					type="number"
					:modelValue="String(form.duurDagen)"
					@update:modelValue="(v) => (form.duurDagen = Number(v) || 0)" />
				<span v-if="errors.duurDagen" class="field-error">{{
					errors.duurDagen
				}}</span>
			</div>

			<div class="form-group">
				<label for="td-counting-mode">{{
					t('dossiq', 'Counting mode')
				}}</label>
				<NcSelect
					id="td-counting-mode"
					data-testid="deadline-counting-mode"
					:modelValue="selectedCountingMode"
					:options="countingModeOptions"
					:inputLabel="t('dossiq', 'Counting mode')"
					@update:modelValue="
						(v) => (form.countingMode = v ? v.id : 'calendarDays')
					" />
				<span class="field-hint">{{
					t(
						'dossiq',
						'An Awb beslistermijn counts calendar days. A service norm or a callback counts only the days the organisation works, on the organisation calendar.',
					)
				}}</span>
			</div>

			<div class="form-group">
				<label for="td-categorie">{{ t('dossiq', 'Category') }}</label>
				<NcSelect
					id="td-categorie"
					:modelValue="selectedCategorie"
					:options="categorieOptions"
					:inputLabel="t('dossiq', 'Category')"
					@update:modelValue="(v) => (form.category = v ? v.id : '')" />
			</div>

			<div class="form-group">
				<label for="td-extendable">{{
					t('dossiq', 'Extension allowed')
				}}</label>
				<NcCheckboxRadioSwitch
					:modelValue="form.extendable"
					@update:modelValue="(v) => (form.extendable = v)">
					{{ t('dossiq', 'Tenant may grant an extension on this term') }}
				</NcCheckboxRadioSwitch>
			</div>

			<div v-if="form.extendable" class="form-group">
				<label for="td-ext-dagen">{{
					t('dossiq', 'Max extension (days)')
				}}</label>
				<NcTextField
					id="td-ext-dagen"
					type="number"
					:modelValue="String(form.maxExtensionDagen)"
					@update:modelValue="
						(v) => (form.maxExtensionDagen = Number(v) || 0)
					" />
			</div>

			<div class="form-group form-group--note">
				<p class="deadline-definition-editor__note">
					{{
						t(
							'dossiq',
							'Saving creates a new version effective tomorrow; the prior version stays valid until end-of-day today. Cases in flight keep the version they started with.',
						)
					}}
				</p>
			</div>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="saving" @click="save">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="18" />
					<ContentSave v-else :size="18" />
				</template>
				{{
					saving ? t('dossiq', 'Saving…') : t('dossiq', 'Save new version')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import ContentSave from 'vue-material-design-icons/ContentSave.vue'
import { savingFormEditor } from '../mixins/formEditor.js'

/**
 * A definition's duration in days: its days, else its weeks times seven, else an older field.
 *
 * @param {object|null} def The definition.
 * @return {number} The days, 0 when it names none.
 */
function durationDaysOf(def) {
	const days =
		Number(def?.standardDurationDays) || Number(def?.standardDurationWeeks) * 7
	return days || def?.duurDagen || def?.duur || 0
}

export default {
	name: 'DeadlineDefinitionEditor',
	components: {
		CnDialog,
		NcButton,
		NcTextField,
		NcSelect,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		ContentSave,
	},

	mixins: [savingFormEditor],

	props: {
		definition: {
			type: Object,
			default: null,
		},

		zaaktypeOptions: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['save', 'close'],
	data() {
		return {
			saving: false,
			errors: {},
			// A stored definition carries the schema's names (caseType,
			// legalBasis, standardDurationDays or -Weeks, extensionCapacity);
			// the older names are read too, so a row written before them
			// still opens filled.
			form: {
				case_type:
					this.definition?.caseType || this.definition?.case_type || '',

				basis: this.definition?.legalBasis || this.definition?.basis || '',
				duurDagen: durationDaysOf(this.definition),
				category: this.definition?.category || 'beslis',
				extendable:
					Number(this.definition?.extensionCapacity) > 0
					|| this.definition?.extendable
					|| false,

				maxExtensionDagen:
					Number(this.definition?.extensionCapacity)
					|| this.definition?.maxExtensionDagen
					|| 0,

				// Calendar days unless the definition says otherwise, so a new
				// version of a term nobody has administered keeps counting the
				// way it counted yesterday.
				countingMode: this.definition?.countingMode || 'calendarDays',
			},
		}
	},

	computed: {
		/**
		 * The two modes a term can count in.
		 *
		 * @return {Array} The options.
		 * @spec openspec/specs/termijnbewaking-schemas/spec.md
		 */
		countingModeOptions() {
			return [
				{ id: 'calendarDays', label: t('dossiq', 'Calendar days') },
				{ id: 'workingDays', label: t('dossiq', 'Working days') },
			]
		},

		/**
		 * The option the form currently holds.
		 *
		 * @return {object} The option.
		 * @spec openspec/specs/termijnbewaking-schemas/spec.md
		 */
		selectedCountingMode() {
			return (
				this.countingModeOptions.find((o) => o.id === this.form.countingMode)
				|| this.countingModeOptions[0]
			)
		},

		/** @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-11-tests-admin-docs/tasks.md */
		title() {
			return this.definition
				? t('dossiq', 'New version of {z}', {
						z: this.definition.caseType || this.definition.case_type,
					})
				: t('dossiq', 'New term definition')
		},

		/** @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-11-tests-admin-docs/tasks.md */
		selectedZaaktype() {
			if (!this.form.case_type) return null
			const hit = this.zaaktypeOptions.find(
				(o) => o.id === this.form.case_type,
			)
			return hit || { id: this.form.case_type, label: this.form.case_type }
		},

		/** @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-11-tests-admin-docs/tasks.md */
		categorieOptions() {
			return [
				{ id: 'beslis', label: t('dossiq', 'Decision deadline') },
				{ id: 'herstel', label: t('dossiq', 'Remediation period') },
				{
					id: 'objectionProceeding',
					label: t('dossiq', 'Objection period'),
				},
				{ id: 'beroep', label: t('dossiq', 'Appeal period') },
			]
		},

		/** @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-11-tests-admin-docs/tasks.md */
		selectedCategorie() {
			return (
				this.categorieOptions.find((o) => o.id === this.form.category)
				|| this.categorieOptions[0]
			)
		},
	},

	methods: {
		t,
		/** @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-11-tests-admin-docs/tasks.md */
		formErrors() {
			const errs = {}
			if (!this.form.case_type)
				errs.case_type = t('dossiq', 'Zaaktype is required')
			if (!this.form.basis)
				errs.basis = t('dossiq', 'Wettelijke grondslag is required')
			if (!this.form.duurDagen || this.form.duurDagen < 1) {
				errs.duurDagen = t('dossiq', 'Duration must be at least 1 day')
			}
			return errs
		},
	},
}
</script>

<style scoped lang="scss">
@use '../styles/editorForm.scss' as editor;

.deadline-definition-editor {
	padding: 24px;
	max-width: 560px;
}

.form-group {
	margin-bottom: 14px;
}

@include editor.required-labels;

.field-hint {
	display: block;
	margin-top: 4px;
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
}

@include editor.field-error;

.deadline-definition-editor__note {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-dark);
	padding: 8px 10px;
	border-radius: 6px;
}
</style>
