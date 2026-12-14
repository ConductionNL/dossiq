<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
-->
<template>
	<div class="tender-matrix" data-testid="tender-evaluation-matrix">
		<NcLoadingIcon v-if="loading" :size="28" />
		<p v-else-if="failed" class="tender-matrix__empty">
			{{
				t(
					'dossiq',
					'The evaluation matrix could not be read. Try again later.',
				)
			}}
		</p>
		<template v-else>
			<p class="tender-matrix__lead">
				{{ lead }}
			</p>
			<p v-if="matrix.rows.length === 0" class="tender-matrix__empty">
				{{ t('dossiq', 'No admissible bid to evaluate yet') }}
			</p>
			<div v-else class="tender-matrix__scroll">
				<table class="tender-matrix__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('dossiq', 'Bidder') }}
							</th>
							<th
								v-for="criterion in matrix.criteria"
								:key="criterion.key"
								scope="col"
								class="tender-matrix__num">
								{{ criterion.label
								}}<span
									v-if="criterion.weight !== null"
									class="tender-matrix__weight"
									>{{ percent(criterion.weight) }}</span
								>
							</th>
							<th scope="col" class="tender-matrix__num">
								{{ t('dossiq', 'Total') }}
							</th>
							<th scope="col" class="tender-matrix__num">
								{{ t('dossiq', 'Rank') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in matrix.rows"
							:key="row.id"
							:class="{ 'tender-matrix__row--first': row.rank === 1 }">
							<th scope="row">
								<span class="tender-matrix__name">{{
									row.name
								}}</span>
								<span
									v-if="row.price !== null"
									class="tender-matrix__price"
									>{{ money(row.price) }}</span
								>
							</th>
							<td
								v-for="criterion in matrix.criteria"
								:key="criterion.key"
								class="tender-matrix__num">
								{{ score(row.scores[criterion.key]) }}
							</td>
							<td class="tender-matrix__num tender-matrix__total">
								{{ score(row.total) }}
							</td>
							<td class="tender-matrix__num">
								{{ row.rank === null ? '–' : row.rank }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div class="tender-matrix__foot">
				<NcButton
					v-if="caseUuid"
					data-testid="tender-matrix-score"
					@click="scoring = true">
					{{ t('dossiq', 'Enter my scores') }}
				</NcButton>
				<NcButton
					v-if="caseUuid"
					data-testid="tender-matrix-calibrate"
					@click="calibrating = true">
					{{ t('dossiq', 'Plan a consensus meeting') }}
				</NcButton>
				<span v-if="matrix.formula" class="tender-matrix__formula">
					{{ t('dossiq', 'Formula: {title}', { title: formulaTitle }) }}
				</span>
			</div>
		</template>
		<SubCaseCreateModal
			v-if="calibrating"
			:parentCase="caseUuid"
			:defaultTitle="t('dossiq', 'Consensus meeting')"
			@created="calibrating = false"
			@close="calibrating = false" />
		<BidScoreDialog
			v-if="scoring"
			:caseId="caseUuid"
			@close="scoring = false"
			@done="onScored" />
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { getLanguage, translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import BidScoreDialog from '../../dialogs/BidScoreDialog.vue'
import SubCaseCreateModal from '../../modals/SubCaseCreateModal.vue'

/**
 * The name of a formula the register ships (register.d/88-tender-records.json)
 * in the reader's language, written out so the catalogue check sees the keys.
 * Mid-sentence in the footnote, so Dutch writes them in lower case, as the
 * board does ("Formule: relatieve prijs"). A formula an operator added reads as
 * it was named.
 *
 * @param {string} title The formula record's title.
 * @return {string} The name.
 */
function formulaName(title) {
	switch (title) {
		case 'Lowest price':
			return t('dossiq', 'Lowest price')
		case 'Relative price':
			return t('dossiq', 'Relative price')
		case 'Best price-quality ratio':
			return t('dossiq', 'Best price-quality ratio')
		default:
			return title
	}
}

/**
 * The board DqTender evaluation matrix (Beoordelingsmatrix): per admissible
 * bid the average of the handed-in scores per award criterion, the average
 * total and the rank, read from GET /api/cases/{caseId}/scoring/matrix. The
 * server averages and ranks; this card only draws.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
export default {
	name: 'TenderEvaluationMatrix',

	components: {
		BidScoreDialog,
		SubCaseCreateModal,
		NcButton,
		NcLoadingIcon,
	},

	props: {
		/** The tender case uuid, as CnDetailWidgetHost hands it to a manifest card. */
		objectId: {
			type: String,
			default: null,
		},

		/** The tender case uuid when mounted inline. */
		caseId: {
			type: String,
			default: null,
		},
	},

	data() {
		return {
			loading: true,
			failed: false,
			scoring: false,
			calibrating: false,
			matrix: {
				formula: null,
				criteria: [],
				evaluators: 0,
				expectedEvaluators: null,
				rows: [],
			},
		}
	},

	computed: {
		caseUuid() {
			return this.caseId || this.objectId || ''
		},

		/**
		 * The formula's name in the reader's language (formulaName).
		 *
		 * @return {string} The name.
		 */
		formulaTitle() {
			return formulaName(this.matrix.formula?.title ?? '')
		},

		lead() {
			const expected = this.matrix.expectedEvaluators
			if (expected) {
				return n(
					'dossiq',
					'Average of {scored} of {count} evaluator, scores 0 to 10 per criterion',
					'Average of {scored} of {count} evaluators, scores 0 to 10 per criterion',
					expected,
					{ scored: this.matrix.evaluators, count: expected },
				)
			}
			return n(
				'dossiq',
				'Average of %n evaluator, scores 0 to 10 per criterion',
				'Average of %n evaluators, scores 0 to 10 per criterion',
				this.matrix.evaluators,
			)
		},
	},

	watch: {
		caseUuid: {
			immediate: true,
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,

		/** Read the matrix of the case. */
		async load() {
			if (!this.caseUuid) {
				this.loading = false
				return
			}
			this.loading = true
			this.failed = false
			try {
				const { data } = await axios.get(
					generateUrl('/apps/dossiq/api/cases/{caseId}/scoring/matrix', {
						caseId: this.caseUuid,
					}),
				)
				this.matrix = {
					formula: data?.formula ?? null,
					criteria: Array.isArray(data?.criteria) ? data.criteria : [],
					evaluators: Number(data?.evaluators ?? 0),
					expectedEvaluators: data?.expectedEvaluators
						? Number(data.expectedEvaluators)
						: null,

					rows: Array.isArray(data?.rows) ? data.rows : [],
				}
			} catch {
				this.failed = true
			} finally {
				this.loading = false
			}
		},

		/** After a score is stored the matrix is read again. */
		onScored() {
			this.scoring = false
			this.load()
		},

		/**
		 * A score with one decimal in the reader's language, or a dash.
		 *
		 * @param {number|null} value The score.
		 * @return {string} The text.
		 */
		score(value) {
			if (
				value === null
				|| value === undefined
				|| Number.isNaN(Number(value))
			) {
				return '–'
			}
			return Number(value).toLocaleString(getLanguage(), {
				minimumFractionDigits: 1,
				maximumFractionDigits: 1,
			})
		},

		/**
		 * A weight as a percentage.
		 *
		 * @param {number} weight The weight as a fraction.
		 * @return {string} The text.
		 */
		percent(weight) {
			return Number(weight).toLocaleString(getLanguage(), {
				style: 'percent',
				maximumFractionDigits: 1,
			})
		},

		/**
		 * A price in euros without cents.
		 *
		 * @param {number} value The price.
		 * @return {string} The text.
		 */
		money(value) {
			return Number(value).toLocaleString(getLanguage(), {
				style: 'currency',
				currency: 'EUR',
				maximumFractionDigits: 0,
			})
		},
	},
}
</script>

<style scoped>
.tender-matrix__lead {
	color: var(--color-text-maxcontrast);
	margin: 0 0 8px;
}

.tender-matrix__empty {
	color: var(--color-text-maxcontrast);
}

.tender-matrix__scroll {
	overflow-x: auto;
}

.tender-matrix__table {
	width: 100%;
	border-collapse: collapse;
}

.tender-matrix__table th,
.tender-matrix__table td {
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: top;
}

.tender-matrix__table thead th {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.tender-matrix__num {
	text-align: end !important;
}

td.tender-matrix__num {
	white-space: nowrap;
}

.tender-matrix__weight {
	display: block;
}

.tender-matrix__name {
	display: block;
	font-weight: bold;
}

.tender-matrix__price {
	display: block;
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.tender-matrix__total {
	font-weight: bold;
}

.tender-matrix__row--first {
	background-color: var(--color-primary-element-light);
}

.tender-matrix__foot {
	display: flex;
	align-items: center;
	gap: 12px;
	margin-top: 12px;
}

.tender-matrix__formula {
	color: var(--color-text-maxcontrast);
}
</style>
