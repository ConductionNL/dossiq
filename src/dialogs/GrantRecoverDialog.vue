<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Impose a recovery a settlement of the case proposed.

  Settling a grant whose advances exceed the settled amount proposes a
  recovery as a draft for the manager. This dialog reads the case's
  recoveries (`GET /api/cases/{caseId}/grant-accountability`), lists the
  drafts with their amount, and posts the chosen one to
  `POST /api/subsidies/terugvorderingen/{id}/opleggen`. The server imposes it
  and starts its objection and payment terms from today; the dialog says the
  payment term that came back.

  @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
-->
<template>
	<GrantStepDialog
		:name="t('dossiq', 'Impose the recovery')"
		testid="grant-recover"
		:submitLabel="t('dossiq', 'Impose')"
		:loading="loading"
		:empty="
			drafts.length === 0
				? t('dossiq', 'This case has no proposed recovery to impose.')
				: ''
		"
		:error="error"
		:canSubmit="selected !== null"
		:saving="saving"
		@close="$emit('close')"
		@submit="impose">
		<NcSelect
			v-if="drafts.length > 1"
			v-model="recoveryId"
			data-testid="grant-recover-recovery"
			:inputLabel="t('dossiq', 'Recovery')"
			:options="recoveryOptions"
			:reduce="(option) => option.id"
			label="label" />
		<p v-else-if="selected !== null" data-testid="grant-recover-summary">
			{{ labelOf(selected) }}
		</p>
		<template #note>
			{{
				drafts.length === 0
					? ''
					: t('dossiq', 'The objection and payment terms start today.')
			}}
		</template>
		<template #icon>
			<CashRefund :size="20" />
		</template>
	</GrantStepDialog>
</template>

<script>
import NcSelect from '@nextcloud/vue/components/NcSelect'
import CashRefund from 'vue-material-design-icons/CashRefund.vue'
import GrantStepDialog from './GrantStepDialog.vue'
import {
	formatAmount,
	grantStep,
	loadRecoveries,
	refusalOf,
	t,
} from './grantChain.js'

export default {
	name: 'GrantRecoverDialog',

	components: { CashRefund, GrantStepDialog, NcSelect },

	mixins: [grantStep],

	emits: ['close', 'done'],

	data() {
		return {
			recoveries: [],
			recoveryId: null,
		}
	},

	computed: {
		/**
		 * The recoveries of the case still waiting for the manager.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		drafts() {
			return this.recoveries.filter(
				(row) => row.status === 'draft' && row.approved !== true,
			)
		},

		/**
		 * The drafts in the picker.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		recoveryOptions() {
			return this.drafts.map((row) => ({
				id: row.id,
				label: this.labelOf(row),
			}))
		},

		/**
		 * The chosen draft.
		 *
		 * @return {object|null}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		selected() {
			return this.drafts.find((row) => row.id === this.recoveryId) ?? null
		},
	},

	methods: {
		/**
		 * Read the case's recoveries instead of its grant chain; the only draft is the one imposed.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				this.recoveries = await loadRecoveries(this.caseId)
				if (this.drafts.length === 1) {
					this.recoveryId = this.drafts[0].id
				}
			} catch (e) {
				this.recoveries = []
				this.error = refusalOf(
					e,
					t('dossiq', 'The recoveries of this case could not be read.'),
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * One recovery in words: its number, else a plain name, and its amount.
		 *
		 * @param {object} row A recovery of the case.
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		labelOf(row) {
			const name =
				String(row?.number ?? '') === ''
					? t('dossiq', 'Recovery')
					: String(row.number)
			const amount = formatAmount(row?.amount)
			return amount === '' ? name : `${name} · ${amount}`
		},

		/**
		 * Post the chosen draft; the server imposes it.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		async impose() {
			if (this.selected === null) {
				return
			}
			await this.send(`terugvorderingen/${encodeURIComponent(this.recoveryId)}/opleggen`, {
				body: {},
				success: (data) => this.outcomeOf(data),
				failure: t('dossiq', 'The recovery could not be imposed.'),
			})
		},

		/**
		 * What imposing came to, in one sentence.
		 *
		 * @param {object} data The route's answer.
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
		 */
		outcomeOf(data) {
			const due = String(data?.paymentTermEnd ?? '').slice(0, 10)
			return due === ''
				? t('dossiq', 'Recovery imposed.')
				: t('dossiq', 'Recovery imposed. It is due on {due}.', { due })
		},
	},
}
</script>
