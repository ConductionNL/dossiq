<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  A date (or date and time) field with a visible label and the same
  accessible name. NcDateTimePicker in @nextcloud/vue 9 has no `label` prop,
  so a `:label` passed to it is dropped and the field reads as nameless
  (dossiq #5382). Every other attribute (type, min, max, data-testid) goes to
  the picker.

  @spec openspec/specs/case-management/spec.md
-->
<template>
	<div class="labelled-date-picker">
		<span :id="labelId" class="labelled-date-picker__label">{{ label }}</span>
		<NcDateTimePicker
			v-bind="$attrs"
			:modelValue="modelValue"
			:ariaLabel="label"
			:aria-labelledby="labelId"
			@update:modelValue="$emit('update:modelValue', $event)" />
	</div>
</template>

<script>
import NcDateTimePicker from '@nextcloud/vue/components/NcDateTimePicker'

let sequence = 0

export default {
	name: 'LabelledDatePicker',

	components: { NcDateTimePicker },

	inheritAttrs: false,

	props: {
		/** The picked date, as NcDateTimePicker takes it. */
		modelValue: {
			type: [Date, String, Number, Array],
			default: null,
		},

		/** The field's label: shown above it and used as its accessible name. */
		label: {
			type: String,
			required: true,
		},
	},

	emits: ['update:modelValue'],

	data() {
		sequence += 1
		return { labelId: `labelled-date-picker-${sequence}` }
	},
}
</script>

<style scoped>
.labelled-date-picker {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.labelled-date-picker__label {
	font-weight: bold;
}
</style>
