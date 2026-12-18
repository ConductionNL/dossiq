<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Document review on a case: relevance apart from the verdict, the stopping rule
  and the recall samples, the batches and their reviewers, and what is still open.
  Board DqWooReview (design-system #191).

  GENERIC (decision 182). Any case type switches it on with
  `documentReview.enabled`; the Woo-verzoek is one such case type. The panel
  asks the summary whether review is on and says so plainly when it is not,
  rather than drawing empty tiles on a case that never reviews its documents.

  IT DERIVES NO VERDICT. Counts, unseen pages, estimates and whether the
  stopping rule was met all come from the server, so this panel and the
  routes that refuse a decision cannot disagree.

  Triage rules (REQ-WRT-002) are listed in order with their conditions, what
  they mark documents as, and how many documents each decided; the server
  applies them and never touches a document a reviewer marked.

  @spec openspec/specs/document-review/spec.md
-->
<template>
	<div class="document-review" data-testid="document-review">
		<NcLoadingIcon v-if="loading" :size="24" />

		<NcEmptyContent
			v-else-if="error"
			data-testid="document-review-error"
			:name="t('dossiq', 'The document review is unavailable')"
			:description="error">
			<template #icon>
				<AlertCircleOutline :size="20" />
			</template>
			<template #action>
				<NcButton data-testid="document-review-retry" @click="load">
					{{ t('dossiq', 'Try again') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<p
			v-else-if="!enabled"
			class="document-review__off"
			data-testid="document-review-off">
			{{
				t(
					'dossiq',
					'The case type of this case does not review its documents for relevance.',
				)
			}}
		</p>

		<template v-else>
			<section
				class="document-review__section"
				data-testid="document-review-status">
				<h3>{{ t('dossiq', 'Where the review stands') }}</h3>
				<p class="document-review__lead">
					{{
						t(
							'dossiq',
							'First relevant or not, then a verdict. Only relevant documents get a verdict.',
						)
					}}
				</p>
				<ul class="document-review__tiles">
					<li
						v-for="tile in tiles"
						:key="tile.key"
						:data-testid="'document-review-tile-' + tile.key">
						<span class="document-review__tile-label">{{
							tile.label
						}}</span>
						<strong class="document-review__tile-value">{{
							tile.value
						}}</strong>
						<span class="document-review__tile-note">{{
							tile.note
						}}</span>
					</li>
				</ul>
				<p
					v-if="unseenPageCount > 0"
					class="document-review__unseen"
					role="status"
					data-testid="document-review-unseen">
					{{
						n(
							'dossiq',
							'The decision and the publication wait until every required page is seen: {pages} page in {documents} to go.',
							'The decision and the publication wait until every required page is seen: {pages} pages in {documents} to go.',
							unseenPageCount,
							{
								pages: unseenPageCount,
								documents: n(
									'dossiq',
									'{count} document',
									'{count} documents',
									unseenDocumentCount,
									{ count: unseenDocumentCount },
								),
							},
						)
					}}
				</p>
			</section>

			<section
				class="document-review__section"
				data-testid="document-review-recall">
				<div class="document-review__head">
					<h3>
						{{ t('dossiq', 'Stopping rule and how much was found') }}
					</h3>
					<NcButton
						:disabled="!canDraw"
						data-testid="document-review-draw"
						@click="showSampleDialog = true">
						{{ t('dossiq', 'Draw a sample') }}
					</NcButton>
				</div>

				<p
					v-if="rule"
					class="document-review__lead"
					data-testid="document-review-rule">
					{{
						t(
							'dossiq',
							'Target: {target}% found with {confidence}% confidence. Declared by {user} on {date}, before the first document was marked. Nobody can change it after that.',
							ruleWords,
						)
					}}
				</p>
				<template v-else>
					<p
						class="document-review__lead"
						data-testid="document-review-no-rule">
						{{
							reviewStarted
								? t(
										'dossiq',
										'No stopping rule was declared before review started, so none will be recorded as met.',
									)
								: t(
										'dossiq',
										'No stopping rule is declared yet. It can only be declared before the first document is marked.',
									)
						}}
					</p>
					<form
						v-if="!reviewStarted"
						class="document-review__rule-form"
						data-testid="document-review-rule-form"
						@submit.prevent="declareRule">
						<label for="document-review-target">{{
							t('dossiq', 'Target recall (%)')
						}}</label>
						<input
							id="document-review-target"
							v-model.number="ruleForm.target"
							type="number"
							min="50"
							max="99"
							required />
						<label for="document-review-confidence">{{
							t('dossiq', 'Confidence')
						}}</label>
						<select
							id="document-review-confidence"
							v-model.number="ruleForm.confidence">
							<option :value="0.9">90%</option>
							<option :value="0.95">95%</option>
							<option :value="0.99">99%</option>
						</select>
						<NcButton type="submit" variant="primary" :disabled="saving">
							{{ t('dossiq', 'Declare the stopping rule') }}
						</NcButton>
					</form>
				</template>
				<p
					v-if="actionError"
					class="document-review__refusal"
					role="alert"
					data-testid="document-review-refusal">
					{{ actionError }}
				</p>

				<ul class="document-review__samples">
					<li
						v-for="sample in samples"
						:key="sample.id"
						:class="{
							'document-review__sample--met':
								!!sample.stoppingRuleMetAt,
						}"
						data-testid="document-review-sample">
						<strong>{{
							t('dossiq', 'Sample drawn {date}', {
								date: day(sample.drawnAt),
							})
						}}</strong>
						<span
							class="document-review__pill cn-status-badge cn-status-badge--default"
							data-testid="document-review-sample-state"
							>{{ sampleState(sample) }}</span
						>
						<span>{{ sampleLine(sample) }}</span>
						<span class="document-review__meta">{{
							sampleMeta(sample)
						}}</span>
						<ul
							v-if="sample.recallLowerBound === undefined"
							class="document-review__judge">
							<li
								v-for="ref in unjudged(sample)"
								:key="ref"
								data-testid="document-review-sample-document">
								<span>{{ ref }}</span>
								<NcButton
									:disabled="saving"
									data-testid="document-review-judge-in"
									@click="judge(sample, ref, true)">
									{{ t('dossiq', 'Relevant after all') }}
								</NcButton>
								<NcButton
									:disabled="saving"
									data-testid="document-review-judge-out"
									@click="judge(sample, ref, false)">
									{{ t('dossiq', 'Not relevant') }}
								</NcButton>
							</li>
						</ul>
					</li>
				</ul>
			</section>

			<section
				class="document-review__section"
				data-testid="document-review-rules">
				<div class="document-review__head">
					<h3>{{ t('dossiq', 'Rules for relevant or not') }}</h3>
					<span class="document-review__buttons">
						<NcButton
							data-testid="document-review-new-rule"
							@click="editRule(null)">
							{{ t('dossiq', 'Add a rule') }}
						</NcButton>
						<NcButton
							variant="primary"
							:disabled="
								saving
								|| activeRuleCount === 0
								|| unmarkedCount === 0
							"
							data-testid="document-review-apply-rules"
							@click="applyRules">
							{{
								n(
									'dossiq',
									'Apply the rules to {count} document',
									'Apply the rules to {count} documents',
									unmarkedCount,
									{ count: unmarkedCount },
								)
							}}
						</NcButton>
					</span>
				</div>
				<p class="document-review__lead">
					{{
						t(
							'dossiq',
							'A rule only marks unmarked documents, without opening them. What a reviewer marked, a rule leaves alone.',
						)
					}}
				</p>
				<p
					v-if="applied"
					class="document-review__applied"
					role="status"
					data-testid="document-review-applied">
					{{
						n(
							'dossiq',
							'The rules marked {count} document.',
							'The rules marked {count} documents.',
							applied.marked,
							{ count: applied.marked },
						)
					}}
				</p>
				<ol v-if="rules.length > 0" class="document-review__rules">
					<li
						v-for="(triageRule, index) in rules"
						:key="triageRule.id"
						:class="{
							'document-review__rule--off':
								triageRule.active === false,
						}"
						data-testid="document-review-rule-row">
						<span class="document-review__rule-number">{{
							index + 1
						}}</span>
						<span class="document-review__rule-name">
							<strong>{{ triageRule.name }}</strong>
							<span
								class="document-review__meta"
								data-testid="document-review-rule-conditions"
								>{{ conditionLine(triageRule.conditions) }}</span
							>
						</span>
						<span
							class="document-review__pill cn-status-badge cn-status-badge--default"
							>{{
								triageRule.effect === 'in-scope'
									? t('dossiq', 'Relevant')
									: t('dossiq', 'Not relevant')
							}}</span
						>
						<span class="document-review__rule-count">
							<span data-testid="document-review-rule-decided">{{
								n(
									'dossiq',
									'{count} document',
									'{count} documents',
									triageRule.decided ?? 0,
									{ count: triageRule.decided ?? 0 },
								)
							}}</span>
							<span
								v-if="triageRule.overturned"
								class="document-review__meta"
								>{{
									n(
										'dossiq',
										'{count} overturned by a reviewer',
										'{count} overturned by a reviewer',
										triageRule.overturned,
										{ count: triageRule.overturned },
									)
								}}</span
							>
							<span
								v-if="triageRule.active === false"
								class="document-review__meta"
								>{{ t('dossiq', 'Switched off') }}</span
							>
						</span>
						<NcActions
							:aria-label="
								t('dossiq', 'Actions for rule {name}', {
									name: triageRule.name,
								})
							">
							<NcActionButton
								data-testid="document-review-rule-documents-toggle"
								@click="toggleRuleDocuments(triageRule)">
								{{
									openRule === triageRule.name
										? t('dossiq', 'Hide its documents')
										: t('dossiq', 'Show its documents')
								}}
							</NcActionButton>
							<NcActionButton
								data-testid="document-review-rule-edit"
								@click="editRule(triageRule)">
								{{ t('dossiq', 'Change') }}
							</NcActionButton>
							<NcActionButton
								data-testid="document-review-rule-toggle"
								@click="toggleRule(triageRule)">
								{{
									triageRule.active === false
										? t('dossiq', 'Switch on')
										: t('dossiq', 'Switch off')
								}}
							</NcActionButton>
							<NcActionButton
								data-testid="document-review-rule-delete"
								@click="deleteRule(triageRule)">
								{{ t('dossiq', 'Delete') }}
							</NcActionButton>
						</NcActions>
						<div
							v-if="openRule === triageRule.name"
							class="document-review__rule-documents"
							data-testid="document-review-rule-documents">
							<p
								v-if="ruleDocumentsError"
								role="alert"
								class="document-review__refusal">
								{{ ruleDocumentsError }}
							</p>
							<p v-else-if="ruleDocumentsLoading" role="status">
								{{ t('dossiq', 'Loading…') }}
							</p>
							<p
								v-else-if="ruleDocuments.length === 0"
								class="document-review__meta">
								{{
									t(
										'dossiq',
										'The rule holds no document now: a reviewer marked every one it decided.',
									)
								}}
							</p>
							<ul v-else>
								<li
									v-for="ref in ruleDocuments"
									:key="ref"
									:data-document="ref">
									<NcButton
										variant="tertiary"
										:data-testid="
											'document-review-rule-document-' + ref
										"
										@click="openDocument(ref, triageRule.name)">
										{{ titles[ref] || ref }}
									</NcButton>
								</li>
							</ul>
							<p
								v-if="ruleDocumentsTotal > ruleDocuments.length"
								class="document-review__meta">
								{{
									t(
										'dossiq',
										'The first {shown} of {total} are listed.',
										{
											shown: ruleDocuments.length,
											total: ruleDocumentsTotal,
										},
									)
								}}
							</p>
						</div>
					</li>
				</ol>
				<p
					v-else
					class="document-review__lead"
					data-testid="document-review-no-rules">
					{{ t('dossiq', 'No rule yet.') }}
				</p>
			</section>

			<section
				class="document-review__section"
				data-testid="document-review-batches">
				<div class="document-review__head">
					<h3>{{ t('dossiq', 'Batches and reviewers') }}</h3>
					<NcButton
						data-testid="document-review-new-batch"
						@click="showBatchDialog = true">
						{{ t('dossiq', 'Make a batch') }}
					</NcButton>
				</div>
				<p class="document-review__lead">
					{{
						t(
							'dossiq',
							'Each batch has one reviewer, who gets a task for it. A document is in at most one open batch.',
						)
					}}
				</p>
				<table v-if="batches.length > 0" class="document-review__table">
					<thead>
						<tr>
							<th scope="col">{{ t('dossiq', 'Review batch') }}</th>
							<th scope="col">{{ t('dossiq', 'Reviewer') }}</th>
							<th scope="col">{{ t('dossiq', 'Documents') }}</th>
							<th scope="col">{{ t('dossiq', 'Progress') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="batch in batches"
							:key="batch.id"
							data-testid="document-review-batch">
							<td>{{ batch.name }}</td>
							<td>{{ batch.assignee }}</td>
							<td>{{ (batch.documents || []).length }}</td>
							<td>
								{{
									t('dossiq', '{done} of {total}', {
										done: batch.progress?.assessed ?? 0,
										total: batch.progress?.total ?? 0,
									})
								}}
							</td>
						</tr>
					</tbody>
				</table>
				<p
					v-else
					class="document-review__lead"
					data-testid="document-review-no-batches">
					{{ t('dossiq', 'No batch yet.') }}
				</p>
			</section>

			<section
				class="document-review__section"
				data-testid="document-review-outstanding">
				<h3>{{ t('dossiq', 'What is still open') }}</h3>
				<p class="document-review__lead">
					{{
						t(
							'dossiq',
							'Unmarked documents and relevant documents without a verdict. What is not relevant is not listed here.',
						)
					}}
				</p>
				<ul class="document-review__outstanding">
					<li
						v-for="ref in outstanding"
						:key="ref"
						:data-document="ref"
						data-testid="document-review-open-document">
						<NcButton
							variant="tertiary"
							:data-testid="'document-review-read-' + ref"
							@click="openDocument(ref)">
							{{ titles[ref] || ref }}
						</NcButton>
						<span v-if="unseen[ref]" class="document-review__meta">
							{{
								t('dossiq', 'Pages still to see: {pages}', {
									pages: unseen[ref].join(', '),
								})
							}}
						</span>
					</li>
				</ul>
			</section>
		</template>

		<RecallSampleDialog
			v-if="showSampleDialog"
			:caseId="objectId"
			:nullSetSize="nullSetSize"
			@close="showSampleDialog = false"
			@drawn="onChanged" />
		<TriageRuleDialog
			v-if="showRuleDialog"
			:caseId="objectId"
			:rule="editingRule"
			@close="showRuleDialog = false"
			@saved="onChanged" />
		<ReviewDocumentDialog
			v-if="reading"
			:caseId="objectId"
			:documentRef="reading.ref"
			:title="titles[reading.ref] || ''"
			:ruleName="reading.rule"
			@close="reading = null"
			@marked="onMarked" />
		<ReviewBatchDialog
			v-if="showBatchDialog"
			:caseId="objectId"
			:documents="outstanding"
			@close="showBatchDialog = false"
			@created="onChanged" />
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import RecallSampleDialog from '../../dialogs/RecallSampleDialog.vue'
import ReviewBatchDialog from '../../dialogs/ReviewBatchDialog.vue'
import ReviewDocumentDialog from '../../dialogs/ReviewDocumentDialog.vue'
import TriageRuleDialog from '../../dialogs/TriageRuleDialog.vue'
import { caseTab } from '../../mixins/caseTab.js'
import { loadOnMount } from '../../mixins/loadOnMount.js'
import { documentTitles, ruleDocuments } from '../../services/reviewDocuments.js'

/**
 * A share as a percentage with one decimal, Dutch style.
 *
 * @param {number} value A share between 0 and 1.
 * @return {string} The percentage.
 */
function percent(value) {
	return (Math.round(Number(value) * 1000) / 10).toLocaleString('nl-NL')
}

/**
 * A count the summary may leave out, as a number.
 *
 * @param {number|null|undefined} value The count.
 * @return {number} The count, or 0.
 */
function countOf(value) {
	return value ?? 0
}

/**
 * The list in a list answer, or none when the answer carries no list.
 *
 * @param {object} response The axios response.
 * @return {Array<object>} The results.
 */
function resultsOf(response) {
	return Array.isArray(response.data?.results) ? response.data.results : []
}

/**
 * Why the review could not be read: the server's message, or a plain sentence.
 *
 * @param {object} error The failure.
 * @return {string} The sentence to show.
 */
function loadFailure(error) {
	return (
		error?.response?.data?.message
		|| t('dossiq', 'The document review could not be read.')
	)
}

/**
 * The four tiles of the board, each reading its count from the summary.
 *
 * @type {Array<object>}
 */
const REVIEW_TILES = [
	{
		key: 'in-scope',
		label: () => t('dossiq', 'Relevant'),
		value: (summary) => countOf(summary?.relevance?.inScope),
		note: (summary) =>
			t('dossiq', '{count} with a verdict', {
				count: countOf(summary?.verdicts?.total),
			}),
	},
	{
		key: 'out-of-scope',
		label: () => t('dossiq', 'Not relevant'),
		value: (summary) => countOf(summary?.relevance?.outOfScope),
		note: () => t('dossiq', 'no verdict needed'),
	},
	{
		key: 'unmarked',
		label: () => t('dossiq', 'Not marked yet'),
		value: (summary) => countOf(summary?.relevance?.unmarked),
		note: () => t('dossiq', 'waiting for a rule or a reviewer'),
	},
	{
		key: 'outstanding',
		label: () => t('dossiq', 'Still to assess'),
		value: (summary) => countOf(summary?.outstanding?.count),
		note: () => t('dossiq', 'relevant without a verdict, and unmarked'),
	},
]

export default {
	name: 'DocumentReviewPanel',

	components: {
		AlertCircleOutline,
		NcActionButton,
		NcActions,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		RecallSampleDialog,
		ReviewBatchDialog,
		ReviewDocumentDialog,
		TriageRuleDialog,
	},

	mixins: [caseTab, loadOnMount],

	data() {
		return {
			loading: true,
			error: '',
			actionError: '',
			saving: false,
			summary: null,
			batches: [],
			rule: null,
			reviewStarted: false,
			samples: [],
			ruleForm: { target: 80, confidence: 0.95 },
			showSampleDialog: false,
			showBatchDialog: false,
			rules: [],
			applied: null,
			showRuleDialog: false,
			editingRule: null,
			titles: {},
			reading: null,
			openRule: '',
			ruleDocuments: [],
			ruleDocumentsTotal: 0,
			ruleDocumentsLoading: false,
			ruleDocumentsError: '',
		}
	},

	computed: {
		/**
		 * Whether the case type switches document review on.
		 *
		 * @return {boolean} True when on.
		 *
		 * @spec openspec/specs/woo-review-triage/spec.md#requirement-the-woo-verzoek-case-type-enables-document-review-req-wrt-w01
		 */
		enabled() {
			return this.summary?.enabled === true
		},

		/**
		 * The four tiles of the board: relevant, not relevant, unmarked, still to assess.
		 *
		 * @return {Array<object>} The tiles.
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
		 */
		tiles() {
			return REVIEW_TILES.map((tile) => ({
				key: tile.key,
				label: tile.label(),
				value: tile.value(this.summary),
				note: tile.note(this.summary),
			}))
		},

		/**
		 * The outstanding documents.
		 *
		 * @return {Array<string>} The document refs.
		 */
		outstanding() {
			const documents = this.summary?.outstanding?.documents
			return Array.isArray(documents)
				? documents.map((ref) => String(ref?.documentRef ?? ref))
				: []
		},

		/**
		 * Unseen required pages by document.
		 *
		 * @return {object} Pages by document ref.
		 */
		unseen() {
			const unseen = this.summary?.unseen
			return unseen && typeof unseen === 'object' && !Array.isArray(unseen)
				? unseen
				: {}
		},

		/**
		 * How many required pages nobody has seen yet.
		 *
		 * @return {number} The pages.
		 */
		unseenPageCount() {
			return Object.values(this.unseen).reduce(
				(sum, pages) => sum + (Array.isArray(pages) ? pages.length : 0),
				0,
			)
		},

		/**
		 * How many documents still have unseen required pages.
		 *
		 * @return {number} The documents.
		 */
		unseenDocumentCount() {
			return Object.keys(this.unseen).length
		},

		/**
		 * How many documents nobody has marked yet: what applying the rules looks at.
		 *
		 * @return {number} The documents.
		 */
		unmarkedCount() {
			return this.summary?.relevance?.unmarked ?? 0
		},

		/**
		 * How many rules run when the rules are applied.
		 *
		 * @return {number} The active rules.
		 */
		activeRuleCount() {
			return this.rules.filter((rule) => rule.active !== false).length
		},

		/**
		 * The null set: not relevant plus unmarked.
		 *
		 * @return {number} N.
		 */
		nullSetSize() {
			const relevance = this.summary?.relevance ?? {}
			return (relevance.outOfScope ?? 0) + (relevance.unmarked ?? 0)
		},

		/**
		 * Whether a sample can be drawn: there is something in the null set.
		 *
		 * @return {boolean} True when it can.
		 */
		canDraw() {
			return this.nullSetSize > 0
		},

		/**
		 * The words of the declared rule.
		 *
		 * @return {object} The placeholders.
		 */
		ruleWords() {
			return {
				target: percent(this.rule?.targetRecall ?? 0),
				confidence: percent(this.rule?.confidence ?? 0),
				user: this.rule?.declaredBy ?? '',
				date: this.day(this.rule?.declaredAt),
			}
		},
	},

	watch: {
		objectId: 'load',
	},

	methods: {
		t,
		n,

		/**
		 * The base url of the case's review routes.
		 *
		 * @param {string} path The path under `/review`.
		 * @return {string} The url.
		 */
		url(path) {
			return generateUrl(
				`/apps/dossiq/api/cases/${encodeURIComponent(this.objectId)}/review${path}`,
			)
		},

		/**
		 * Read the summary, and when review is on, the batches and the recall.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/document-review/spec.md
		 */
		async load() {
			if (!this.objectId) {
				this.loading = false
				return
			}
			this.loading = true
			this.error = ''
			try {
				await this.readSummary()
			} catch (e) {
				// Fails closed: an unreadable review and an empty one look the same, and only one is safe to decide on.
				this.error = loadFailure(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Read the summary, and when review is on, the rest of the review.
		 *
		 * @return {Promise<void>}
		 */
		async readSummary() {
			const { data } = await axios.get(this.url('/summary'))
			this.summary = data ?? null
			if (this.enabled) {
				await this.loadReview()
			}
		},

		/**
		 * Read the batches, the recall and the rules of a case that reviews its documents.
		 *
		 * @return {Promise<void>}
		 */
		async loadReview() {
			const [batches, recall, rules] = await Promise.all([
				axios.get(this.url('/batches')),
				axios.get(this.url('/recall')),
				axios.get(this.url('/triage/rules')),
			])
			this.batches = resultsOf(batches)
			this.rules = resultsOf(rules)
			this.keepRecall(recall.data)
			await this.readTitles(this.outstanding)
		},

		/**
		 * Learn the titles of documents the panel lists; a list without them still shows their references.
		 *
		 * @param {Array<string>} refs The documents.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
		 */
		async readTitles(refs) {
			const unknown = refs.filter((ref) => !(ref in this.titles))
			if (unknown.length === 0) {
				return
			}
			try {
				this.titles = { ...this.titles, ...(await documentTitles(unknown)) }
			} catch {
				// Titles are a courtesy: the references stand in.
			}
		},

		/**
		 * Open one document to read and mark it.
		 *
		 * @param {string} ref  The document.
		 * @param {string} [rule] The rule that marked it, when it is listed under one.
		 * @return {void}
		 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
		 */
		openDocument(ref, rule = '') {
			this.reading = { ref, rule }
		},

		/**
		 * A reviewer marked the document: read the review again, and the rule's list if it is open.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		async onMarked() {
			this.reading = null
			await this.load()
			if (this.openRule !== '') {
				await this.readRuleDocuments(this.openRule)
			}
		},

		/**
		 * Show or hide the documents a rule decided.
		 *
		 * @param {{name: string}} triageRule The rule.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		async toggleRuleDocuments(triageRule) {
			if (this.openRule === triageRule.name) {
				this.openRule = ''
				return
			}
			this.openRule = triageRule.name
			await this.readRuleDocuments(triageRule.name)
		},

		/**
		 * Read the documents a rule still holds, with their titles.
		 *
		 * @param {string} name The rule's name.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		async readRuleDocuments(name) {
			this.ruleDocumentsLoading = true
			this.ruleDocumentsError = ''
			try {
				const { refs, total } = await ruleDocuments(this.objectId, name)
				this.ruleDocuments = refs
				this.ruleDocumentsTotal = total
				await this.readTitles(refs)
			} catch {
				this.ruleDocuments = []
				this.ruleDocumentsTotal = 0
				this.ruleDocumentsError = t(
					'dossiq',
					'The documents of this rule could not be read.',
				)
			} finally {
				this.ruleDocumentsLoading = false
			}
		},

		/**
		 * Keep the stopping rule, whether review started, and the samples.
		 *
		 * @param {object|undefined} recall The recall answer.
		 * @return {void}
		 */
		keepRecall(recall) {
			this.rule = recall?.rule ?? null
			this.reviewStarted = recall?.reviewStarted === true
			this.samples = Array.isArray(recall?.samples) ? recall.samples : []
		},

		/**
		 * Declare the stopping rule from the form.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-a-stopping-rule-is-declared-before-review-and-then-fixed-req-wrs-001
		 */
		async declareRule() {
			this.saving = true
			this.actionError = ''
			try {
				const { data } = await axios.post(this.url('/stopping-rule'), {
					targetRecall: Number(this.ruleForm.target) / 100,
					confidence: Number(this.ruleForm.confidence),
				})
				this.rule = data
			} catch (e) {
				this.actionError =
					e?.response?.data?.message
					|| t(
						'dossiq',
						'The stopping rule cannot be stored, so nothing was declared.',
					)
			} finally {
				this.saving = false
			}
		},

		/**
		 * The sampled documents not judged yet.
		 *
		 * @param {object} sample The sample.
		 * @return {Array<string>} The document refs.
		 */
		unjudged(sample) {
			const judged =
				sample.judgements && typeof sample.judgements === 'object'
					? sample.judgements
					: {}
			return (sample.documents || [])
				.map(String)
				.filter((ref) => !(ref in judged))
		},

		/**
		 * Judge one sampled document in or out of scope, in the sample only.
		 *
		 * @param {object}  sample  The sample.
		 * @param {string}  ref     The document.
		 * @param {boolean} inScope Relevant after all.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-the-recall-is-estimated-from-an-elusion-sample-with-its-uncertainty-req-wrs-002
		 */
		async judge(sample, ref, inScope) {
			this.saving = true
			this.actionError = ''
			try {
				const { data } = await axios.post(
					this.url(
						`/recall/samples/${encodeURIComponent(sample.id)}/judgements`,
					),
					{ documentRef: ref, inScope },
				)
				this.samples = this.samples.map((row) =>
					row.id === sample.id ? data : row,
				)
			} catch (e) {
				this.actionError =
					e?.response?.data?.message
					|| t(
						'dossiq',
						'The Recall sample cannot be stored, so nothing was drawn or judged.',
					)
			} finally {
				this.saving = false
			}
		},

		/**
		 * A dialog drew a sample, made a batch or saved a rule: read the review again.
		 *
		 * @return {Promise<void>}
		 */
		async onChanged() {
			this.showSampleDialog = false
			this.showBatchDialog = false
			this.showRuleDialog = false
			await this.load()
		},

		/**
		 * Open the rule dialog, for a new rule or to change one.
		 *
		 * @param {object|null} rule The rule, or null for a new one.
		 * @return {void}
		 */
		editRule(rule) {
			this.editingRule = rule
			this.showRuleDialog = true
		},

		/**
		 * The conditions of a rule as one sentence, every part joined by "and".
		 *
		 * @param {object} conditions The conditions.
		 * @return {string} The sentence.
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		conditionLine(conditions) {
			const words = {
				custodian: (value) => t('dossiq', 'custodian is {value}', { value }),
				sourceSystem: (value) =>
					t('dossiq', 'source system is {value}', { value }),

				senderDomain: (value) =>
					t('dossiq', 'sender domain is {value}', { value }),

				mimeType: (value) => t('dossiq', 'file type is {value}', { value }),
				dateFrom: (value) =>
					t('dossiq', 'dated from {value}', {
						value: this.longDay(value),
					}),

				dateTo: (value) =>
					t('dossiq', 'dated up to {value}', {
						value: this.longDay(value),
					}),

				textContains: (value) =>
					t('dossiq', 'the text contains {value}', { value }),

				textNotContains: (value) =>
					t('dossiq', 'the text does not contain {value}', { value }),
			}
			const parts = Object.entries(
				conditions && typeof conditions === 'object' ? conditions : {},
			)
				.filter(([key, value]) => words[key] && String(value ?? '') !== '')
				.map(([key, value]) => words[key](String(value)))
			if (parts.length === 0) {
				return ''
			}
			const line = parts.join(' ' + t('dossiq', 'and') + ' ')
			return line.charAt(0).toUpperCase() + line.slice(1)
		},

		/**
		 * A day with its year, as the board writes a rule's dates.
		 *
		 * @param {string} value A YYYY-MM-DD day.
		 * @return {string} The day.
		 */
		longDay(value) {
			const date = new Date(value)
			return Number.isNaN(date.getTime())
				? String(value)
				: date.toLocaleDateString('nl-NL', {
						day: 'numeric',
						month: 'long',
						year: 'numeric',
					})
		},

		/**
		 * Apply the active rules to every unmarked document, then read the review again.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		async applyRules() {
			this.saving = true
			this.actionError = ''
			try {
				const { data } = await axios.post(this.url('/triage/apply'))
				await this.load()
				this.applied = data
			} catch (e) {
				this.actionError =
					e?.response?.data?.message
					|| t(
						'dossiq',
						'The triage rules cannot be stored or applied, so nothing was marked.',
					)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Switch a rule off, or back on.
		 *
		 * @param {object} rule The rule.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		async toggleRule(rule) {
			await this.changeRule(() =>
				axios.put(this.url(`/triage/rules/${encodeURIComponent(rule.id)}`), {
					active: rule.active === false,
				}),
			)
		},

		/**
		 * Delete a rule; what it marked stays marked.
		 *
		 * @param {object} rule The rule.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
		 */
		async deleteRule(rule) {
			await this.changeRule(() =>
				axios.delete(
					this.url(`/triage/rules/${encodeURIComponent(rule.id)}`),
				),
			)
		},

		/**
		 * Send a change to a rule and read the review again; a refusal is shown.
		 *
		 * @param {function(): Promise} request The request to send.
		 * @return {Promise<void>}
		 */
		async changeRule(request) {
			this.saving = true
			this.actionError = ''
			try {
				await request()
				await this.load()
			} catch (e) {
				this.actionError =
					e?.response?.data?.message
					|| t(
						'dossiq',
						'The triage rules cannot be stored or applied, so nothing was marked.',
					)
			} finally {
				this.saving = false
			}
		},

		/**
		 * A date as the board writes it.
		 *
		 * @param {string} value An ISO moment.
		 * @return {string} The day.
		 */
		day(value) {
			if (!value) {
				return ''
			}
			const date = new Date(value)
			return Number.isNaN(date.getTime())
				? String(value)
				: date.toLocaleDateString('nl-NL', { day: 'numeric', month: 'long' })
		},

		/**
		 * The state of a sample: in progress, met, or under the target.
		 *
		 * @param {object} sample The sample.
		 * @return {string} The state.
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-meeting-the-stopping-rule-is-recorded-req-wrs-003
		 */
		sampleState(sample) {
			if (sample.recallLowerBound === undefined) {
				return t('dossiq', '{judged} of {total} judged', {
					judged: countOf(sample.progress?.judged),
					total: countOf(sample.progress?.total),
				})
			}
			if (sample.stoppingRuleMetAt) {
				return t('dossiq', 'Stopping rule met')
			}
			return this.rule
				? t('dossiq', 'Below the target')
				: t('dossiq', 'Estimated')
		},

		/**
		 * The estimate line, or nothing while judgements are open.
		 *
		 * @param {object} sample The sample.
		 * @return {string} The line.
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-the-recall-is-estimated-from-an-elusion-sample-with-its-uncertainty-req-wrs-002
		 */
		sampleLine(sample) {
			if (sample.recallLowerBound === undefined) {
				return ''
			}
			const words = {
				estimate: percent(sample.recallEstimate),
				lower: percent(sample.recallLowerBound),
				confidence: percent(sample.confidence),
			}
			if (this.rule && !sample.stoppingRuleMetAt) {
				return t(
					'dossiq',
					'An estimated {estimate}% found. Lower bound {lower}% at {confidence}% confidence, against a target of {target}%.',
					{ ...words, target: percent(this.rule.targetRecall) },
				)
			}
			return t(
				'dossiq',
				'An estimated {estimate}% found. Lower bound {lower}% at {confidence}% confidence.',
				words,
			)
		},

		/**
		 * The numbers an estimate rests on: n, k, N and found.
		 *
		 * @param {object} sample The sample.
		 * @return {string} The line.
		 *
		 * @spec openspec/specs/document-review/spec.md#requirement-the-recall-is-estimated-from-an-elusion-sample-with-its-uncertainty-req-wrs-002
		 */
		sampleMeta(sample) {
			return t(
				'dossiq',
				'{n} of {N} not relevant or unmarked documents · {k} relevant after all · {found} found',
				{
					n: (sample.documents || []).length,
					N: sample.nullSetSize ?? 0,
					k: sample.k ?? '–',
					found: sample.found ?? 0,
				},
			)
		},
	},
}
</script>

<style scoped>
.document-review {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 6);
}

.document-review__section {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
}

.document-review__head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 2);
}

.document-review__lead,
.document-review__meta {
	color: var(--color-text-maxcontrast);
}

.document-review__tiles {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
	gap: calc(var(--default-grid-baseline) * 2);
}

.document-review__tiles li {
	display: flex;
	flex-direction: column;
	padding: calc(var(--default-grid-baseline) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.document-review__tile-value {
	font-size: 1.6em;
}

.document-review__unseen,
.document-review__refusal {
	padding: calc(var(--default-grid-baseline) * 2)
		calc(var(--default-grid-baseline) * 3);
	border-radius: var(--border-radius);
	background: var(--color-warning-hover, var(--color-background-dark));
}

.document-review__rule-form {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.document-review__samples li {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	padding: calc(var(--default-grid-baseline) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.document-review__judge li {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.document-review__sample--met {
	border-color: var(--color-success);
}

.document-review__pill {
	align-self: flex-start;
	background: var(--color-background-dark);
}

.document-review__buttons {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
}

.document-review__rules {
	margin: 0;
	padding: 0;
	list-style: none;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.document-review__rules li {
	display: grid;
	grid-template-columns: 32px minmax(0, 2fr) auto minmax(0, 1fr) 44px;
	gap: calc(var(--default-grid-baseline) * 2);
	align-items: center;
	padding: calc(var(--default-grid-baseline) * 3);
}

.document-review__rules li + li {
	border-top: 1px solid var(--color-border);
}

/* A rule's documents open under its row, across the whole row. */
.document-review__rule-documents {
	grid-column: 1 / -1;
}

.document-review__rule-documents ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.document-review__rules .document-review__rule-documents li {
	display: block;
	padding: 0;
	border-top: none;
}

.document-review__rule--off {
	opacity: 0.7;
}

.document-review__rule-number {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 26px;
	height: 26px;
	border-radius: 50%;
	background: var(--color-background-dark);
	font-weight: 700;
}

.document-review__rule-name,
.document-review__rule-count {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.document-review__applied {
	padding: calc(var(--default-grid-baseline) * 2)
		calc(var(--default-grid-baseline) * 3);
	border-radius: var(--border-radius);
	background: var(--color-background-dark);
}

@media (max-width: 720px) {
	.document-review__rules li {
		grid-template-columns: 32px minmax(0, 1fr) 44px;
	}

	.document-review__rules li > .document-review__pill,
	.document-review__rules li > .document-review__rule-count {
		grid-column: 2;
	}
}

.document-review__table {
	width: 100%;
	border-collapse: collapse;
}

.document-review__table th,
.document-review__table td {
	padding: calc(var(--default-grid-baseline) * 2);
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}
</style>
