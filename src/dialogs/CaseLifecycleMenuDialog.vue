<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  One menu holding every lifecycle act on the case.

  The acts used to sit in three places: four header actions, the transitions
  the stages widget drew, and a delete behind its own button. Each was gated
  differently, so a handler found out what they could do by trying. This is the
  same three server answers rendered in one list.

  An act the handler may not perform is SHOWN and disabled with the reason. It
  is never hidden. A hidden act teaches nobody why, and the reason is what
  tells the handler who to ask.

  The menu decides nothing. Every verdict and every sentence in it is copied
  from a server answer, because a second derivation would eventually offer a
  move the write refuses.

  An act that carries a result also offers the result templates of the case's
  case type. This is the close form a handler reaches, so this is where a
  standard refusal is not retyped. A template never writes over what the
  handler already typed.

  `size="normal"`: the default small dialog is about 390px wide, and NcDialog
  reserves no room beside its title for the close button, so "Wat je met deze
  zaak kunt doen" ran under the X. The wider dialog keeps the title clear of it,
  and the acts and their reasons wrap less (lifecycle-dialog-title-clears-the-
  close-button).

  A page can also link the menu to a dialog that is not a lifecycle act
  (`dialogLinks`), such as recording the Woo decision at the decide stage: the
  link shows only where that dialog's own header action is visible for the
  case, and opens it in place of the menu (Ruben's decision on dossiq#5390).

  @spec openspec/specs/case-management/spec.md
  @spec openspec/specs/template-library/spec.md
  @spec openspec/specs/case-management/spec.md#requirement-the-lifecycle-dialogs-title-stays-clear-of-its-close-button-req-cm-78
  @spec openspec/specs/case-management/spec.md#requirement-finishing-or-aborting-a-case-picks-its-result-from-the-case-type-req-cm-80
-->
<template>
	<CnDialog
		:name="
			menuMode
				? t('dossiq', 'What you can do with this case')
				: actTitle(chosen)
		"
		:eyebrow="eyebrow"
		:subtitle="
			menuMode
				? t(
						'dossiq',
						'Only what this case allows now is on. The rest is grey, with the reason.',
					)
				: explainer(chosen)
		"
		width="form"
		data-testid="case-acts-dialog"
		@closing="$emit('close')">
		<div v-if="menuMode" class="case-acts">
			<p v-if="loading" data-testid="case-acts-loading">
				{{ t('dossiq', 'Reading what this case allows.') }}
			</p>

			<!--
				What the case is waiting for, and on whom (REQ-DEC-01). Above
				the list rather than only on the act it blocks: the handler's
				next move is to chase a person, and that answer should not be
				behind a disabled button they have to find first.
			-->
			<ul
				v-if="!loading && awaiting.length > 0"
				class="case-acts__awaiting"
				data-testid="case-awaiting-approval">
				<li
					v-for="entry in awaiting"
					:key="entry.act"
					:data-testid="'case-awaiting-' + entry.act">
					<span class="case-acts__awaiting-label">{{
						heading(entry)
					}}</span>
					<span class="case-acts__reason">{{ entry.sentence }}</span>
					<span
						v-if="approvers(entry)"
						class="case-acts__awaiting-people"
						:data-testid="'case-awaiting-people-' + entry.act">
						{{ approvers(entry) }}
					</span>
					<NcButton
						v-if="!entry.decisionRef"
						:disabled="busy"
						:data-testid="'case-awaiting-ask-' + entry.act"
						@click="askForApproval(entry)">
						{{ t('dossiq', 'Ask for this approval') }}
					</NcButton>
				</li>
			</ul>

			<p
				v-if="error && chosen === null"
				class="case-acts__error"
				data-testid="case-awaiting-error"
				role="alert">
				{{ error }}
			</p>

			<CnChoiceCards
				v-if="!loading"
				:modelValue="chosenKey"
				layout="rows"
				:options="choiceOptions"
				data-testid="case-acts-list"
				@update:modelValue="chooseByKey">
				<template #option-details="{ option }">
					<CnTransitionInputFields
						v-if="chosen !== null && option.value === entryKey(chosen)"
						v-bind="fieldProps"
						@update:modelValue="values = $event" />
				</template>
			</CnChoiceCards>

			<p
				v-if="error && chosen !== null"
				class="case-acts__error"
				data-testid="case-act-error"
				role="alert">
				{{ error }}
			</p>

			<p
				v-if="chosen !== null && missingNote"
				class="case-acts__missing"
				data-testid="case-act-missing">
				{{ missingNote }}
			</p>

			<div
				v-if="shownDialogLinks.length > 0"
				class="case-acts__links"
				data-testid="case-acts-links">
				<NcButton
					v-for="link in shownDialogLinks"
					:key="link.action.id"
					:data-testid="'case-acts-link-' + link.action.id"
					@click="openLinkedDialog(link.action)">
					{{ link.label }}
				</NcButton>
			</div>
		</div>

		<div v-else class="case-acts">
			<CnTransitionInputFields
				v-bind="fieldProps"
				@update:modelValue="values = $event" />

			<p
				v-if="error"
				class="case-acts__error"
				data-testid="case-act-error"
				role="alert">
				{{ error }}
			</p>

			<p
				v-if="missingNote"
				class="case-acts__missing"
				data-testid="case-act-missing">
				{{ missingNote }}
			</p>
		</div>

		<template #actions>
			<NcButton data-testid="case-acts-cancel" @click="back">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<!--
				Busy while the act posts: a transition can take seconds, and a
				button that only greys out reads as one that did nothing.
			-->
			<NcButton
				v-if="chosen !== null"
				data-testid="case-acts-confirm"
				variant="primary"
				:disabled="!canConfirm"
				:aria-busy="busy ? 'true' : null"
				@click="confirm">
				<template v-if="busy || form.confirmIcon || actIcon" #icon>
					<NcLoadingIcon
						v-if="busy"
						:size="20"
						data-testid="case-acts-confirm-busy" />
					<component
						:is="form.confirmIcon"
						v-else-if="form.confirmIcon"
						:size="20" />
					<CnIcon v-else :name="actIcon" :size="20" />
				</template>
				{{ label(chosen) }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import {
	CnChoiceCards,
	CnDialog,
	CnIcon,
	CnTransitionInputFields,
	dispatchAction,
	evaluateVisibleWhenLocal,
	readTransitionInputs,
} from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess, showWarning } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import manifest from '../manifest.json'
import { caseDialogFromRoute } from '../mixins/caseDialog.js'
import { loadOnMount } from '../mixins/loadOnMount.js'
import { caseEyebrow, fetchCaseSummary } from '../services/caseSummary.js'
import { actForm } from '../utils/caseActInputs.js'
import {
	ACTION_NOT_OFFERED_REASON,
	ACTION_UNREAD_REASON,
	buildActsMenu,
	declaredActionBody,
	endpointFor,
	iconFor,
	namesDeclaredActions,
} from '../utils/caseActsMenu.js'
import {
	approvalHeading,
	approversLine,
	awaitingApprovals,
} from '../utils/caseAwaitingApproval.js'
import {
	archiveNotice,
	buildTransitionPayload,
	extensionNotice,
	refusalMessage,
} from '../utils/caseLifecycleHelpers.js'
import { findHeaderAction } from '../utils/manifestHeaderAction.js'
import { failedActionsWarning } from '../utils/transitionOutcome.js'

const PAGE_REFRESH = 'cn:page:refresh'

/**
 * A move's label: "To {status}" when its own label is only the status it
 * leads to, or empty (board DqNextStep, "Naar Besluit"); else the label an
 * administrator wrote.
 *
 * @param {object} entry A menu entry.
 * @return {string} The label.
 * @spec openspec/specs/case-management/spec.md
 */
function moveLabel(entry) {
	const own = String(entry?.label ?? '')
	const status = String(entry?.toStatusName ?? '')
	if (
		entry?.kind === 'transition'
		&& status !== ''
		&& (own === '' || own === status)
	) {
		return t('dossiq', 'To {status}', { status })
	}
	return own
}

/**
 * A menu entry's act id, the empty string when it has none.
 *
 * @param {object} entry A menu entry.
 * @return {string} The act id.
 */
function actId(entry) {
	return String(entry?.id ?? '')
}

// The explainer per entry kind; read before the act's own explainer.
// The dialog each act opens unless the opener names another. Every opener of
// this menu (Next step, More, Suspend the term, the Mine view) shows the same
// entries, so the remedy's dialog is known here rather than per opener. A case
// type that declares no remedy id gets its kind as id (CaseRemedyChoices), so
// `bezwaar` maps to the same dialog as `objection` (dossiq #5386).
const DEFAULT_ACT_DIALOGS = Object.freeze({
	archive: 'case-archive',
	objection: 'remedy-lodge',
	bezwaar: 'remedy-lodge',
})

/**
 * The header action an act opens as its own dialog, or ''.
 *
 * @param {object|undefined} actDialogs The opener's own `{ act: headerActionId }`.
 * @param {string} act The act id.
 * @return {string} The header action id, or '' when the act folds open in the menu.
 */
function dialogFor(actDialogs, act) {
	const id = String(act ?? '')
	if (actDialogs && Object.hasOwn(actDialogs, id)) {
		return String(actDialogs[id] ?? '')
	}
	return String(DEFAULT_ACT_DIALOGS[id] ?? '')
}

// A transition carries the guidance an administrator wrote for it, else it is
// explained in general; a remedy carries its own words.
const KIND_EXPLAINERS = new Map([
	[
		'transition',
		(entry) =>
			entry?.explanation
				? String(entry.explanation)
				: t(
						'dossiq',
						'The next status of the case type. Statuses that cannot follow from here are greyed out.',
					),
	],
	['remedy', (entry) => String(entry.explainer ?? '')],
])

/**
 * The translated label per act. Each entry calls t() on a literal key, so
 * the extractor finds every one; an act without an entry is a move.
 */
const ACT_LABELS = new Map([
	['suspend', () => t('dossiq', 'Suspend')],
	['resume', () => t('dossiq', 'Resume')],
	['extend', () => t('dossiq', 'Extend term')],
	['reopen', () => t('dossiq', 'Reopen or restore from the archive')],
	['finish', () => t('dossiq', 'Finish')],
	['abort', () => t('dossiq', 'Break off')],
	['archive', () => t('dossiq', 'Archive it')],
	['unarchive', () => t('dossiq', 'Reopen or restore from the archive')],
	['hold', () => t('dossiq', 'Hold')],
	['release-hold', () => t('dossiq', 'Take off hold')],
	['promote', () => t('dossiq', 'Promote to case')],
])

/**
 * The explainer of the extend act.
 *
 * Board DqNextStep. Two literal keys, so the extractor finds both;
 * caseActsMenu picks which one applies.
 *
 * @param {object} entry The extend menu entry.
 * @return {string} The translated explainer.
 */
function extendExplainer(entry) {
	return entry?.explainer === 'Once, with a reason. The requester gets a message.'
		? t('dossiq', 'Once, with a reason. The requester gets a message.')
		: t('dossiq', 'With a reason. The requester gets a message.')
}

/**
 * The translated explainer per act, literal keys for the extractor; an
 * act without an entry carries no explainer.
 */
const ACT_EXPLAINERS = new Map([
	[
		'finish',
		() =>
			t(
				'dossiq',
				'Choose the result type. The end date and the archive outcome are recorded.',
			),
	],
	['suspend', () => t('dossiq', 'The term stands still until the answer is in.')],
	[
		'abort',
		() => t('dossiq', 'The case stops without a decision. Asks for a reason.'),
	],
	[
		'archive',
		() =>
			t(
				'dossiq',
				'The case moves to the retention rule its result type carries.',
			),
	],
	['reopen', () => t('dossiq', 'Only for a finished or archived case.')],
	['unarchive', () => t('dossiq', 'Only for a finished or archived case.')],
	['hold', () => t('dossiq', 'Park it internally, the term keeps running.')],
	[
		'release-hold',
		() => t('dossiq', 'You pick the case up again before its date.'),
	],
	[
		'promote',
		() => t('dossiq', 'The term starts now. The case leaves your drafts.'),
	],
	['extend', extendExplainer],
])

/**
 * Ask the three endpoints behind the menu and keep what each answered.
 *
 * `allSettled` and not `all`: one endpoint that is down must not empty
 * the menu. A refused or empty read answers no transitions, or null.
 *
 * @param {string} caseId The case.
 * @return {Promise<{transitions: Array, withheld: Array, state: object|null, acts: object|null}>} The menu's input.
 */
async function readLifecycleMenu(caseId) {
	const id = encodeURIComponent(caseId)
	const [moves, state, acts] = await Promise.allSettled([
		axios.get(generateUrl(`/apps/dossiq/api/case/${id}/available-transitions`)),
		axios.get(generateUrl(`/apps/dossiq/api/case/${id}/lifecycle`)),
		axios.get(generateUrl(`/apps/dossiq/api/case/${id}/acts`)),
	])
	const actsBody = settledData(acts)
	return {
		transitions: settledData(moves)?.transitions ?? [],
		withheld: settledData(moves)?.withheld ?? [],
		state: settledData(state),
		acts: actsBody,
		objectActions: namesDeclaredActions(actsBody)
			? await readObjectActions(caseId)
			: null,
	}
}

/**
 * OpenRegister's action list for the case, null when it could not be read.
 *
 * Read only when an always-available act names a declared action, so a case
 * type that declares none costs no extra request.
 *
 * @param {string} caseId The case.
 * @return {Promise<Array<object>|null>} The actions.
 */
async function readObjectActions(caseId) {
	try {
		const { data } = await axios.get(objectActionUrl(caseId, ''))
		return Array.isArray(data?.actions) ? data.actions : null
	} catch {
		return null
	}
}

/**
 * OpenRegister's action route for the case: the list, or one action's run.
 *
 * @param {string} caseId The case.
 * @param {string} key The action key, '' for the list.
 * @return {string} The URL.
 */
function objectActionUrl(caseId, key) {
	const id = encodeURIComponent(caseId)
	const tail = key === '' ? '' : `/${encodeURIComponent(key)}`
	return generateUrl(
		`/apps/openregister/api/objects/dossiq/case/${id}/actions${tail}`,
	)
}

/**
 * The response body of a settled read, null when it was refused or empty.
 *
 * @param {object} result One `Promise.allSettled` result.
 * @return {object|null} The body.
 */
function settledData(result) {
	return result.status === 'fulfilled' ? (result.value?.data ?? null) : null
}

/**
 * Where to ask for the approval one act of a case waits on.
 *
 * @param {string} caseId The case.
 * @param {string} act The act waiting on the approval.
 * @return {string} The endpoint.
 */
function approvalRequestUrl(caseId, act) {
	const id = encodeURIComponent(caseId)
	return generateUrl(
		`/apps/dossiq/api/case/${id}/approvals/${encodeURIComponent(act)}`,
	)
}

/**
 * The translated sentence for a refused request.
 *
 * @param {object} error What the request threw.
 * @return {string} What to show the handler.
 */
function refusalText(error) {
	return refusalMessage(error?.response?.data ?? {}, (key) => t('dossiq', key))
}

/**
 * The fields an act sends, each defaulted to the empty string.
 *
 * Only what the act asks now is sent: text typed before a pause
 * reason was picked instead of Other is not a reason.
 *
 * @param {object} data What the act's form answers.
 * @return {object} The fields to send.
 */
function askedFields(data) {
	return {
		reason: '',
		resultTypeId: '',
		until: '',
		days: '',
		pauseReason: '',
		...data,
	}
}

export default {
	name: 'CaseLifecycleMenuDialog',

	components: {
		CnChoiceCards,
		CnDialog,
		CnIcon,
		CnTransitionInputFields,
		NcButton,
		NcLoadingIcon,
	},

	mixins: [caseDialogFromRoute, loadOnMount],

	inject: {
		/** The page's action dispatcher, to open an act's own dialog. */
		cnDispatchAction: { default: null },
		/**
		 * CnAppRoot's modal opener and registry. A header action's modal is
		 * mounted by CnAppRoot, above the CnPageRenderer that provides
		 * `cnDispatchAction`, so this dialog opened from the case page never
		 * receives the page's dispatcher; these two are what it can reach.
		 */
		cnOpenModal: { default: null },
		cnRegistry: { default: null },
	},

	props: {
		/** An act to open on directly, such as `archive`, when the case allows it. */
		act: {
			type: String,
			default: '',
		},

		/**
		 * Acts that open a dialog of their own instead of a form in the menu,
		 * as `{ act: headerActionId }` (board DqArchive draws archiving as
		 * its own dialog: `{ archive: 'case-archive' }`).
		 */
		actDialogs: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * Dialogs the menu links to that are not lifecycle acts, as
		 * `[{ action: headerActionId, label }]` (dossiq#5390: "Record the
		 * decision" opens the Woo decision dialog). A link shows only where
		 * its header action's `visibleWhen` holds for the case.
		 */
		dialogLinks: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['close'],

	data() {
		return {
			entries: [],
			kase: null,
			awaiting: [],
			chosen: null,
			loading: true,
			// What the chosen act's inputs hold (caseActInputs.js). The
			// reason, the date and the days carry over from one act to the
			// next; a result and a pause reason do not (`choose`).
			values: {
				reason: '',
				resultTypeId: '',
				until: '',
				days: '14',
				pauseReason: '',
				notifyRequester: true,
				remindRequester: false,
			},

			pauseReasons: [],
			reminder: null,
			caseType: '',
			error: '',
			busy: false,
		}
	},

	computed: {
		/**
		 * The configured dialog links this case may follow: each with its
		 * header action, shown once the case is read and only where that
		 * action's `visibleWhen` holds, and only when a page can open it.
		 *
		 * @return {Array<{action: object, label: string}>} The links.
		 * @spec openspec/specs/case-management/spec.md#requirement-next-step-links-to-the-decision-dialog
		 */
		shownDialogLinks() {
			if (
				!this.menuMode
				|| this.loading
				|| !this.kase
				|| this.ownDialogDispatcher() === null
			) {
				return []
			}
			return (Array.isArray(this.dialogLinks) ? this.dialogLinks : [])
				.map((link) => ({
					link,
					action: findHeaderAction(manifest, String(link?.action ?? '')),
				}))
				.filter(
					({ action }) =>
						action !== null
						&& (!action.visibleWhen
							|| evaluateVisibleWhenLocal(
								action.visibleWhen,
								this.kase,
							)),
				)
				.map(({ link, action }) => ({
					action,
					label: t('dossiq', String(link.label || action.label || '')),
				}))
		},

		/**
		 * @return {string} The context line above the title.
		 * @spec openspec/specs/case-management/spec.md
		 */
		eyebrow() {
			return caseEyebrow(
				this.menuMode ? t('dossiq', 'Next step') : this.label(this.chosen),
				this.kase,
			)
		},

		/**
		 * The chosen act's form: its input declarations and layout.
		 *
		 * @return {object} The form (`actForm`).
		 * @spec openspec/specs/case-management/spec.md
		 */
		form() {
			return actForm(this.chosen, {
				caseType: this.caseType,
				caseId: this.targetCaseId,
				requester: String(this.kase?.initiatorDisplayName ?? ''),
				reminder: this.reminder,
			})
		},

		/**
		 * What the chosen act's inputs read: the case for the summary, the
		 * case type's pause reasons and the act's result types.
		 *
		 * @return {object} The context.
		 * @spec openspec/specs/case-management/spec.md
		 */
		formContext() {
			return {
				kase: this.kase,
				pauseReasons: this.pauseReasons,
				resultTypes: this.resultOptions,
			}
		},

		/**
		 * The values against the declarations: whether the form is complete,
		 * and what it sends.
		 *
		 * @return {{complete: boolean, data: object}} The reading.
		 * @spec openspec/specs/case-management/spec.md
		 */
		answers() {
			return readTransitionInputs(this.form.inputs, this.values, {
				context: this.formContext,
			})
		},

		/**
		 * The result types the chosen act may close with, as the engine sent them.
		 *
		 * @return {Array<{id: string, name: string}>} The choices, empty when none.
		 * @spec openspec/specs/status-transition-engine/spec.md
		 */
		resultOptions() {
			return Array.isArray(this.chosen?.resultTypes)
				? this.chosen.resultTypes
				: []
		},

		/**
		 * Whether the dialog lists every act (the case's Lifecycle menu), rather
		 * than opening on one act the manifest named (`act`).
		 *
		 * @return {boolean} True for the list.
		 * @spec openspec/specs/case-management/spec.md
		 */
		menuMode() {
			return this.act === '' || this.chosen === null
		},

		/**
		 * The acts as choice cards: what each does, or why the case does not allow it now.
		 * A refused act carries its reason once, as the card's disabled reason.
		 *
		 * @return {Array<object>} CnChoiceCards options.
		 * @spec openspec/specs/case-management/spec.md
		 */
		choiceOptions() {
			return this.entries.map((entry) => ({
				value: this.entryKey(entry),
				label: this.label(entry),
				icon: iconFor(entry),
				description: entry.disabled ? '' : this.explainer(entry),
				disabled: Boolean(entry.disabled),
				disabledReason: this.refusalOn(entry),
			}))
		},

		/**
		 * The icon the chosen act's card shows, for its confirm button.
		 *
		 * @return {string} A registered icon name, '' when none is chosen.
		 * @spec openspec/specs/case-management/spec.md
		 */
		actIcon() {
			return this.chosen === null ? '' : iconFor(this.chosen)
		},

		/**
		 * The chosen act's card, or null.
		 *
		 * @return {string|null} The card value.
		 * @spec openspec/specs/case-management/spec.md
		 */
		chosenKey() {
			return this.chosen === null ? null : this.entryKey(this.chosen)
		},

		/**
		 * What the chosen act's inputs are drawn with.
		 *
		 * @return {object} CnTransitionInputFields props.
		 * @spec openspec/specs/case-management/spec.md
		 */
		fieldProps() {
			return {
				inputs: this.form.inputs,
				modelValue: this.values,
				context: this.formContext,
				columns: this.form.columns,
				summary: this.form.summary,
				notice: this.form.notice,
				disabled: this.busy,
				markRequired: false,
				// The boards mark what is NOT required ("(niet verplicht)").
				markOptional: true,
				'data-testid': 'case-act-fields-' + String(this.chosen?.id ?? ''),
			}
		},

		/**
		 * Whether the act may be posted: not while posting, and only with every
		 * input it asks filled. A pause reason picker needs a pick and the free
		 * text only after Other; a closing move with results waits for one,
		 * because the engine refuses the close without it.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/case-management/spec.md
		 */
		canConfirm() {
			return !this.busy && this.chosen !== null && this.answers.complete
		},

		/**
		 * Why the confirm button is still grey, when a result is what it waits for.
		 *
		 * A closing act waits for a result, and the button alone said nothing
		 * about it: a handler saw Finish greyed and no reason. A case type that
		 * declares no result at all can never be finished here, and the note
		 * says who can change that rather than leaving the handler to look.
		 *
		 * @return {string} The note, empty when nothing is missing or the gap is not the result.
		 * @spec openspec/specs/case-management/spec.md#requirement-finishing-or-aborting-a-case-picks-its-result-from-the-case-type-req-cm-80
		 */
		missingNote() {
			if (this.busy || this.chosen === null || this.answers?.complete) {
				return ''
			}
			const inputs = Array.isArray(this.form?.inputs) ? this.form.inputs : []
			const asksResult = inputs.some(
				(input) =>
					input?.field === 'resultTypeId' && input?.required === true,
			)
			if (
				!asksResult
				|| String(this.values?.resultTypeId ?? '').trim() !== ''
			) {
				return ''
			}
			if (this.resultOptions.length === 0) {
				return t(
					'dossiq',
					'This case type has no result to close with. An administrator adds one to the case type.',
				)
			}
			return t(
				'dossiq',
				'Pick a result first: the case cannot close without one.',
			)
		},
	},

	methods: {
		/**
		 * Close the menu and open a linked dialog.
		 *
		 * @param {object} action The header action the link names.
		 * @return {void}
		 * @spec openspec/specs/case-management/spec.md#requirement-next-step-links-to-the-decision-dialog
		 */
		openLinkedDialog(action) {
			const dispatch = this.ownDialogDispatcher()
			if (dispatch === null) {
				return
			}
			this.$emit('close')
			dispatch(action, { tokenCtx: { objectId: this.targetCaseId } })
		},

		t,

		/**
		 * One translated label.
		 *
		 * 🔴 EVERY ACT'S LABEL IS A LITERAL `t()` CALL (in `ACT_LABELS`), not a lookup of
		 * the string the menu carries. The l10n extractor reads literal calls
		 * out of the source, so `t('dossiq', entry.label)` gives translators
		 * nothing at all: the strings would ship English on every instance and
		 * the check would pass, because there would be no key to miss.
		 *
		 * A transition's label is the exception and is passed through: it is
		 * authored by an administrator in the workflow template, in their own
		 * language, so there is no key for it and nothing to translate.
		 *
		 * @param {object} entry A menu entry.
		 * @return {string} The label.
		 * @spec openspec/specs/case-management/spec.md
		 */
		label(entry) {
			const label = ACT_LABELS.get(actId(entry))
			return label ? label() : moveLabel(entry)
		},

		/**
		 * One translated explainer, for the same reason label() reads literal keys.
		 *
		 * @param {object} entry A menu entry.
		 * @return {string} The explainer, empty when the entry carries none.
		 * @spec openspec/specs/case-management/spec.md
		 */
		explainer(entry) {
			const explainer =
				KIND_EXPLAINERS.get(entry?.kind) ?? ACT_EXPLAINERS.get(actId(entry))
			return explainer ? explainer(entry) : ''
		},

		/**
		 * One translated refusal.
		 *
		 * The sentences the menu builds for a refused term gesture are the
		 * same four `refusalMessage` prints for the matching code, so they are
		 * translated through it: one key per refusal, shared by the menu and
		 * by the dialog behind it. A refusal the SERVER authored, which is
		 * every role refusal, is shown as it arrived.
		 *
		 * @param {object} entry A menu entry.
		 * @return {string} The refusal, empty when the entry is not refused.
		 * @spec openspec/specs/case-management/spec.md
		 */
		refusalOn(entry) {
			if (!entry?.disabled || !entry?.reason) {
				return ''
			}

			if (entry.reason === ACTION_NOT_OFFERED_REASON) {
				return t('dossiq', 'You may not do this on this case.')
			}
			if (entry.reason === ACTION_UNREAD_REASON) {
				return t('dossiq', 'Could not check whether you may do this now.')
			}
			// A withheld move names what it still waits for, in the server's words.
			if (entry.withheld === true) {
				return t('dossiq', 'Waits for {reasons}.', { reasons: entry.reason })
			}

			return entry.kind === 'gesture'
				? t('dossiq', entry.reason)
				: String(entry.reason)
		},

		/**
		 * Ask the three endpoints and merge their answers into one menu.
		 *
		 * `allSettled` and not `all`: one endpoint that is down must not empty
		 * the menu, because an empty menu is a legitimate answer for a case in
		 * a terminal status and the two would be indistinguishable.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/case-management/spec.md
		 */
		async load() {
			if (!this.targetCaseId) {
				this.loading = false
				return
			}
			const read = await readLifecycleMenu(this.targetCaseId)

			this.entries = this.withOwnDialogs(buildActsMenu(read))
			this.readSummary()
			this.choosePreset()
			this.awaiting = awaitingApprovals(read.acts)
			this.applyLifecycleState(read.state)
			this.loading = false
		},

		/**
		 * Read the case summary for the menu's heading, in the background.
		 */
		readSummary() {
			fetchCaseSummary(this.targetCaseId).then((kase) => {
				this.kase = kase
			})
		},

		/**
		 * Open the act the menu was opened for, when it is on offer and enabled.
		 */
		choosePreset() {
			const preset = this.entries.find(
				(entry) => entry.id === this.act && !entry.disabled,
			)
			if (this.act !== '' && preset !== undefined) {
				this.choose(preset)
			}
		},

		/**
		 * Keep what the lifecycle answer says about the case type.
		 *
		 * @param {object|null} stateBody The lifecycle answer, null when refused.
		 */
		applyLifecycleState(stateBody) {
			// The case type scopes the result templates. '' is a real answer:
			// the picker then offers the templates meant for every case type.
			this.caseType = String(stateBody?.caseType ?? '')
			this.pauseReasons = Array.isArray(stateBody?.pauseReasons)
				? stateBody.pauseReasons
				: []
			this.reminder = stateBody?.requesterReminder ?? null
		},

		/**
		 * Ask decidiq to walk the approval one act waits on, then re-read.
		 *
		 * Only offered while no approval has been asked for. Once decidiq has
		 * it, the walk and its people are decidiq's, and the row says who it
		 * waits on instead.
		 *
		 * @param {object} entry One row of the awaiting list.
		 * @return {Promise<void>}
		 * @spec openspec/specs/besluitvorming-leaf/spec.md
		 */
		async askForApproval(entry) {
			this.busy = true
			this.error = ''
			const url = approvalRequestUrl(this.targetCaseId, entry.act)
			try {
				await axios.post(url)
				await this.load()
			} catch (e) {
				this.error = refusalText(e)
			} finally {
				this.busy = false
			}
		},

		/**
		 * The name of one outstanding approval.
		 *
		 * @param {object} entry One row of the awaiting list.
		 * @return {string} The heading.
		 * @spec openspec/specs/besluitvorming-leaf/spec.md
		 */
		/**
		 * The menu without the remedies this page has no dialog for: a remedy
		 * is lodged in its own dialog (`actDialogs`), never posted from here.
		 *
		 * @param {Array<object>} entries The built menu.
		 * @return {Array<object>} The entries this page can act on.
		 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-from-the-case-page-req-rml-003
		 */
		withOwnDialogs(entries) {
			return entries.filter(
				(entry) =>
					entry.kind !== 'remedy'
					|| dialogFor(this.actDialogs, entry.id) !== '',
			)
		},

		heading(entry) {
			return approvalHeading(entry)
		},

		/**
		 * The people one outstanding approval waits on.
		 *
		 * Empty when decidiq named none, and the sentence beside it already
		 * says so, so nothing here renders an empty list as nobody.
		 *
		 * @param {object} entry One row of the awaiting list.
		 * @return {string} The names, or ''.
		 * @spec openspec/specs/besluitvorming-leaf/spec.md
		 */
		approvers(entry) {
			return approversLine(entry)
		},

		/**
		 * @param {object} entry A menu entry.
		 * @return {string} The dialog title while that act is open.
		 * @spec openspec/specs/case-management/spec.md
		 */
		actTitle(entry) {
			return actForm(entry).title || this.label(entry)
		},

		/**
		 * The card value of one act: its kind and id, since a transition and a gesture may share an id.
		 *
		 * @param {object} entry A menu entry.
		 * @return {string} The value.
		 * @spec openspec/specs/case-management/spec.md
		 */
		entryKey(entry) {
			return `${entry.kind}:${entry.id}`
		},

		/**
		 * Choose the act behind a card.
		 *
		 * @param {string} key The card value.
		 * @return {void}
		 * @spec openspec/specs/case-management/spec.md
		 */
		chooseByKey(key) {
			const entry = this.entries.find(
				(candidate) => this.entryKey(candidate) === key,
			)
			if (entry) {
				this.choose(entry)
			}
		},

		/**
		 * Open one act's form.
		 *
		 * @param {object} entry The entry the handler pressed.
		 * @return {void}
		 * @spec openspec/specs/case-management/spec.md
		 */
		choose(entry) {
			if (entry.disabled) {
				return
			}
			if (this.openOwnDialog(entry)) {
				return
			}
			this.chosen = entry
			this.error = ''
			// A result or a pause reason picked for one act is not an answer for another.
			this.values = { ...this.values, resultTypeId: '', pauseReason: '' }
		},

		/**
		 * Open the dialog an act is configured to open, closing the menu.
		 *
		 * Without a page to open it (no dispatcher), or without the action the
		 * configuration names, the act's form folds open in the menu as before.
		 *
		 * @param {object} entry The entry the handler pressed.
		 * @return {boolean} Whether a dialog of its own was opened.
		 * @spec openspec/specs/case-management/spec.md
		 */
		openOwnDialog(entry) {
			const named = dialogFor(this.actDialogs, entry?.id)
			const dispatch = this.ownDialogDispatcher()
			if (named === '' || dispatch === null) {
				return false
			}
			const action = findHeaderAction(manifest, named)
			if (action === null) {
				return false
			}
			this.$emit('close')
			dispatch(action, { tokenCtx: { objectId: this.targetCaseId } })
			return true
		},

		/**
		 * What opens an act's own dialog: the page's dispatcher when this
		 * dialog sits under the page, else nextcloud-vue's dispatchAction over
		 * CnAppRoot's modal opener, which is where a header action's modal is
		 * mounted. Null when neither is there.
		 *
		 * @return {((action: object, context: object) => void)|null} The dispatcher, or null.
		 * @spec openspec/specs/case-management/spec.md#archive-a-closed-case
		 */
		ownDialogDispatcher() {
			if (typeof this.cnDispatchAction === 'function') {
				return this.cnDispatchAction
			}
			if (typeof this.cnOpenModal !== 'function') {
				return null
			}
			return (action, context) =>
				dispatchAction(action, {
					router: this.$router ?? null,
					registry: this.cnRegistry ?? {},
					openModal: this.cnOpenModal,
					...context,
				})
		},

		/**
		 * Go back to the list, or close when already on it.
		 *
		 * @return {void}
		 * @spec openspec/specs/case-management/spec.md
		 */
		back() {
			if (this.chosen === null || this.menuMode) {
				this.$emit('close')
				return
			}
			this.chosen = null
			this.error = ''
		},

		/**
		 * Post the act, and keep the form open on a refusal.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/case-management/spec.md
		 */
		async confirm() {
			if (!this.canConfirm) {
				return
			}
			this.busy = true
			this.error = ''
			try {
				await this.postChosen(askedFields(this.answers.data))
				this.refreshAndClose()
			} catch (error) {
				this.error = refusalText(error)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Post the chosen act: a transition, or a lifecycle act.
		 *
		 * @param {object} sent The fields the act asks.
		 * @return {Promise<void>}
		 */
		postChosen(sent) {
			if (this.chosen.kind === 'transition') {
				return this.postTransition(sent)
			}

			return String(this.chosen.action ?? '') !== ''
				? this.postDeclaredAction(sent)
				: this.postAct(sent)
		},

		/**
		 * Run a declared action through OpenRegister's action route.
		 *
		 * OpenRegister checks the right, the `when` and the inputs again on the
		 * run, and audits it once; a refusal comes back as the error shown.
		 *
		 * @param {object} sent The fields the act asks.
		 * @return {Promise<void>}
		 * @spec openspec/specs/process-step-configuration/spec.md
		 */
		async postDeclaredAction(sent) {
			await axios.post(
				objectActionUrl(this.targetCaseId, String(this.chosen.action)),
				declaredActionBody(sent),
			)
		},

		/**
		 * Tell the page to re-read, and close the menu.
		 */
		refreshAndClose() {
			emit(PAGE_REFRESH, {})
			this.$emit('close')
		},

		/**
		 * Take the chosen transition.
		 *
		 * @param {object} sent The fields the act asks.
		 * @return {Promise<void>}
		 */
		async postTransition(sent) {
			const id = encodeURIComponent(this.targetCaseId)
			const { data } = await axios.post(
				generateUrl(`/apps/dossiq/api/case/${id}/transition`),
				buildTransitionPayload({
					transitionId: this.chosen.id,
					comment: sent.reason,
					resultTypeId: sent.resultTypeId,
				}),
			)
			// A 200 is not the same as everything having happened: the
			// status moves before the automatic actions run, and the
			// engine answers `partial` naming what failed.
			this.warnAboutFailedActions(data)
		},

		/**
		 * Post the chosen lifecycle act to its own endpoint.
		 *
		 * @param {object} sent The fields the act asks.
		 * @return {Promise<void>}
		 */
		async postAct(sent) {
			const id = encodeURIComponent(this.targetCaseId)
			const { data } = await axios.post(
				generateUrl(
					`/apps/dossiq/api/case/${id}/${endpointFor(this.chosen)}`,
				),
				this.actPayload(sent),
			)
			this.sayWhetherTheRequesterWasTold(data, this.chosen.id)
		},

		/**
		 * The body of a lifecycle act: the asked fields, plus whether to tell
		 * the requester on an archive, or remind them on a suspend that offers it.
		 *
		 * @param {object} sent The fields the act asks.
		 * @return {object} The request body.
		 */
		actPayload(sent) {
			return {
				reason: sent.reason,
				resultTypeId: sent.resultTypeId,
				until: sent.until,
				days: Number(sent.days) || 0,
				pauseReason: sent.pauseReason,
				...(this.chosen.id === 'archive'
					? { notifyRequester: this.values.notifyRequester === true }
					: {}),

				...(this.chosen.id === 'suspend' && this.reminder
					? { remindRequester: this.values.remindRequester === true }
					: {}),
			}
		},

		/**
		 * Tell the handler when the case moved without all of its work.
		 *
		 * A warning rather than an error, and the dialog still closes: the move
		 * itself happened and is recorded, so holding the dialog open would
		 * offer a retry of something that is already done.
		 *
		 * @param {object} data The transition response body.
		 * @return {void}
		 * @spec openspec/specs/status-transition-engine/spec.md
		 */
		warnAboutFailedActions(data) {
			const warning = failedActionsWarning(data)
			if (warning !== '') {
				showWarning(warning)
			}
		},

		/**
		 * After an extension or an archive, say whether the requester was told.
		 *
		 * The extension stands either way and the dialog closes. A notice that
		 * did not go out is a warning with its reason, so the handler can tell
		 * the requester another way. An act that answers no notice says nothing.
		 *
		 * @param {object} data The act's response body.
		 * @param {string} [act] The act that answered.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/term-extension-limit/spec.md#requirement-an-extension-answers-whether-the-requester-was-told-req-tel-002
		 */
		sayWhetherTheRequesterWasTold(data, act = '') {
			const translate = (s) => t('dossiq', s)
			const notice =
				act === 'archive'
					? archiveNotice(data, translate)
					: extensionNotice(data, translate)
			if (notice === null) {
				return
			}
			if (notice.told) {
				showSuccess(notice.text)
			} else {
				showWarning(notice.text)
			}
		},
	},
}
</script>

<style scoped>
/* The dialog body already pads the list; the board starts the first act
   22px under the subtitle and ends the body 22px under the last one. */
.case-acts {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.case-acts__reason,
.case-acts__explainer {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.case-acts__awaiting {
	border-inline-start: 4px solid var(--color-warning, var(--color-primary));
	display: flex;
	flex-direction: column;
	gap: 8px;
	list-style: none;
	margin: 0;
	padding: 8px 12px;
}

.case-acts__awaiting li {
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.case-acts__awaiting-label {
	font-weight: bold;
}

.case-acts__awaiting-people {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.case-acts__links {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.case-acts__error {
	color: var(--color-error-text, var(--color-error));
}

.case-acts__missing {
	color: var(--color-text-maxcontrast);
}
</style>
