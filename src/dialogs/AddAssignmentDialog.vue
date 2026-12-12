<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnDialog
		width="form"
		:open="true"
		:name="t('dossiq', 'Add role assignment')"
		@update:open="
			(v) => {
				if (!v) $emit('close')
			}
		">
		<div class="add-assignment">
			<div class="form-group">
				<label class="required" for="aa-person">{{
					t('dossiq', 'Person (UID / email)')
				}}</label>
				<NcTextField
					id="aa-person"
					:modelValue="form.userId"
					:error="!!errors.userId"
					:helperText="errors.userId"
					@update:modelValue="(v) => (form.userId = v)" />
			</div>

			<div class="form-group">
				<label class="required" for="aa-role">{{
					t('dossiq', 'Role')
				}}</label>
				<NcSelect
					id="aa-role"
					:modelValue="selectedRole"
					:options="roleOptions"
					:inputLabel="t('dossiq', 'Role')"
					@update:modelValue="(v) => (form.roleId = v ? v.id : '')" />
				<span v-if="errors.roleId" class="field-error">{{
					errors.roleId
				}}</span>
			</div>

			<div class="form-group">
				<label for="aa-type">{{ t('dossiq', 'Type') }}</label>
				<NcSelect
					id="aa-type"
					:modelValue="selectedType"
					:options="typeOptions"
					:inputLabel="t('dossiq', 'Type')"
					@update:modelValue="
						(v) => (form.allocationType = v ? v.id : 'primair')
					" />
			</div>

			<div class="form-group">
				<label class="required" for="aa-vanaf">{{
					t('dossiq', 'From')
				}}</label>
				<input
					id="aa-vanaf"
					type="date"
					class="add-assignment__date"
					:value="form.validFrom"
					@input="form.validFrom = $event.target.value" />
			</div>

			<div class="form-group">
				<label for="aa-tot">{{ t('dossiq', 'Up to and including') }}</label>
				<input
					id="aa-tot"
					type="date"
					class="add-assignment__date"
					:value="form.validUntil"
					@input="form.validUntil = $event.target.value" />
			</div>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" @click="save">
				{{ t('dossiq', 'Add') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import { formEditor } from '../mixins/formEditor.js'

export default {
	name: 'AddAssignmentDialog',
	components: { NcButton, CnDialog, NcSelect, NcTextField },
	mixins: [formEditor],
	props: {
		roleOptions: { type: Array, default: () => [] },
	},

	emits: ['save', 'close'],
	data() {
		return {
			errors: {},
			form: {
				// The medewerkerRolToewijzing schema's own field names; it requires
				// userId, roleId, allocationType and validFrom.
				userId: '',
				roleId: '',
				allocationType: 'primair',
				validFrom: new Date().toISOString().slice(0, 10),
				validUntil: '',
			},
		}
	},

	computed: {
		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		typeOptions() {
			return [
				{ id: 'primair', label: t('dossiq', 'Regular assignment') },
				{ id: 'observer', label: t('dossiq', 'Substitute') },
				{ id: 'tijdelijk', label: t('dossiq', 'Temporary') },
			]
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		selectedRole() {
			return this.roleOptions.find((o) => o.id === this.form.roleId) || null
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		selectedType() {
			return (
				this.typeOptions.find((o) => o.id === this.form.allocationType)
				|| this.typeOptions[0]
			)
		},
	},

	methods: {
		t,
		/**
		 * Emit the assignment, leaving out an open end date: the schema has no
		 * empty date, and an assignment without one runs until it is ended.
		 *
		 * @spec openspec/specs/mandaat-matrix/spec.md
		 */
		save() {
			if (!this.validate()) return
			const payload = { ...this.form }
			if (!payload.validUntil) delete payload.validUntil
			this.$emit('save', payload)
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		formErrors() {
			const errs = {}
			if (!this.form.userId)
				errs.userId = t('dossiq', 'Person is required')
			if (!this.form.roleId) errs.roleId = t('dossiq', 'Role is required')
			return errs
		},
	},
}
</script>

<style scoped lang="scss">
@use '../styles/editorForm.scss' as editor;

.add-assignment {
	min-width: 420px;
	padding: 8px 4px;
}

.form-group {
	margin-bottom: 12px;
}

@include editor.required-labels;

.add-assignment__date {
	@include editor.bordered-input;
}

.field-error {
	display: block;
	color: var(--color-error-text, var(--color-error));
	font-size: 12px;
}
</style>
