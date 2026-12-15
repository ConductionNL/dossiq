<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Role create/edit dialog — own file per ADR-004 modal-isolation.
-->
<template>
	<CnDialog
		width="form"
		:open="true"
		:name="title"
		size="normal"
		@update:open="
			(v) => {
				if (!v) $emit('close')
			}
		">
		<div class="rol-editor">
			<div class="form-group">
				<label class="required" for="rol-naam">{{
					t('dossiq', 'Naam')
				}}</label>
				<NcTextField
					id="rol-naam"
					:modelValue="form.roleName"
					:error="!!errors.roleName"
					:helperText="errors.roleName"
					@update:modelValue="(v) => (form.roleName = v)" />
			</div>

			<div class="form-group">
				<label for="rol-type">{{ t('dossiq', 'Type') }}</label>
				<NcSelect
					id="rol-type"
					:modelValue="selectedType"
					:options="typeOptions"
					:inputLabel="t('dossiq', 'Type')"
					@update:modelValue="
						(v) => (form.roleType = v ? v.id : 'ambtelijk')
					" />
			</div>

			<div class="form-group">
				<label for="rol-parent">{{ t('dossiq', 'Parent role') }}</label>
				<NcSelect
					id="rol-parent"
					:modelValue="selectedParent"
					:options="parentOptions"
					:inputLabel="t('dossiq', 'Parent role')"
					@update:modelValue="
						(v) => (form.parentRoleId = v ? v.id : '')
					" />
			</div>

			<div class="form-group">
				<label for="rol-afdeling">{{ t('dossiq', 'Department') }}</label>
				<NcTextField
					id="rol-afdeling"
					:modelValue="form.department"
					@update:modelValue="(v) => (form.department = v)" />
			</div>

			<div class="form-group">
				<label for="rol-team">{{ t('dossiq', 'Team') }}</label>
				<NcTextField
					id="rol-team"
					:modelValue="form.team"
					@update:modelValue="(v) => (form.team = v)" />
			</div>

			<div class="form-group">
				<label for="rol-niveau">{{ t('dossiq', 'Mandaat niveau') }}</label>
				<NcTextField
					id="rol-niveau"
					type="number"
					:modelValue="String(form.mandateLevel)"
					@update:modelValue="
						(v) => (form.mandateLevel = Number(v) || 0)
					" />
			</div>

			<div class="form-group">
				<label for="rol-permissions">{{ t('dossiq', 'Permissions') }}</label>
				<NcSelect
					id="rol-permissions"
					:modelValue="selectedPermissions"
					:options="permissionOptions"
					:multiple="true"
					:disabled="catalogueState !== 'ready'"
					:inputLabel="t('dossiq', 'Permissions')"
					@update:modelValue="
						(v) => (form.permissions = (v || []).map((o) => o.id))
					" />
				<p
					v-if="catalogueState === 'failed'"
					class="rol-editor__hint"
					data-testid="rol-permissions-unread">
					{{
						t(
							'dossiq',
							'The permission catalogue could not be read. The role keeps the permissions it has.',
						)
					}}
				</p>
				<p
					v-else-if="denyStaged"
					class="rol-editor__hint"
					data-testid="rol-permissions-deny-staged">
					{{
						t(
							'dossiq',
							'Deny rules are staged on this instance: they are recorded but refuse nobody yet.',
						)
					}}
				</p>
			</div>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton type="primary" @click="save">
				{{ t('dossiq', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import { formEditor } from '../mixins/formEditor.js'
import { fetchPermissionCatalogue } from '../services/caseAccessApi.js'

export default {
	name: 'RolEditorDialog',
	components: { NcButton, CnDialog, NcSelect, NcTextField },
	mixins: [formEditor],
	props: {
		role: { type: Object, default: null },
		parentOptions: { type: Array, default: () => [] },
	},

	emits: ['save', 'close'],
	data() {
		return {
			errors: {},
			// OpenRegister's permission catalogue: null until read or when it cannot be read.
			catalogue: null,
			catalogueState: 'loading',
			form: {
				// The organisatieRol schema's own field names: roleName is required,
				// roleType is one of its enum, parentRoleId points at the parent.
				roleName: this.role?.roleName || this.role?.name || '',
				roleType: this.role?.roleType || 'ambtelijk',
				parentRoleId: this.role?.parentRoleId || '',
				department: this.role?.department || '',
				team: this.role?.team || '',
				mandateLevel: this.role?.mandateLevel || 1,
				permissions: Array.isArray(this.role?.permissions)
					? [...this.role.permissions]
					: [],
			},
		}
	},

	computed: {
		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		title() {
			return this.role ? t('dossiq', 'Edit role') : t('dossiq', 'New role')
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		typeOptions() {
			return [
				{ id: 'bestuurlijk', label: t('dossiq', 'Governing Body') },
				{ id: 'ambtelijk', label: t('dossiq', 'Employee') },
				{ id: 'extern', label: t('dossiq', 'External') },
			]
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		selectedType() {
			return (
				this.typeOptions.find((o) => o.id === this.form.roleType)
				|| this.typeOptions[1]
			)
		},

		/**
		 * The catalogue's verbs as options, plus any stored verb the catalogue
		 * no longer lists, so opening and saving a role never drops one.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-organisatierol-and-toewijzing-management
		 */
		permissionOptions() {
			const listed = Array.isArray(this.catalogue?.permissions)
				? this.catalogue.permissions
				: []
			const options = listed
				.filter((p) => p && typeof p.verb === 'string' && p.verb !== '')
				.map((p) => ({
					id: p.verb,
					label: p.app ? `${p.verb} (${p.app})` : p.verb,
				}))
			for (const verb of this.form.permissions) {
				if (!options.some((o) => o.id === verb)) {
					options.push({ id: verb, label: verb })
				}
			}
			return options
		},

		/**
		 * @return {Array<{id: string, label: string}>} The picked verbs as options.
		 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-organisatierol-and-toewijzing-management
		 */
		selectedPermissions() {
			return this.permissionOptions.filter((o) =>
				this.form.permissions.includes(o.id),
			)
		},

		/**
		 * @return {boolean} True when the instance resolves a deny but applies it to nobody yet.
		 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-organisatierol-and-toewijzing-management
		 */
		denyStaged() {
			return this.catalogue?.denyEnforcement === 'staging'
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		selectedParent() {
			return (
				this.parentOptions.find((o) => o.id === this.form.parentRoleId)
				|| this.parentOptions[0]
			)
		},
	},

	mounted() {
		this.loadCatalogue()
	},

	methods: {
		t,
		/**
		 * Read OpenRegister's permission catalogue for the selector.
		 *
		 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-organisatierol-and-toewijzing-management
		 */
		async loadCatalogue() {
			const catalogue = await fetchPermissionCatalogue()
			if (catalogue === null || !Array.isArray(catalogue.permissions)) {
				this.catalogueState = 'failed'
				return
			}
			this.catalogue = catalogue
			this.catalogueState = 'ready'
		},

		/** @spec openspec/changes/archive/2026-06-13-mandaat-matrix-07-admin-ui/tasks.md */
		formErrors() {
			const errs = {}
			if (!this.form.roleName) errs.roleName = t('dossiq', 'Naam is required')
			return errs
		},
	},
}
</script>

<style scoped lang="scss">
@use '../styles/editorForm.scss' as editor;

.role-editor {
	padding: 8px 4px;
	min-width: 420px;
}

.form-group {
	margin-bottom: 12px;
}

.rol-editor__hint {
	margin-top: 4px;
	color: var(--color-text-maxcontrast);
}

@include editor.required-labels;
</style>
