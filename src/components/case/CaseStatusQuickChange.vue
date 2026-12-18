<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<template>
	<span class="dq-status-quick" data-testid="case-status-quick" @click.stop>
		<CnCellRenderer
			:value="value"
			:row="row"
			:property="property"
			:formatter="formatter"
			widget="badge"
			:widgetProps="badgeProps" />
		<NcActions
			v-if="caseId !== ''"
			:forceMenu="true"
			:aria-label="t('dossiq', 'Change the status of this case')"
			:title="t('dossiq', 'Change status')"
			variant="tertiary"
			data-testid="case-status-quick-menu"
			@open="load"
			@close="pending = null">
			<template #icon>
				<ChevronDown :size="16" />
			</template>
			<NcActionText v-if="loading" data-testid="case-status-quick-loading">
				{{ t('dossiq', 'Loading the statuses…') }}
			</NcActionText>
			<NcActionText
				v-else-if="loadError !== ''"
				data-testid="case-status-quick-error">
				{{ loadError }}
			</NcActionText>
			<template v-else-if="pending !== null">
				<NcActionCaption :name="t('dossiq', 'Close with which result?')" />
				<NcActionButton
					v-for="result in pending.resultTypes"
					:key="result.id"
					:closeAfterClick="true"
					data-testid="case-status-quick-result"
					@click="move(pending, result.id)">
					{{ result.name }}
				</NcActionButton>
				<NcActionButton
					data-testid="case-status-quick-back"
					@click="pending = null">
					<template #icon>
						<ArrowLeft :size="20" />
					</template>
					{{ t('dossiq', 'Back') }}
				</NcActionButton>
			</template>
			<template v-else>
				<NcActionButton
					:disabled="true"
					aria-current="true"
					data-testid="case-status-quick-current">
					<template #icon>
						<Check :size="20" />
					</template>
					{{ currentName }}
				</NcActionButton>
				<NcActionButton
					v-for="choice in choices"
					:key="choice.statusId"
					:disabled="!choice.allowed || moving"
					:description="choice.reason"
					:closeAfterClick="!needsResult(choice)"
					data-testid="case-status-quick-choice"
					@click="choose(choice)">
					{{ choice.name }}
				</NcActionButton>
				<NcActionText
					v-if="loaded && choices.length === 0"
					data-testid="case-status-quick-none">
					{{
						t(
							'dossiq',
							'This case cannot move to another status from here.',
						)
					}}
				</NcActionText>
			</template>
		</NcActions>
	</span>
</template>

<script>
/**
 * The Status cell of the Cases list with a quick status change (REQ-CM-05).
 *
 * The cell keeps the status pill in the status's own colour (the library
 * `badge` with `resolve`) and adds a menu beside it. Opening the menu asks the
 * engine which statuses the case can move to; the current status is listed
 * first and ticked (CM-05a). A status a guard holds is greyed with the guard's
 * sentence, for example the missing required field (CM-05c). A move that
 * closes the case asks for the result first, from the case type's own result
 * types (CM-05d). A move posts the transition, never the field, and every list
 * showing cases reads them again (CM-05b), so the row updates without a reload.
 *
 * Registered as the cell widget `case-status-quick` (src/cellWidgets.js).
 *
 * @spec openspec/specs/case-management/spec.md#req-cm-05-quick-status-change-from-list
 */
import { CnCellRenderer } from '@conduction/nextcloud-vue'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionText from '@nextcloud/vue/components/NcActionText'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import Check from 'vue-material-design-icons/Check.vue'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import {
	loadQuickStatusChoices,
	postQuickStatus,
	quickStatusCaseId,
} from '../../utils/caseQuickStatus.js'
import { announceCasesChanged } from '../../utils/casesChanged.js'
import { failedActionsWarning } from '../../utils/transitionOutcome.js'

export default {
	name: 'CaseStatusQuickChange',

	components: {
		ArrowLeft,
		Check,
		ChevronDown,
		CnCellRenderer,
		NcActionButton,
		NcActionCaption,
		NcActionText,
		NcActions,
	},

	props: {
		/** The case's status (a statusType id). */
		value: { type: [String, Object, Number], default: '' },
		/** The case row. */
		row: { type: Object, default: () => ({}) },
		/** The schema property of the column. */
		property: { type: Object, default: () => ({}) },
		/** The status name the column's formatter made. */
		formatted: { type: [String, Number], default: '' },
		/** The named formatter that turns the id into the status name. */
		formatter: { type: String, default: 'statusTypeName' },
		/** The `resolve` the library badge reads the status's colour with. */
		resolve: { type: Object, default: null },
	},

	data() {
		return {
			choices: [],
			loading: false,
			loaded: false,
			loadError: '',
			moving: false,
			pending: null,
		}
	},

	computed: {
		/**
		 * @spec openspec/specs/case-management/spec.md
		 */
		caseId() {
			return quickStatusCaseId(this.row)
		},

		/**
		 * @spec openspec/specs/case-management/spec.md
		 */
		statusId() {
			const value = this.value
			if (value && typeof value === 'object') {
				return String(value.id ?? value.uuid ?? '')
			}
			return String(value ?? '')
		},

		/**
		 * @spec openspec/specs/case-management/spec.md
		 */
		currentName() {
			const name = String(this.formatted ?? '')
			return name !== '' ? name : t('dossiq', 'Current status')
		},

		/**
		 * @spec openspec/specs/case-management/spec.md
		 */
		badgeProps() {
			return this.resolve ? { resolve: this.resolve } : {}
		},
	},

	methods: {
		t,

		/**
		 * Whether a choice asks for a result before it moves.
		 *
		 * @param {object} choice The choice.
		 * @return {boolean} True for a closing move with results to pick from.
		 * @spec openspec/specs/case-management/spec.md
		 */
		needsResult(choice) {
			return choice.closesCase === true && choice.resultTypes.length > 0
		},

		/**
		 * Ask the engine what is on offer, each time the menu opens.
		 *
		 * @spec openspec/specs/case-management/spec.md
		 */
		async load() {
			this.pending = null
			this.loading = true
			this.loadError = ''
			try {
				this.choices = await loadQuickStatusChoices(
					this.caseId,
					this.statusId,
				)
				this.loaded = true
			} catch {
				this.choices = []
				this.loadError = t(
					'dossiq',
					'The statuses could not be loaded. Try again.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * A status was picked: a closing move asks for the result first.
		 *
		 * @param {object} choice The choice.
		 * @return {Promise<void>}
		 * @spec openspec/specs/case-management/spec.md
		 */
		async choose(choice) {
			if (this.needsResult(choice)) {
				this.pending = choice
				return
			}
			await this.move(choice, '')
		},

		/**
		 * Post the move and tell every case list.
		 *
		 * @param {object} choice The choice.
		 * @param {string} resultTypeId The result, for a closing move.
		 * @return {Promise<void>}
		 * @spec openspec/specs/case-management/spec.md
		 */
		async move(choice, resultTypeId) {
			this.moving = true
			try {
				const data = await postQuickStatus(this.caseId, choice, resultTypeId)
				const warning = failedActionsWarning(data)
				if (warning !== '') {
					showWarning(warning)
				}
				showSuccess(
					t('dossiq', 'Status changed to {status}.', {
						status: choice.name,
					}),
				)
				announceCasesChanged(this.caseId)
			} catch (error) {
				showError(
					error.message || t('dossiq', 'This did not work. Try again.'),
				)
			} finally {
				this.moving = false
				this.pending = null
			}
		},
	},
}
</script>

<style scoped>
.dq-status-quick {
	display: inline-flex;
	align-items: center;
	gap: 2px;
	min-width: 0;
}
</style>
