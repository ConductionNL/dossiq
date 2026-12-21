/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One menu, built from three server answers, with every refusal already in it.
 *
 * The acts on a case used to sit in three places: four header actions on the
 * page, the transitions the stages widget drew, and a delete behind its own
 * button. Each was gated differently, and a handler found out what they could
 * do by trying.
 *
 * So this merges the three reads the page already makes into one ordered list:
 *
 *  - `/available-transitions`, the moves the lifecycle provider publishes,
 *    each already carrying `guardsPassed` and the guard's own sentence;
 *  - `/lifecycle`, which of suspend, resume, extend and reopen the case allows;
 *  - `/acts`, the role-gated acts, each with the group that would grant it.
 *
 * 🔴 A REFUSED ACT IS IN THE LIST, DISABLED, WITH ITS REASON. Never absent.
 * An act that is simply missing teaches nobody why, and the handler's next
 * move depends entirely on the answer: "you may not archive this" ends the
 * conversation, "archiving needs the archivaris group" starts one.
 *
 * 🔑 IT DERIVES NOTHING THE SERVER ALREADY DECIDED. Every `disabled` and
 * every `reason` here is copied from an answer, not computed. A second
 * derivation would eventually offer a move the write refuses, and the handler
 * would meet that disagreement as a button that fails after they press it.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import {
	transitionBlockReason,
	transitionIsBlocked,
} from './caseLifecycleHelpers.js'

/**
 * The four statutory gestures, in the order the menu shows them.
 *
 * Each names the flag on `/lifecycle` that decides whether it is offered, and
 * the sentence to show when it is not. The sentences are the same ones
 * `refusalMessage` prints for the matching code, so the menu and the dialog
 * behind it cannot say different things about the same refusal.
 *
 * @type {Array<{act: string, flag: string, label: string, reason: string}>}
 */
export const TERM_GESTURES = [
	{
		act: 'suspend',
		flag: 'canSuspend',
		label: 'Suspend',
		reason: 'This case type does not allow suspension.',
	},
	{
		act: 'resume',
		flag: 'canResume',
		label: 'Resume',
		reason: 'This case is not suspended.',
	},
	{
		act: 'extend',
		flag: 'canExtend',
		label: 'Extend term',
		reason: 'This case type does not allow an extension.',
	},
	{
		act: 'reopen',
		flag: 'canReopen',
		label: 'Reopen or restore from the archive',
		reason: 'Only for a finished or archived case.',
	},
]

/**
 * Why Extend term is refused on a case that used every extension its case
 * type allows. The same sentence `refusalMessage` prints for
 * `extension_limit_reached`.
 *
 * @type {string}
 */
export const EXTENSION_LIMIT_REASON =
	'The term of this case was already extended as often as its case type allows.'

/**
 * Whether the case used every extension its case type allows.
 *
 * @param {object} state The `/lifecycle` answer.
 * @return {boolean} False when the case type states no limit.
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/term-extension-limit/spec.md#requirement-a-case-type-states-how-often-its-term-may-be-extended-req-tel-001
 */
function extensionsUsedUp(state) {
	const limit = state?.maxExtensions
	if (typeof limit !== 'number' || !Number.isInteger(limit) || limit < 1) {
		return false
	}

	return Number(state?.extensionCount ?? 0) >= limit
}

/**
 * The sentence a refused gesture shows.
 *
 * @param {{act: string, reason: string}} gesture One of TERM_GESTURES.
 * @param {object} state The `/lifecycle` answer.
 * @return {string} The refusal.
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/term-extension-limit/spec.md#requirement-a-case-type-states-how-often-its-term-may-be-extended-req-tel-001
 */
function gestureReason(gesture, state) {
	if (gesture.act === 'extend' && extensionsUsedUp(state)) {
		return EXTENSION_LIMIT_REASON
	}

	return gesture.reason
}

/**
 * What an offered gesture says beforehand, '' for the gestures that say nothing.
 *
 * Board DqNextStep: the extension names its limit, its reason and the
 * message the requester gets before the handler chooses it.
 *
 * @param {{act: string}} gesture One of TERM_GESTURES.
 * @param {object|null} state The `/lifecycle` answer.
 * @return {string} The explainer, as an l10n key.
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/term-extension-limit/spec.md#requirement-an-extension-answers-whether-the-requester-was-told-req-tel-002
 */
function gestureExplainer(gesture, state) {
	if (gesture.act === 'suspend') {
		return 'The term stands still until the answer is in.'
	}
	if (gesture.act === 'reopen') {
		return 'Only for a finished or archived case.'
	}
	if (gesture.act !== 'extend') {
		return ''
	}

	return state?.maxExtensions === 1
		? 'Once, with a reason. The requester gets a message.'
		: 'With a reason. The requester gets a message.'
}

/**
 * The three ending acts, in the order the menu shows them.
 *
 * @type {Array<{act: string, label: string, explainer: string}>}
 */
export const ENDING_ACTS = [
	{
		act: 'finish',
		label: 'Finish',
		explainer:
			'Choose the result type. The end date and the archive outcome are recorded.',
	},
	{
		act: 'abort',
		label: 'Break off',
		explainer: 'The case stops without a decision. Asks for a reason.',
	},
	{
		act: 'archive',
		label: 'Archive it',
		explainer: 'The case moves to the retention rule its result type carries.',
	},
]

/**
 * Whether a value read back from JSON means true.
 *
 * @param {boolean|number|string|null|undefined} value The stored value.
 * @return {boolean} True only for the values that mean true.
 */
function yes(value) {
	return value === true || value === 1 || value === '1' || value === 'true'
}

/**
 * The transitions half of the menu.
 *
 * @param {Array<object>} transitions The `/available-transitions` answer.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/case-management/spec.md
 */
function transitionEntries(transitions) {
	return (Array.isArray(transitions) ? transitions : [])
		.filter((row) => row && typeof row === 'object')
		.map((row) => ({
			kind: 'transition',
			id: String(row.id ?? row.action ?? ''),
			label: String(row.label ?? row.name ?? ''),
			// The administrator's own guidance for this move, as the engine
			// answers it (REQ-STE guidance): read beside the move while choosing.
			explanation: String(row.explanation ?? '').trim(),
			// A guard that refused with no sentence of its own still disables
			// the entry: a button that stayed enabled because nobody wrote a
			// message would send the handler into a refusal instead of telling
			// them beforehand.
			disabled: transitionIsBlocked(row),
			reason: transitionBlockReason(row),
			toStatus: String(row.toStatus ?? ''),
			toStatusName: String(row.toStatusName ?? ''),
			// Copied from the engine's answer, never derived here: whether
			// the move closes the case, and the results it may close with.
			closesCase: row.closesCase === true,
			resultTypes: resultChoices(row.resultTypes),
		}))
		.filter((entry) => entry.id !== '')
}

/**
 * The transitions the engine withholds, as disabled entries with why.
 *
 * `/available-transitions` answers them apart from the offered ones, each
 * with the things it still waits for (`reasons`, written by the server). The
 * menu shows them grey with those reasons, as board DqNextStep draws "Naar
 * Publiceren": a hidden move teaches nobody what it waits for.
 *
 * @param {Array<object>} withheld The `/available-transitions` answer's `withheld`.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/status-transition-engine/spec.md
 */
function withheldEntries(withheld) {
	return (Array.isArray(withheld) ? withheld : [])
		.filter(
			(row) => row && typeof row === 'object' && String(row.id ?? '') !== '',
		)
		.map((row) => ({
			kind: 'transition',
			id: String(row.id),
			label: String(row.label ?? row.name ?? ''),
			disabled: true,
			withheld: true,
			reason: (Array.isArray(row.reasons) ? row.reasons : [])
				.map((reason) => String(reason ?? '').trim())
				.filter((reason) => reason !== '')
				.join(', '),
			toStatus: String(row.toStatus ?? ''),
			toStatusName: '',
			closesCase: false,
			resultTypes: [],
		}))
}

/**
 * The result types a closing move offers, as id and name.
 *
 * @param {Array<object>|undefined} rows The engine's `resultTypes`.
 * @return {Array<{id: string, name: string}>} The choices, without blank ids.
 * @spec openspec/specs/status-transition-engine/spec.md
 */
function resultChoices(rows) {
	return (Array.isArray(rows) ? rows : [])
		.filter(
			(row) => row && typeof row === 'object' && String(row.id ?? '') !== '',
		)
		.map((row) => ({
			id: String(row.id),
			name: String(row.name ?? '') || String(row.id),
		}))
}

/**
 * The four statutory gestures, offered or refused with the reason.
 *
 * @param {object|null} state The `/lifecycle` answer.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/case-management/spec.md
 */
function gestureEntries(state) {
	// An unreadable state offers the gestures ENABLED rather than hiding them.
	// The endpoint is the authority either way, and a menu that greyed
	// everything out because its own read failed would look exactly like a
	// case nobody is allowed to touch.
	const unread = !state || typeof state !== 'object'

	return TERM_GESTURES.map((gesture) => ({
		kind: 'gesture',
		id: gesture.act,
		label: gesture.label,
		disabled: unread ? false : state[gesture.flag] !== true,
		reason: unread
			? ''
			: state[gesture.flag] === true
				? ''
				: gestureReason(gesture, state),
		explainer: gestureExplainer(gesture, unread ? null : state),
	}))
}

/**
 * The three role-gated ending acts.
 *
 * @param {object|null} acts The `/acts` answer.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/case-management/spec.md
 */
function endingEntries(acts) {
	const verdicts = Array.isArray(acts?.acts) ? acts.acts : []
	const archived = yes(acts?.archived)

	return ENDING_ACTS.filter((ending) => {
		// Archive leaves the list once the case is in the archive, and Restore
		// takes its place (see archiveStateEntries). Two entries both enabled
		// would let a handler archive a case that is already archived, which
		// the platform answers with a shrug rather than a refusal, so nothing
		// on screen would say what had happened. Finish and Abort stay: they
		// are refused by their own guards, each with a sentence.
		return ending.act !== 'archive' || archived === false
	}).map((ending) => {
		const verdict = verdicts.find((row) => String(row?.act ?? '') === ending.act)

		return {
			kind: 'ending',
			id: ending.act,
			label: ending.label,
			explainer: ending.explainer,
			// An absent verdict disables the act and says so, rather than
			// offering it. These three write archival consequences, and the
			// reading that is safe for a term gesture is not safe here.
			disabled: verdict ? verdict.allowed !== true : true,
			reason: verdict
				? String(verdict.reason ?? '')
				: 'What you may do with this case could not be read.',
			role: verdict ? String(verdict.role ?? '') : '',
			// Finish and abort close with one of the case type's results, the
			// same list the act refuses against. Archive takes the result the
			// case already has.
			resultTypes:
				ending.act === 'archive' ? [] : resultChoices(acts?.resultTypes),
		}
	})
}

/**
 * Restore, offered on an archived case and on no other.
 *
 * 🔑 THE ENTRY IS READ OFF THE PLATFORM'S MARKER, not off `archiveStatus`.
 * `/acts` answers `archived` from `@self.archived`, which is the same fact the
 * lists exclude on, so the menu and the Cases page cannot disagree about which
 * cases are in the archive. A case imported over ZGW carrying
 * `archiefstatus: gearchiveerd` and no marker is in every working lens, and
 * offering Restore on it would be a button that takes nothing back.
 *
 * It is its own entry rather than an ending act because it is the one act on
 * this menu that UNDOES something.
 *
 * @param {object|null} acts The `/acts` answer.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/case-management/spec.md
 */
function archiveStateEntries(acts) {
	if (!yes(acts?.archived)) {
		return []
	}

	const verdicts = Array.isArray(acts?.acts) ? acts.acts : []
	const verdict = verdicts.find((row) => String(row?.act ?? '') === 'archive')

	return [
		{
			kind: 'state',
			id: 'unarchive',
			label: 'Reopen or restore from the archive',
			explainer: 'Only for a finished or archived case.',
			...unarchiveVerdict(verdict),
		},
	]
}

/**
 * Restoring asks the same role archiving does, so the verdict on `archive`
 * is the verdict on this. An absent verdict disables it and says so, exactly
 * as the ending acts do: this one writes an archival consequence too.
 *
 * @param {object|undefined} verdict The verdict on `archive`.
 * @return {{disabled: boolean, reason: string, role: string}} The entry's state.
 */
function unarchiveVerdict(verdict) {
	if (!verdict) {
		return {
			disabled: true,
			reason: 'What you may do with this case could not be read.',
			role: '',
		}
	}
	return {
		disabled: verdict.allowed !== true,
		reason: String(verdict.reason ?? ''),
		role: String(verdict.role ?? ''),
	}
}

/**
 * The label and explainer of each act that depends on the case's own state.
 */
const STATE_ACTS = {
	'release-hold': {
		label: 'Take off hold',
		explainer: 'You pick the case up again before its date.',
	},
	hold: {
		label: 'Hold',
		explainer: 'Park it internally, the term keeps running.',
	},
	promote: {
		label: 'Promote to case',
		explainer: 'The term starts now. The case leaves your drafts.',
	},
}

/**
 * Hold, release and promote, which depend on the case's own state.
 *
 * @param {object|null} acts The `/acts` answer.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/case-management/spec.md
 */
function stateEntries(acts) {
	const entries = [stateEntry(yes(acts?.held) ? 'release-hold' : 'hold')]
	if (yes(acts?.draft)) {
		entries.push(stateEntry('promote'))
	}
	return entries
}

/**
 * One state act as a menu entry.
 *
 * @param {string} id The act, a key of STATE_ACTS.
 * @return {object} The entry.
 */
function stateEntry(id) {
	return {
		kind: 'state',
		id,
		label: STATE_ACTS[id].label,
		explainer: STATE_ACTS[id].explainer,
		disabled: false,
		reason: '',
	}
}

/**
 * The order of the acts after the transitions, as board DqNextStep draws
 * them: finishing straight after the moves, then the acts on the term and on
 * the handler's own time, then the acts that end or undo.
 *
 * @type {Array<string>}
 */
export const ACT_ORDER = [
	'finish',
	'suspend',
	'extend',
	'hold',
	'release-hold',
	'promote',
	'resume',
	'abort',
	'archive',
	'unarchive',
	'reopen',
]

/**
 * The icon each act shows in the menu, by act id; a transition shows an arrow.
 *
 * @type {Object<string, string>}
 */
export const ACT_ICONS = {
	transition: 'ArrowRight',
	finish: 'FlagOutline',
	suspend: 'PauseCircleOutline',
	extend: 'CalendarClock',
	hold: 'TimerSandEmpty',
	'release-hold': 'TimerSandEmpty',
	promote: 'ArrowUpBoldCircle',
	resume: 'Play',
	abort: 'StopCircleOutline',
	archive: 'ArchiveOutline',
	unarchive: 'Restore',
	reopen: 'History',
	remedy: 'ScaleBalance',
}

/**
 * The icon of one menu entry, '' when it has none.
 *
 * @param {object} entry One menu entry.
 * @return {string} A registered icon name.
 * @spec openspec/specs/case-management/spec.md
 */
export function iconFor(entry) {
	return kindIcon(entry) ?? ACT_ICONS[String(entry?.id ?? '')] ?? ''
}

/**
 * The icon an entry takes from its kind, undefined when its id decides.
 *
 * @param {object} entry The menu entry.
 * @return {string|undefined} The icon name.
 */
function kindIcon(entry) {
	if (entry?.kind === 'transition') {
		return ACT_ICONS.transition
	}
	if (entry?.kind === 'always') {
		return String(entry.icon ?? '')
	}
	return entry?.kind === 'remedy' ? ACT_ICONS.remedy : undefined
}

/**
 * The whole menu, in the order a handler reads it.
 *
 * Transitions first, because moving the case along is the ordinary act, then
 * the acts the case type allows in every phase, then the rest in ACT_ORDER.
 *
 * @param {object} answers The three server answers.
 * @param {Array<object>} [answers.transitions] The `/available-transitions` list.
 * @param {Array<object>} [answers.withheld] The moves it withholds, with their reasons.
 * @param {object|null} [answers.state] The `/lifecycle` answer.
 * @param {object|null} [answers.acts] The `/acts` answer, carrying both the
 *   role-gated ending acts and the case type's always-available ones.
 * @param {Array<object>|null} [answers.objectActions] OpenRegister's action
 *   list for the case, read when an always-available act names a declared action.
 * @return {Array<object>} The menu entries.
 * @spec openspec/specs/case-management/spec.md
 */
export function buildActsMenu({
	transitions,
	withheld,
	state,
	acts,
	objectActions,
} = {}) {
	const rank = (entry) => {
		const at = ACT_ORDER.indexOf(entry.id)
		return at === -1 ? ACT_ORDER.length : at
	}
	// Reopen and Restore are one entry, as board DqNextStep draws it:
	// an archived case refuses every write until it is restored, so on an
	// archived case the entry restores, and otherwise it reopens.
	const restore = archiveStateEntries(acts)
	const gestures = gestureEntries(state).filter(
		(entry) => restore.length === 0 || entry.id !== 'reopen',
	)
	const acting = [
		...gestures,
		...endingEntries(acts),
		...stateEntries(acts),
		...restore,
	].sort((a, b) => rank(a) - rank(b))

	return [
		...transitionEntries(transitions),
		...withheldEntries(withheld),
		...alwaysAvailableEntries(acts, objectActions),
		...acting,
		...remedyEntries(acts),
	]
}

/**
 * The remedies the case type declares against its decisions, last in the
 * menu as board DqNextStep draws "Bezwaar registreren".
 *
 * The server answers whether each is open now (a decision was made known)
 * and says why not; the label and description are the case type's own, so
 * nothing here names a procedure.
 *
 * @param {object|null} acts The `/acts` answer.
 * @return {Array<object>} The entries.
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-from-the-case-page-req-rml-003
 */
function remedyEntries(acts) {
	const declared = Array.isArray(acts?.remedies) ? acts.remedies : []

	return declared
		.filter((remedy) => String(remedy?.id ?? '').trim() !== '')
		.map((remedy) => ({
			kind: 'remedy',
			id: String(remedy.id).trim(),
			label: String(remedy.label ?? remedy.id).trim(),
			explainer: String(remedy.description ?? '').trim(),
			disabled: remedy.available === false,
			reason:
				remedy.available === false ? String(remedy.reason ?? '').trim() : '',
		}))
}

/**
 * The acts the case type allows in EVERY phase, marked as such.
 *
 * Second in the list, straight after the phase's own moves, because that is
 * the reading order a handler expects: what this phase is asking of me, then
 * what I can always do. The ending acts stay last.
 *
 * 🔴 THEY ARE NOT PHASES. An always-available act never enters the phase
 * strip, the progress figure or a term, and it is kept out of all three by
 * being its own declared list on the case type rather than a status. `kind`
 * is what a surface reads to mark it, and nothing downstream treats it as a
 * transition.
 *
 * 🔑 AN ACT MAY NAME A DECLARED ACTION. Then OpenRegister decides it: the
 * entry copies `available` and `reason` from OpenRegister's action list, and
 * the menu posts it to OpenRegister's action route. An action the list does
 * not carry is one this reader may not run, so it is shown disabled with that
 * sentence rather than dropped. Without the list (the read failed) it is
 * disabled too: a button whose verdict nobody gave would fail when pressed.
 *
 * @param {object|null} acts The `/acts` answer.
 * @param {Array<object>|null} [objectActions] OpenRegister's action list for the case.
 * @return {Array<object>} The entries.
 * @spec openspec/specs/process-step-configuration/spec.md
 */
function alwaysAvailableEntries(acts, objectActions = null) {
	const declared = Array.isArray(acts?.alwaysAvailable) ? acts.alwaysAvailable : []

	return declared
		.filter((act) => String(act?.id ?? '').trim() !== '')
		.map((act) => {
			const entry = {
				kind: 'always',
				id: String(act.id).trim(),
				label: String(act.label ?? act.id).trim(),
				explainer: String(act.description ?? '').trim(),
				icon: String(act.icon ?? '').trim(),
				// Shown and disabled with the guard's own sentence, never hidden:
				// an act that vanishes tells the reader the system cannot do it,
				// where one shown with its reason tells them who to ask.
				disabled: act.available === false,
				reason: String(act.reason ?? '').trim(),
			}
			const action = String(act.action ?? '').trim()

			return action === ''
				? entry
				: withActionVerdict(entry, action, objectActions)
		})
}

/**
 * The sentence for a declared action OpenRegister does not offer this reader.
 *
 * @type {string}
 */
export const ACTION_NOT_OFFERED_REASON = 'You may not do this on this case.'

/**
 * The sentence for a declared action whose verdict could not be read.
 *
 * @type {string}
 */
export const ACTION_UNREAD_REASON = 'Could not check whether you may do this now.'

/**
 * An always-available entry that runs a declared action, with OpenRegister's verdict.
 *
 * A refusal by dossiq's own role check stands: it is the stricter answer.
 *
 * @param {object} entry The entry as the case type declares it.
 * @param {string} action The declared action key.
 * @param {Array<object>|null} objectActions OpenRegister's action list, null when unread.
 * @return {object} The entry.
 * @spec openspec/specs/process-step-configuration/spec.md
 */
function withActionVerdict(entry, action, objectActions) {
	const offered = Array.isArray(objectActions)
		? objectActions.find((row) => String(row?.key ?? '') === action)
		: undefined
	const verdict = offeredVerdict(offered, Array.isArray(objectActions))

	return {
		...entry,
		action,
		...offeredTexts(entry, offered),
		inputs: offered?.inputs ?? null,
		disabled: entry.disabled || verdict.disabled,
		reason: entry.disabled ? entry.reason : verdict.reason,
	}
}

/**
 * The label and explainer OpenRegister's row fills in where the entry has none of its own.
 *
 * @param {object} entry The entry as the case type declares it.
 * @param {object|undefined} offered The action's row in the list.
 * @return {{label: string, explainer: string}} The label and the explainer.
 */
function offeredTexts(entry, offered) {
	const label = entry.label === entry.id ? offeredText(offered?.label) : ''
	const explainer = entry.explainer === '' ? offeredText(offered?.description) : ''
	return {
		label: label || entry.label,
		explainer: explainer || entry.explainer,
	}
}

/**
 * An OpenRegister text as a string, the empty string when it has none.
 *
 * @param {unknown} value The label or description of the action's row.
 * @return {string} The text.
 */
function offeredText(value) {
	return value ? String(value) : ''
}

/**
 * Whether OpenRegister offers the action now, and why not.
 *
 * @param {object|undefined} offered The action's row in the list.
 * @param {boolean} read Whether the list was read at all.
 * @return {{disabled: boolean, reason: string}} The verdict.
 */
function offeredVerdict(offered, read) {
	if (read === false) {
		return { disabled: true, reason: ACTION_UNREAD_REASON }
	}
	if (offered === undefined) {
		return { disabled: true, reason: ACTION_NOT_OFFERED_REASON }
	}
	if (offered.available === false) {
		return { disabled: true, reason: String(offered.reason ?? '').trim() }
	}

	return { disabled: false, reason: '' }
}

/**
 * Whether the menu needs OpenRegister's action list: some always-available act names an action.
 *
 * @param {object|null} acts The `/acts` answer.
 * @return {boolean} True when one does.
 * @spec openspec/specs/process-step-configuration/spec.md
 */
export function namesDeclaredActions(acts) {
	const declared = Array.isArray(acts?.alwaysAvailable) ? acts.alwaysAvailable : []

	return declared.some((act) => String(act?.action ?? '').trim() !== '')
}

/**
 * Which extra input an act asks for before it can be posted.
 *
 * Read off the act rather than off a form, so the dialog cannot ask for a
 * result on an act that does not take one, and cannot skip the wake date on a
 * hold, which the server refuses.
 *
 * @param {object} entry One menu entry.
 * @return {{reason: boolean, result: boolean, until: boolean, days: boolean}} What to ask for.
 * @spec openspec/specs/case-management/spec.md
 */
export function inputsFor(entry) {
	return String(entry?.action ?? '') !== ''
		? declaredInputs(entry)
		: builtInInputs(entry)
}

/**
 * A declared action asks what its own inputs schema names, and of those this
 * dialog knows the reason and the until fields.
 *
 * @param {object} entry The menu entry.
 * @return {{reason: boolean, result: boolean, until: boolean, days: boolean}} The inputs.
 */
function declaredInputs(entry) {
	const named = entry?.inputs?.properties ?? {}
	return {
		reason: named.reason !== undefined,
		result: false,
		until: named.until !== undefined,
		days: false,
	}
}

/**
 * The inputs of one of dossiq's own acts.
 *
 * @param {object} entry The menu entry.
 * @return {{reason: boolean, result: boolean, until: boolean, days: boolean}} The inputs.
 */
function builtInInputs(entry) {
	const id = String(entry?.id ?? '')
	return {
		// Promote is the one act with nothing to justify: it starts a term
		// rather than changing one, and asking for a reason would be a field
		// nobody can fill in honestly.
		reason: id !== 'promote',
		result: asksResult(entry, id),
		until: id === 'hold',
		days: id === 'suspend',
	}
}

/**
 * Whether an act asks for the case's result: finishing, aborting, and a
 * transition into a closing status when the case type has results to pick
 * from. Without this the close was refused with "pick a result" by a form
 * that offered nothing to pick.
 *
 * @param {object} entry The menu entry.
 * @param {string} id The entry's id.
 * @return {boolean} True when it asks.
 */
function asksResult(entry, id) {
	return id === 'finish' || id === 'abort' || closesWithResults(entry)
}

/**
 * Whether an entry is a transition that closes the case and has results.
 *
 * @param {object} entry The menu entry.
 * @return {boolean} True for such a transition.
 */
function closesWithResults(entry) {
	return (
		entry?.kind === 'transition'
		&& entry?.closesCase === true
		&& Array.isArray(entry?.resultTypes)
		&& entry.resultTypes.length > 0
	)
}

/**
 * The endpoint one menu entry posts to.
 *
 * @param {object} entry One menu entry.
 * @return {string} The path after `/api/case/{id}/`, empty for a transition
 *   and for a declared action (those post to OpenRegister's action route).
 * @spec openspec/specs/case-management/spec.md
 */
export function endpointFor(entry) {
	return postsToOwnEndpoint(entry) ? String(entry.id ?? '') : ''
}

/**
 * Whether an entry posts to dossiq's own act endpoint: not a transition and
 * not a declared action.
 *
 * @param {object|null} entry The menu entry.
 * @return {boolean} True when it does.
 */
function postsToOwnEndpoint(entry) {
	return (
		Boolean(entry)
		&& entry.kind !== 'transition'
		&& String(entry.action ?? '') === ''
	)
}

/**
 * The body of a declared action's run: OpenRegister reads the inputs as one object.
 *
 * @param {object} sent The fields the act asks.
 * @return {{inputs: object}} The request body.
 * @spec openspec/specs/process-step-configuration/spec.md
 */
export function declaredActionBody(sent) {
	const inputs = {}
	for (const field of ['reason', 'until']) {
		if (sent?.[field]) {
			inputs[field] = sent[field]
		}
	}

	return { inputs }
}
