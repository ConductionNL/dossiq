<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<NcButton
		variant="tertiary"
		:disabled="disabled"
		:aria-label="label"
		@click="$emit('click')">
		<template #icon>
			<CloseIcon :size="16" />
		</template>
	</NcButton>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'

/** The icon-only button that removes one row of a step or transition config list. */
export default {
	name: 'ConfigRowRemoveButton',
	components: {
		NcButton,
		CloseIcon,
	},

	props: {
		/** Accessible name, e.g. 'Remove action'. */
		label: {
			type: String,
			required: true,
		},

		disabled: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['click'],
}
</script>
