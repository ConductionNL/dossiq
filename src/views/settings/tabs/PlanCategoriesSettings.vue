<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The supervision plan's editor on the VTH tab (board DqVthSettings, card
  Toezichtplan): per year the capacity in hours and a row per category
  (planned, hours per inspection, frequency by risk), with the demand the
  categories ask beside the capacity. The plan and its categories are
  OpenRegister records (schemas supervisionPlan, supervisionPlanCategory);
  the plan page (DqSupervisionPlan) counts its figures from them.

  @spec openspec/specs/vth-module/spec.md#requirement-the-supervision-plan-has-a-page-of-its-own
-->
<template>
	<div class="plan-categories" data-testid="plan-categories-settings">
		<div class="plan-categories__bar">
			<NcSelect
				v-if="plans.length > 0"
				v-model="selectedYear"
				class="plan-categories__year"
				:options="yearOptions"
				:clearable="false"
				:inputLabel="t('dossiq', 'Year')"
				:labelOutside="false" />
			<div class="plan-categories__buttons">
				<NcButton v-if="plan" variant="secondary" @click="openPlan(plan)">
					{{ t('dossiq', 'Edit annual plan') }}
				</NcButton>
				<NcButton variant="secondary" @click="openPlan(null)">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('dossiq', 'New annual plan') }}
				</NcButton>
				<NcButton
					v-if="plan"
					variant="secondary"
					@click="openCategory(null)">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('dossiq', 'Add category') }}
				</NcButton>
			</div>
		</div>

		<NcLoadingIcon v-if="loading" :size="32" />

		<NcEmptyContent
			v-else-if="!plan"
			:name="t('dossiq', 'No supervision plan yet')"
			:description="
				t(
					'dossiq',
					'Add an annual plan with its capacity, then its categories.',
				)
			" />

		<template v-else>
			<div class="plan-categories__facts">
				<span class="plan-categories__fact">
					<span class="plan-categories__fact-label">{{
						t('dossiq', 'Capacity')
					}}</span>
					<strong>{{ hours(figures.capacityHours) }}</strong>
				</span>
				<span class="plan-categories__fact">
					<span class="plan-categories__fact-label">{{
						t('dossiq', 'Demand from the categories')
					}}</span>
					<strong>{{ hours(figures.demandHours) }}</strong>
				</span>
				<span class="plan-categories__fact">
					<span class="plan-categories__fact-label">{{
						t('dossiq', 'Planned')
					}}</span>
					<strong>{{
						n(
							'dossiq',
							'%n inspection',
							'%n inspections',
							figures.planned,
						)
					}}</strong>
				</span>
			</div>

			<CnDataTable
				:columns="columns"
				:rows="rows"
				rowKey="id"
				:emptyText="t('dossiq', 'No categories in this plan yet.')">
				<template #row-actions="{ row }">
					<CnRowActions
						:actions="rowActions"
						:row="row.category"
						:rowLabel="row.name" />
				</template>
			</CnDataTable>
		</template>

		<CnFormDialog
			v-if="editing"
			ref="formDialog"
			:schema="editing === 'plan' ? planSchema : categorySchema"
			:item="editingItem && editingItem.id ? editingItem : null"
			:initialData="editingItem && editingItem.id ? {} : editingItem"
			:dialogTitle="dialogTitle"
			:feedback="false"
			:recoverDraft="false"
			@confirm="save"
			@close="closeEditor" />

		<CnConfirmDialog
			v-if="deleting"
			ref="deleteDialog"
			:dialogTitle="t('dossiq', 'Delete category')"
			:message="
				t('dossiq', 'Delete category “{name}” from this plan?', {
					name: deleting.name,
				})
			"
			variant="error"
			:confirmLabel="t('dossiq', 'Delete')"
			@confirm="remove"
			@close="deleting = null" />
	</div>
</template>

<script>
import {
	CnConfirmDialog,
	CnDataTable,
	CnFormDialog,
	CnRowActions,
} from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { getCanonicalLocale } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcEmptyContent, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import { initialPlan, planFigures, riskFrequencyLine } from '../planCategoryRows.js'

/** OpenRegister's collections of the plans and their categories. */
const PLANS_URL = '/apps/openregister/api/objects/dossiq/supervisionPlan'
const CATEGORIES_URL =
	'/apps/openregister/api/objects/dossiq/supervisionPlanCategory'

/**
 * The records of an OpenRegister list answer.
 *
 * @param {unknown} body The answer.
 * @return {Array<object>} Its results, or none.
 */
function resultsOf(body) {
	return Array.isArray(body?.results) ? body.results : []
}

/**
 * A record's id, from its own field or its `@self` block.
 *
 * @param {object} record An OpenRegister record.
 * @return {string} The id.
 */
function idOf(record) {
	return record?.id || record?.['@self']?.id || record?.uuid || ''
}

export default {
	name: 'PlanCategoriesSettings',

	components: {
		CnConfirmDialog,
		CnDataTable,
		CnFormDialog,
		CnRowActions,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcSelect,
		Plus,
	},

	data() {
		return {
			loading: true,
			plans: [],
			categories: [],
			selectedYear: null,
			editing: null,
			editingItem: null,
			deleting: null,
		}
	},

	computed: {
		/** @return {Array<number>} The years that have a plan, newest first. */
		yearOptions() {
			return this.plans.map((plan) => Number(plan.year)).sort((a, b) => b - a)
		},

		/** @return {object|null} The plan of the chosen year. */
		plan() {
			return (
				this.plans.find((plan) => Number(plan.year) === this.selectedYear)
				|| null
			)
		},

		/** @return {object} Capacity, demand in hours and planned inspections. */
		figures() {
			return planFigures(this.plan, this.categories)
		},

		/** @return {Array<object>} The board's columns. */
		columns() {
			return [
				{ key: 'name', label: t('dossiq', 'Category') },
				{ key: 'planned', label: t('dossiq', 'Planned') },
				{
					key: 'hoursPerInspection',
					label: t('dossiq', 'Hours per inspection'),
				},
				{ key: 'frequency', label: t('dossiq', 'Frequency by risk') },
			]
		},

		/**
		 * @return {Array<object>} A row per category, in the plan's order.
		 *
		 * @spec openspec/specs/vth-module/spec.md#requirement-the-supervision-plan-has-a-page-of-its-own
		 */
		rows() {
			return this.categories
				.slice()
				.sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0))
				.map((category) => ({
					id: idOf(category),
					name: category.name,
					planned: category.planned ?? 0,
					hoursPerInspection: category.hoursPerInspection ?? '',
					frequency: riskFrequencyLine({ t, n }, category.riskFrequency),
					category,
				}))
		},

		/** @return {Array<object>} The row menu: Edit, then Delete. */
		rowActions() {
			return [
				{
					id: 'edit',
					label: t('dossiq', 'Edit'),
					handler: (category) => this.openCategory(category),
				},
				{
					id: 'delete',
					label: t('dossiq', 'Delete'),
					destructive: true,
					handler: (category) => {
						this.deleting = category
					},
				},
			]
		},

		/** @return {string} The open dialog's title. */
		dialogTitle() {
			const isNew = !(this.editingItem && this.editingItem.id)
			if (this.editing === 'plan') {
				return isNew
					? t('dossiq', 'New annual plan')
					: t('dossiq', 'Edit annual plan')
			}
			return isNew ? t('dossiq', 'Add category') : t('dossiq', 'Edit category')
		},

		/** @return {object} The plan as a form: title, year, description, capacity. */
		planSchema() {
			return {
				type: 'object',
				required: ['title', 'year'],
				properties: {
					title: { type: 'string', title: t('dossiq', 'Title'), order: 1 },
					year: {
						type: 'integer',
						title: t('dossiq', 'Year'),
						minimum: 2000,
						maximum: 2100,
						order: 2,
					},

					capacityHours: {
						type: 'number',
						title: t('dossiq', 'Capacity (hours)'),
						minimum: 0,
						order: 3,
					},

					description: {
						type: 'string',
						title: t('dossiq', 'Description'),
						format: 'textarea',
						order: 4,
					},
				},
			}
		},

		/** @return {object} A category as a form, its frequency by risk as editable rows. */
		categorySchema() {
			return {
				type: 'object',
				required: ['name', 'planned'],
				properties: {
					name: { type: 'string', title: t('dossiq', 'Name'), order: 1 },
					planned: {
						type: 'integer',
						title: t('dossiq', 'Planned inspections'),
						minimum: 0,
						order: 2,
					},

					hoursPerInspection: {
						type: 'number',
						title: t('dossiq', 'Hours per inspection'),
						minimum: 0,
						order: 3,
					},

					order: {
						type: 'integer',
						title: t('dossiq', 'Order'),
						minimum: 0,
						order: 4,
					},

					riskFrequency: {
						type: 'array',
						title: t('dossiq', 'Frequency by risk'),
						'x-widget': 'sub-objects',
						order: 5,
						items: {
							type: 'object',
							required: ['profile', 'objects', 'visitsPerYear'],
							properties: {
								profile: {
									type: 'string',
									title: t('dossiq', 'Risk profile'),
									enum: ['high', 'medium', 'low'],
									'x-enum-labels': {
										high: t('dossiq', 'High'),
										medium: t('dossiq', 'Medium'),
										low: t('dossiq', 'Low'),
									},

									order: 1,
								},

								objects: {
									type: 'integer',
									title: t('dossiq', 'Objects'),
									minimum: 0,
									order: 2,
								},

								visitsPerYear: {
									type: 'number',
									title: t('dossiq', 'Visits a year'),
									minimum: 0,
									order: 3,
								},
							},
						},
					},
				},
			}
		},
	},

	watch: {
		selectedYear() {
			this.loadCategories()
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * @param {number} value Hours.
		 * @return {string} "1.600 hours" in the reader's locale.
		 */
		hours(value) {
			const count = Math.round(value)
			return n('dossiq', '{hours} hour', '{hours} hours', count, {
				hours: count.toLocaleString(getCanonicalLocale()),
			})
		},

		/**
		 * Read the plans and open the current year's, else the latest.
		 *
		 * @param {number|null} year A year to open, after a save.
		 * @return {Promise<void>}
		 */
		async load(year = null) {
			this.loading = true
			try {
				const { data } = await axios.get(generateUrl(PLANS_URL), {
					params: { _limit: 100 },
				})
				this.plans = resultsOf(data).map((plan) => ({
					...plan,
					id: idOf(plan),
				}))
				const open =
					(year && this.plans.find((plan) => Number(plan.year) === year))
					|| initialPlan(this.plans, new Date().getFullYear())
				const next = open ? Number(open.year) : null
				if (next === this.selectedYear) {
					await this.loadCategories()
				} else {
					this.selectedYear = next
				}
			} catch {
				this.plans = []
				showError(t('dossiq', 'Could not load the supervision plans'))
			} finally {
				this.loading = false
			}
		},

		/**
		 * Read the chosen plan's categories.
		 *
		 * @return {Promise<void>}
		 */
		async loadCategories() {
			if (!this.plan) {
				this.categories = []
				return
			}
			try {
				const { data } = await axios.get(generateUrl(CATEGORIES_URL), {
					params: { plan: this.plan.id, _limit: 100 },
				})
				this.categories = resultsOf(data).map((category) => ({
					...category,
					id: idOf(category),
				}))
			} catch {
				this.categories = []
				showError(t('dossiq', 'Could not load the plan categories'))
			}
		},

		/**
		 * @param {object|null} plan The plan to edit, or null for a new one.
		 * @return {void}
		 */
		openPlan(plan) {
			const year =
				new Date().getFullYear()
				+ (this.plans.some(
					(p) => Number(p.year) === new Date().getFullYear(),
				)
					? 1
					: 0)
			this.editingItem = plan
				? { ...plan }
				: {
						title: t('dossiq', 'Supervision plan {year}', { year }),
						year,
						capacityHours: 0,
					}
			this.editing = 'plan'
		},

		/**
		 * @param {object|null} category The category to edit, or null for a new one.
		 * @return {void}
		 */
		openCategory(category) {
			this.editingItem = category
				? { ...category }
				: {
						name: '',
						planned: 0,
						hoursPerInspection: 0,
						order: this.categories.length + 1,
						riskFrequency: [],
					}
			this.editing = 'category'
		},

		/** @return {void} */
		closeEditor() {
			this.editing = null
			this.editingItem = null
		},

		/**
		 * Write the plan or category, then read the card again. A refusal stays
		 * in the dialog with the server's sentence.
		 *
		 * @param {object} formData The form's values.
		 * @return {Promise<void>}
		 */
		async save(formData) {
			const kind = this.editing
			const record = { ...this.editingItem, ...formData }
			if (kind === 'category') {
				record.plan = this.plan.id
			}
			delete record['@self']
			const base = kind === 'plan' ? PLANS_URL : CATEGORIES_URL
			try {
				if (record.id) {
					await axios.put(
						generateUrl(base + '/' + encodeURIComponent(record.id)),
						record,
					)
				} else {
					delete record.id
					await axios.post(generateUrl(base), record)
				}
				showSuccess(
					kind === 'plan'
						? t('dossiq', 'Annual plan saved')
						: t('dossiq', 'Category saved'),
				)
				this.$refs.formDialog?.setResult({ success: true })
				this.closeEditor()
				if (kind === 'plan') {
					await this.load(Number(record.year))
				} else {
					await this.loadCategories()
				}
			} catch (e) {
				this.$refs.formDialog?.setResult({
					error:
						e?.response?.data?.message || t('dossiq', 'Could not save'),
				})
			}
		},

		/**
		 * Delete the category chosen in its row menu.
		 *
		 * @return {Promise<void>}
		 */
		async remove() {
			try {
				await axios.delete(
					generateUrl(
						CATEGORIES_URL + '/' + encodeURIComponent(this.deleting.id),
					),
				)
				showSuccess(t('dossiq', 'Category deleted'))
				this.deleting = null
				await this.loadCategories()
			} catch (e) {
				this.$refs.deleteDialog?.setResult({
					error:
						e?.response?.data?.message
						|| t('dossiq', 'Could not delete'),
				})
			}
		},
	},
}
</script>

<style scoped>
.plan-categories {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.plan-categories__bar {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 12px;
	align-items: flex-end;
	justify-content: flex-end;
}

.plan-categories__year {
	min-width: 120px;
}

.plan-categories__buttons {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.plan-categories__facts {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 32px;
}

.plan-categories__fact {
	display: inline-flex;
	gap: 8px;
}

.plan-categories__fact-label {
	color: var(--color-text-maxcontrast);
}
</style>
