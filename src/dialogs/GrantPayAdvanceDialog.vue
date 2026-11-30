<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Pay an advance: raise the case's next open instalment with finance now.

  The dialog reads the case's payment schedule
  (`GET /api/cases/{caseId}/payment-schedule`) and names the instalment that
  goes next: the earliest unpaid one with an amount and no unmet condition.
  Paying posts `POST /api/cases/{caseId}/payment-schedule/advance`; the server
  raises that instalment through the same path as the daily run, due today,
  so the daily run does not raise it again.

  @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
-->
<template>
	<GrantStepDialog
		:name="t('dossiq', 'Pay an advance')"
		testid="pay-advance"
		:submitLabel="t('dossiq', 'Pay now')"
		:loading="loading"
		:empty="next === null ? t('dossiq', 'This case has no instalment left to pay in advance.') : ''"
		:error="error"
		:canSubmit="next !== null"
		:saving="saving"
		@close="$emit('close')"
		@submit="pay">
		<p v-if="next !== null" data-testid="pay-advance-summary">
			{{ summaryOf(next) }}
		</p>
		<template #note>
			{{ next === null ? '' : t('dossiq', 'Finance pays it from today; the daily run will not pay it again.') }}
		</template>
		<template #icon>
			<CashFast :size="20" />
		</template>
	</GrantStepDialog>
</template>

<script>
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import CashFast from 'vue-material-design-icons/CashFast.vue'
import GrantStepDialog from './GrantStepDialog.vue'
import { formatAmount, refusalOf, t } from './grantChain.js'

/**
 * The instalment an advance pays: the first in date order that is unpaid,
 * has an amount and waits on no unmet condition.
 *
 * @param {Array<object>} instalments The schedule's rows, in date order.
 * @return {object|null}
 *
 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
export function nextOpenInstalment(instalments) {
	return (Array.isArray(instalments) ? instalments : []).find((row) => Number(row?.amount) > 0
		&& (row.state === 'ready' || (row.state === 'planned' && String(row.condition ?? '') === ''))) ?? null
}

export default {
	name: 'GrantPayAdvanceDialog',

	components: { CashFast, GrantStepDialog },

	props: {
		/** The case uuid whose grant the advance is on. */
		caseId: { type: String, required: true },
	},

	emits: ['close', 'done'],

	data() {
		return {
			instalments: [],
			loading: false,
			saving: false,
			error: '',
		}
	},

	computed: {
		/**
		 * The instalment paying now raises.
		 *
		 * @return {object|null}
		 *
		 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		next() {
			return nextOpenInstalment(this.instalments)
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the case's payment schedule.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const { data } = await axios.get(this.url())
				this.instalments = Array.isArray(data?.instalments) ? data.instalments : []
			} catch (e) {
				this.instalments = []
				this.error = refusalOf(e, t('dossiq', 'The payment schedule of this case could not be read.'))
			} finally {
				this.loading = false
			}
		},

		/**
		 * The case's payment schedule route, or a route under it.
		 *
		 * @param {string} [tail] What follows the schedule's path.
		 * @return {string}
		 *
		 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		url(tail = '') {
			return generateUrl(`/apps/dossiq/api/cases/${encodeURIComponent(this.caseId)}/payment-schedule${tail}`)
		},

		/**
		 * One instalment in words: its label, amount and planned date.
		 *
		 * @param {object} row An instalment of the schedule.
		 * @return {string}
		 *
		 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		summaryOf(row) {
			const label = String(row?.label ?? '') === '' ? t('dossiq', 'Next instalment') : String(row.label)
			const amount = formatAmount(row?.amount)
			const planned = String(row?.dueOn ?? '')
			const head = amount === '' ? label : `${label} · ${amount}`
			return planned === '' ? head : t('dossiq', '{instalment}, planned for {date}', { instalment: head, date: planned })
		},

		/**
		 * Raise the next instalment with finance now.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
		 */
		async pay() {
			if (this.next === null) {
				return
			}
			this.saving = true
			this.error = ''
			try {
				const { data } = await axios.post(this.url('/advance'), {})
				showSuccess(t('dossiq', 'Advance sent to finance.'))
				this.$emit('done', data)
				this.$emit('close')
			} catch (e) {
				this.error = refusalOf(e, t('dossiq', 'The advance could not be paid.'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
