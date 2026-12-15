<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The List view of a case type's flow (board DqCaseTypeFlow): the trigger
  first, then every status and its steps in order, numbered, each with its
  kind pill. It reads the same statuses and steps the canvas draws and only
  emits; WorkflowEditor writes every change through the workflow store, so a
  change here is the same change on the canvas.
-->
<template>
	<div class="workflow-list" data-testid="workflow-list">
		<h3 class="workflow-list__heading">
			{{ t('dossiq', 'When') }}
		</h3>
		<div
			class="workflow-list__card workflow-list__card--trigger"
			data-testid="workflow-list-trigger">
			<span class="workflow-list__trigger-icon" aria-hidden="true">
				<LightningBolt :size="18" />
			</span>
			<span class="workflow-list__body">
				<span class="workflow-list__title-line">
					<span class="workflow-list__label">{{ triggerLabel }}</span>
					<CnStatusBadge
						class="workflow-list__pill"
						:label="t('dossiq', 'Trigger')"
						variant="success"
						size="small" />
				</span>
				<span v-if="caseTypeName" class="workflow-list__sub">
					{{ t('dossiq', 'case type {name}', { name: caseTypeName }) }}
				</span>
			</span>
		</div>

		<h3 class="workflow-list__heading">
			{{ t('dossiq', 'Statuses and steps, in order') }}
		</h3>
		<ol class="workflow-list__rows">
			<li
				v-for="row in list.rows"
				:key="row.id"
				class="workflow-list__card workflow-list__row"
				:class="['workflow-list__row--' + row.kind]"
				:data-testid="'workflow-list-row-' + row.id">
				<span class="workflow-list__number" aria-hidden="true">{{
					row.number
				}}</span>
				<span class="workflow-list__body">
					<span class="workflow-list__title-line">
						<component
							:is="kindIcon(row.kind)"
							:size="16"
							class="workflow-list__kind-icon"
							aria-hidden="true" />
						<span class="workflow-list__label">{{ row.label }}</span>
						<CnStatusBadge
							class="workflow-list__pill"
							:label="kindLabel(row.kind)"
							:variant="kindVariant(row.kind)"
							size="small"
							data-testid="workflow-list-pill" />
					</span>
					<span v-if="subFor(row)" class="workflow-list__sub">{{
						subFor(row)
					}}</span>
				</span>
				<span class="workflow-list__actions">
					<NcButton
						v-for="action in actionsFor(row)"
						:key="action.id"
						variant="tertiary"
						:disabled="action.disabled"
						:aria-label="action.ariaLabel"
						:title="action.ariaLabel"
						:data-testid="'workflow-list-' + action.id"
						@click="$emit(action.event, ...action.args)">
						<template #icon>
							<component :is="action.icon" :size="20" />
						</template>
					</NcButton>
				</span>
			</li>
		</ol>
		<p v-if="list.rows.length === 0" class="workflow-list__empty">
			{{ t('dossiq', 'This flow has no statuses yet.') }}
		</p>
		<div class="workflow-list__add">
			<button
				type="button"
				class="workflow-list__add-button"
				:disabled="readOnly"
				data-testid="workflow-list-add-status"
				@click="$emit('addStatus')">
				<Plus :size="18" aria-hidden="true" />
				{{ t('dossiq', 'Add a status or step') }}
			</button>
			<span class="workflow-list__add-hint">
				{{
					t(
						'dossiq',
						'A new status asks for a name and stays a draft until you save.',
					)
				}}
			</span>
		</div>
	</div>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import AccountOutline from 'vue-material-design-icons/AccountOutline.vue'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import CircleOutline from 'vue-material-design-icons/CircleOutline.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import LightningBolt from 'vue-material-design-icons/LightningBolt.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Play from 'vue-material-design-icons/Play.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import { DEFAULT_TRIGGER, flowListRows } from '../../../utils/flowList.js'

export default {
	name: 'WorkflowList',
	components: { CnStatusBadge, NcButton, LightningBolt, Plus },

	props: {
		statuses: {
			type: Array,
			default: () => [],
		},

		steps: {
			type: Array,
			default: () => [],
		},

		trigger: {
			type: String,
			default: null,
		},

		readOnly: {
			type: Boolean,
			default: false,
		},

		/** The case type's name, for the trigger card's line ("case type Environmental permit"). */
		caseTypeName: {
			type: String,
			default: '',
		},
	},

	emits: [
		'moveStep',
		'editStep',
		'deleteStep',
		'addStep',
		'editStatus',
		'deleteStatus',
		'addStatus',
	],

	computed: {
		/**
		 * @return {{trigger: string, rows: Array<object>}} The flow as an ordered list.
		 * @spec openspec/changes/archive/2026-12-03-flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#scenario-the-list-shows-the-flow-in-order
		 */
		list() {
			return flowListRows(this.statuses, this.steps, this.trigger)
		},

		/**
		 * @return {string} The trigger in the reader's language when it is the default one.
		 * @spec openspec/changes/archive/2026-12-03-flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#scenario-the-list-shows-the-flow-in-order
		 */
		triggerLabel() {
			return this.list.trigger === DEFAULT_TRIGGER
				? t('dossiq', 'Case created')
				: this.list.trigger
		},
	},

	methods: {
		/**
		 * The buttons one row offers, as icons: a step moves up and down, is
		 * edited and deleted; a status is edited, gets a step and is deleted.
		 * A published flow offers no change, only Edit to read the panel.
		 *
		 * @param {object} row One row of the list.
		 * @return {Array<{id: string, icon: object, ariaLabel: string, disabled: boolean, event: string, args: Array}>} The buttons.
		 * @spec openspec/changes/archive/2026-12-03-flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#requirement-a-case-types-flow-reads-as-a-list-beside-the-canvas
		 */
		actionsFor(row) {
			const name = { name: row.label }
			const ro = this.readOnly
			if (row.kind !== 'status') {
				return [
					{
						id: 'up',
						icon: ChevronUp,
						ariaLabel: t('dossiq', 'Move {name} up', name),
						disabled: ro || row.first,
						event: 'moveStep',
						args: [row.id, 'up'],
					},
					{
						id: 'down',
						icon: ChevronDown,
						ariaLabel: t('dossiq', 'Move {name} down', name),
						disabled: ro || row.last,
						event: 'moveStep',
						args: [row.id, 'down'],
					},
					{
						id: 'edit',
						icon: Pencil,
						ariaLabel: t('dossiq', 'Edit {name}', name),
						disabled: false,
						event: 'editStep',
						args: [row.id],
					},
					{
						id: 'delete',
						icon: TrashCanOutline,
						ariaLabel: t('dossiq', 'Delete {name}', name),
						disabled: ro,
						event: 'deleteStep',
						args: [row.id],
					},
				]
			}
			return [
				{
					id: 'add-step',
					icon: Plus,
					ariaLabel: t('dossiq', 'Add a step to {name}', name),
					disabled: ro,
					event: 'addStep',
					args: [row.statusId],
				},
				{
					id: 'edit-status',
					icon: Pencil,
					ariaLabel: t('dossiq', 'Edit {name}', name),
					disabled: false,
					event: 'editStatus',
					args: [row.statusId],
				},
				{
					id: 'delete-status',
					icon: TrashCanOutline,
					ariaLabel: t('dossiq', 'Delete {name}', name),
					disabled: ro,
					event: 'deleteStatus',
					args: [row.statusId],
				},
			]
		},

		/**
		 * @param {string} kind status, task, message or action.
		 * @return {string} The pill's word.
		 * @spec openspec/changes/archive/2026-12-03-flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#scenario-the-list-shows-the-flow-in-order
		 */
		kindLabel(kind) {
			return {
				status: t('dossiq', 'Status'),
				task: t('dossiq', 'Task'),
				message: t('dossiq', 'Message'),
				action: t('dossiq', 'Action'),
			}[kind]
		},

		/**
		 * @param {string} kind status, task, message or action.
		 * @return {string} The pill's colour, one per kind as the board draws them.
		 */
		kindVariant(kind) {
			return (
				{
					status: 'primary',
					task: 'warning',
					message: 'info',
					action: 'primary',
				}[kind] || 'default'
			)
		},

		/**
		 * @param {string} kind status, task, message or action.
		 * @return {object} The icon the board draws before the row's name.
		 */
		kindIcon(kind) {
			return (
				{
					status: CircleOutline,
					task: AccountOutline,
					message: EmailOutline,
					action: Play,
				}[kind] || AccountOutline
			)
		},

		/**
		 * The row's second line: where a status stands, or what a step says of itself.
		 *
		 * @param {object} row One row of the list.
		 * @return {string} The line, '' for none.
		 */
		subFor(row) {
			if (row.place === 'first') {
				return t('dossiq', 'first status')
			}
			if (row.place === 'end') {
				return t('dossiq', 'end status')
			}
			return row.description || ''
		},
	},
}
</script>

<style scoped>
.workflow-list {
	max-width: 760px;
}

.workflow-list__heading {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	font-weight: 700;
	letter-spacing: 0.06em;
	margin: 16px 0 8px;
	text-transform: uppercase;
}

.workflow-list__rows {
	display: flex;
	flex-direction: column;
	gap: 8px;
	list-style: none;
	margin: 0;
	padding: 0;
}

.workflow-list__card {
	align-items: center;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	display: flex;
	gap: 12px;
	min-height: 56px;
	padding: 8px 12px;
}

.workflow-list__trigger-icon {
	align-items: center;
	background: var(--color-success-text, var(--color-success));
	border-radius: 50%;
	color: var(--color-main-background);
	display: inline-flex;
	flex: 0 0 34px;
	height: 34px;
	justify-content: center;
}

.workflow-list__number {
	align-items: center;
	background: var(--color-background-dark);
	border-radius: 50%;
	display: inline-flex;
	flex: 0 0 32px;
	font-size: 13px;
	font-weight: 600;
	height: 32px;
	justify-content: center;
}

.workflow-list__body {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
}

.workflow-list__title-line {
	align-items: center;
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.workflow-list__kind-icon {
	color: var(--color-text-maxcontrast);
	display: inline-flex;
}

.workflow-list__label {
	font-weight: 600;
}

.workflow-list__sub {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.workflow-list__actions {
	display: flex;
	gap: 2px;
}

.workflow-list__empty {
	color: var(--color-text-maxcontrast);
}

.workflow-list__add {
	align-items: center;
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	margin-top: 12px;
}

.workflow-list__add-button {
	align-items: center;
	background: var(--color-main-background);
	border: 1px dashed var(--color-border-dark);
	border-radius: var(--border-radius-large);
	cursor: pointer;
	display: inline-flex;
	font-weight: 600;
	gap: 6px;
	margin: 0;
	padding: 6px 14px;
}

.workflow-list__add-button:disabled {
	cursor: default;
	opacity: 0.5;
}

.workflow-list__add-hint {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
