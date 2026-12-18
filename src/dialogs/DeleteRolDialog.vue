<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnDialog
		width="confirm"
		variant="danger"
		:name="t('dossiq', 'Delete role')"
		:open="!!role"
		@update:open="
			(v) => {
				if (!v) $emit('close')
			}
		">
		<p>
			{{
				t('dossiq', 'Delete role {n}?', {
					n: role.roleName || role.name || role.id,
				})
			}}
		</p>
		<p v-if="blockedReason" class="rol-manager__warning">
			{{ blockedReason }}
		</p>
		<template #actions>
			<NcButton data-cn-dialog-cancel @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				type="error"
				:disabled="!!blockedReason"
				@click="$emit('confirm')">
				{{ t('dossiq', 'Delete') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'DeleteRolDialog',
	components: { NcButton, CnDialog },
	props: {
		role: { type: Object, required: true },
		blockedReason: { type: String, default: '' },
	},

	emits: ['close', 'confirm'],
	methods: {
		t,
	},
}
</script>

<style scoped>
.role-manager__warning {
	color: var(--color-error-text, var(--color-error));
	font-size: 12px;
}
</style>
