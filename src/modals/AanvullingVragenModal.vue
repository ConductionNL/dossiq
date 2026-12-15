<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnDialog
		v-if="isOpen"
		width="form"
		:name="t('dossiq', 'Ask for missing information')"
		:kicker="kicker"
		size="normal"
		data-testid="aanvulling-vragen-modal"
		@close="$emit('close')">
		<div class="aanvulling-vragen">
			<fieldset
				class="aanvulling-vragen__items"
				data-testid="aanvulling-vragen-items">
				<legend class="aanvulling-vragen__label">
					{{ t('dossiq', 'What is missing') }}
				</legend>
				<ul v-if="form.items.length > 0" class="aanvulling-vragen__list">
					<li
						v-for="(item, index) in form.items"
						:key="index + ':' + item"
						class="aanvulling-vragen__item"
						data-testid="aanvulling-vragen-item">
						<span class="aanvulling-vragen__item-text">{{ item }}</span>
						<NcButton
							variant="tertiary"
							:aria-label="t('dossiq', 'Remove {item}', { item })"
							data-testid="aanvulling-vragen-item-remove"
							@click="removeItem(index)">
							&minus;
						</NcButton>
					</li>
				</ul>
				<div class="aanvulling-vragen__add">
					<NcTextField
						:modelValue="form.newItem"
						:label="t('dossiq', 'Another item')"
						:labelOutside="true"
						:placeholder="t('dossiq', 'Another item')"
						:error="refusal === 'items'"
						data-testid="aanvulling-vragen-item-new"
						@update:modelValue="(v) => (form.newItem = v)"
						@keydown.enter.prevent="addItem" />
					<NcButton
						:disabled="form.newItem.trim() === ''"
						data-testid="aanvulling-vragen-item-add"
						@click="addItem">
						{{ t('dossiq', 'Add') }}
					</NcButton>
				</div>
				<p class="aanvulling-vragen__hint">
					{{
						t(
							'dossiq',
							'At least one item. The applicant sees this list as written.',
						)
					}}
				</p>
			</fieldset>
			<div class="aanvulling-vragen__row">
				<div class="aanvulling-vragen__cell">
					<NcSelect
						v-if="recipientOptions.length > 0"
						:modelValue="selectedRecipient"
						:options="recipientOptions"
						label="label"
						:clearable="false"
						:inputLabel="t('dossiq', 'Recipient')"
						:error="refusal === 'recipient'"
						data-testid="aanvulling-vragen-recipient"
						@update:modelValue="chooseRecipient" />
					<NcTextField
						v-else
						:modelValue="form.recipient"
						:label="t('dossiq', 'Recipient (email address)')"
						:error="refusal === 'recipient'"
						type="email"
						data-testid="aanvulling-vragen-recipient"
						@update:modelValue="(v) => (form.recipient = v)" />
					<p
						v-if="recipientHint !== ''"
						class="aanvulling-vragen__hint"
						data-testid="aanvulling-vragen-recipient-hint">
						{{ recipientHint }}
					</p>
				</div>
				<div class="aanvulling-vragen__cell">
					<NcSelect
						:modelValue="selectedTerm"
						:options="termOptions"
						label="label"
						:clearable="false"
						:inputLabel="t('dossiq', 'Term for the applicant')"
						:error="refusal === 'durationDays'"
						data-testid="aanvulling-vragen-days"
						@update:modelValue="chooseTerm" />
					<p
						v-if="durationHelp !== ''"
						class="aanvulling-vragen__hint"
						data-testid="aanvulling-vragen-days-hint">
						{{ durationHelp }}
					</p>
				</div>
				<div class="aanvulling-vragen__cell">
					<NcSelect
						:modelValue="selectedReason"
						:options="pauseReasons"
						label="name"
						:disabled="pauseReasons.length === 0"
						:placeholder="
							pauseReasons.length === 0
								? t('dossiq', 'This case type names no reasons')
								: ''
						"
						:inputLabel="t('dossiq', 'Reason for suspension')"
						data-testid="aanvulling-vragen-reason"
						@update:modelValue="chooseReason" />
				</div>
			</div>
			<NcTextArea
				:modelValue="form.rationale"
				:label="t('dossiq', 'Motivation')"
				:helperText="
					t('dossiq', 'Goes into the letter and into the case history.')
				"
				:error="refusal === 'rationale'"
				rows="3"
				data-testid="aanvulling-vragen-rationale"
				@update:modelValue="(v) => (form.rationale = v)" />
			<NcNoteCard
				type="info"
				:heading="t('dossiq', 'What the applicant receives')"
				data-testid="aanvulling-vragen-notice">
				<p>
					{{
						t(
							'dossiq',
							'The summary and the list of missing items go to the applicant. The term is suspended once the letter has gone out.',
						)
					}}
				</p>
				<p>
					{{
						t(
							'dossiq',
							'The term runs again once the items are in or the term for the applicant lapses.',
						)
					}}
				</p>
			</NcNoteCard>
			<div v-if="error" role="alert">
				<NcNoteCard
					type="error"
					:heading="refusedByServer ? t('dossiq', 'Not sent') : ''"
					data-testid="aanvulling-vragen-error">
					{{ error }}
				</NcNoteCard>
			</div>
			<div class="aanvulling-vragen__actions">
				<NcButton @click="$emit('close')">
					{{ t('dossiq', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="sending"
					data-testid="aanvulling-vragen-send"
					@click="send">
					{{
						sending
							? t('dossiq', 'Sending…')
							: t('dossiq', 'Send and suspend the term')
					}}
				</NcButton>
			</div>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcNoteCard,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import { caseDialogResolved } from '../mixins/caseDialog.js'
import { openableDialog } from '../mixins/openable.js'
import { fetchCaseParties } from '../services/caseParties.js'
import { fetchCaseSummary } from '../services/caseSummary.js'
import { requestInformation } from '../services/caseTermsApi.js'
import { partyIdentifier } from '../services/documentCorrespondents.js'
import { formatDuration } from '../utils/durationHelpers.js'

/** The term the applicant gets when nothing else is said, the endpoint's own default. */
const DEFAULT_DAYS = 14

/** The weeks offered when the case type declares no suspension limit. */
const UNBOUNDED_WEEKS = [1, 2, 3, 4, 6, 8]

/** The roles that make a party the applicant, first in the recipient list. */
const APPLICANT_ROLES = ['initiator', 'aanvrager', 'applicant', 'requester']

/**
 * The items that say something, trimmed: from a list, or from text one per line.
 *
 * @param {Array<string>|string} value The items.
 * @return {Array<string>} One entry per non-empty item.
 */
export function missingItemsOf(value) {
	const lines = Array.isArray(value) ? value : String(value || '').split('\n')
	return lines
		.map((line) => String(line ?? '').trim())
		.filter((line) => line !== '')
}

/**
 * The longest suspension a case type declares, 0 when it declares none.
 *
 * @param {object|null} caseType The case type object.
 * @return {number} The maximum in days.
 */
export function maxSuspensionDaysOf(caseType) {
	const days = Number.parseInt(caseType?.maxSuspensionDays ?? 0, 10)
	return Number.isFinite(days) && days > 0 ? days : 0
}

/**
 * The sentence a refused request answers with: the server's own words.
 *
 * @param {object} body The response body.
 * @return {string} The sentence, or a general one when the body names none.
 */
export function refusalSentenceOf(body) {
	const sentence = String(body?.message || body?.error || '').trim()
	return sentence !== '' ? sentence : t('dossiq', 'The request could not be made.')
}

/**
 * A term in days as the handler reads it: whole weeks as weeks, else days.
 *
 * @param {number} days The term in days.
 * @return {string} The words.
 */
export function termLabelOf(days) {
	if (days > 0 && days % 7 === 0) {
		return n('dossiq', '%n week', '%n weeks', days / 7)
	}
	return n('dossiq', '%n day', '%n days', days)
}

/**
 * The terms the handler can pick: whole weeks up to the case type's limit, the
 * limit itself when it is not a whole week, and the term already chosen.
 *
 * @param {number} maxDays The case type's limit, 0 for none.
 * @param {number} current The term chosen now, in days.
 * @return {Array<{id: number, label: string}>} The options, shortest first.
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-declared-suspension-and-extension-lengths-are-enforced-req-term-066
 */
export function termOptionsOf(maxDays, current) {
	let days = UNBOUNDED_WEEKS.map((weeks) => weeks * 7)
	if (maxDays > 0) {
		days = []
		for (let weeks = 1; weeks * 7 <= maxDays; weeks++) {
			days.push(weeks * 7)
		}
		days.push(maxDays)
	}
	if (
		Number.isInteger(current)
		&& current > 0
		&& (maxDays === 0 || current <= maxDays)
	) {
		days.push(current)
	}
	return [...new Set(days)]
		.sort((x, y) => x - y)
		.map((value) => ({ id: value, label: termLabelOf(value) }))
}

/**
 * The recipients the case offers: each party once, the applicant first, with
 * its role in the label the way the board writes it ('J. Peters, aanvrager').
 *
 * @param {object|null} listing The parties listing, or null when it failed.
 * @return {Array<{id: string, label: string, email: string, applicant: boolean}>} The options.
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
 */
export function recipientOptionsOf(listing) {
	const rows = Array.isArray(listing?.results) ? listing.results : []
	const options = []
	for (const row of rows) {
		const id = partyIdentifier(row)
		if (id !== '' && !options.some((option) => option.id === id)) {
			options.push(recipientOptionOf(row, id))
		}
	}
	return options.sort((x, y) => Number(y.applicant) - Number(x.applicant))
}

/**
 * One recipient option: the party's name with its role, its address, and whether it is the applicant.
 *
 * @param {object} row The party link.
 * @param {string} id The party's identifier.
 * @return {{id: string, label: string, email: string, applicant: boolean}} The option.
 */
function recipientOptionOf(row, id) {
	const name = String(row.displayName || row.contactUid || id).trim()
	const role = String(row.roleLabel || row.role || '')
		.trim()
		.toLowerCase()
	return {
		id,
		label: role === '' ? name : `${name}, ${role}`,
		email: String(row.email || '').trim(),
		applicant: row.primaryParty === true || APPLICANT_ROLES.includes(role),
	}
}

/**
 * The handler asks the applicant for what is missing, from the case page.
 *
 * Asking and suspending the term are ONE act on the server (Awb 4:5): the
 * letter goes out, the statutory term is suspended and the
 * `aanvullingsverzoek` record is written, or none of it happens. This form
 * only collects the ask and shows what came back. A refusal (no running term,
 * a request already open, a letter that did not go out, no reachable channel)
 * is the server's own sentence, and the form reports no success of its own: on
 * a sent request it emits `sent` and closes, and the case page shows the
 * suspended term.
 *
 * Drawn as board DqRequestAdditionalInfo: the missing items one row each with
 * a remove button and a field to add another, the recipient picked from the
 * case's parties, the term in weeks within what the case type allows, the
 * reason for suspension, and the motivation.
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
 */
export default {
	name: 'AanvullingVragenModal',
	components: {
		NcButton,
		CnDialog,
		NcNoteCard,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	mixins: [caseDialogResolved, openableDialog],

	emits: ['close', 'sent'],

	data() {
		return {
			form: {
				items: [],
				newItem: '',
				recipient: '',
				party: '',
				durationDays: String(DEFAULT_DAYS),
				pauseReason: '',
				rationale: '',
			},

			pauseReasons: [],
			recipientOptions: [],
			maxDays: 0,
			caseTitle: '',
			caseTerm: '',
			suspended: false,
			sending: false,
			refusal: '',
			error: '',
			refusedByServer: false,
		}
	},

	computed: {
		/**
		 * The line above the title: the case, and that its term runs (board DqRequestAdditionalInfo).
		 *
		 * @return {string}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		kicker() {
			if (this.caseTitle === '') {
				return ''
			}
			if (this.suspended === true) {
				return t('dossiq', '{case} · term suspended', {
					case: this.caseTitle,
				})
			}
			if (this.caseTerm !== '') {
				return t('dossiq', '{case} · term running, {term}', {
					case: this.caseTitle,
					term: this.caseTerm,
				})
			}
			return t('dossiq', '{case} · term running', { case: this.caseTitle })
		},

		/**
		 * The term field's help, naming the case type's limit when it has one (board DqRequestAdditionalInfo).
		 *
		 * @return {string}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		durationHelp() {
			if (this.maxDays > 0) {
				return t(
					'dossiq',
					'This case type allows a suspension of at most {max}.',
					{ max: termLabelOf(this.maxDays) },
				)
			}
			return ''
		},

		/**
		 * The terms on offer.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		termOptions() {
			return termOptionsOf(
				this.maxDays,
				Number.parseInt(this.form.durationDays, 10),
			)
		},

		/**
		 * The term picked, as its option.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		selectedTerm() {
			const days = Number.parseInt(this.form.durationDays, 10)
			return this.termOptions.find((option) => option.id === days) || null
		},

		/**
		 * The recipient picked, as its option.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		selectedRecipient() {
			return (
				this.recipientOptions.find((option) => option.id === this.form.party)
				|| null
			)
		},

		/**
		 * How the request reaches the recipient picked.
		 *
		 * @return {string}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		recipientHint() {
			const option = this.selectedRecipient
			if (option === null) {
				return ''
			}
			return option.email !== ''
				? t('dossiq', 'By email to {email}.', { email: option.email })
				: t(
						'dossiq',
						'No email address on record; the server says whether it can go by letter.',
					)
		},

		/**
		 * The pause reason picked, as its option.
		 *
		 * @return {object|null}
		 */
		selectedReason() {
			return (
				this.pauseReasons.find(
					(reason) => reason.key === this.form.pauseReason,
				) || null
			)
		},
	},

	watch: {
		isOpen: {
			immediate: true,
			/**
			 * Read the case, its parties, the pause reasons and the suspension limit when the dialog opens.
			 *
			 * @param {boolean} opened Whether the dialog is showing.
			 * @return {void}
			 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
			 */
			handler(opened) {
				if (opened === true) {
					this.loadCaseTypeLimits()
					this.loadRecipients()
				}
			},
		},
	},

	methods: {
		t,

		/**
		 * Read what the case type allows: its pause reasons and its longest suspension.
		 *
		 * A read that fails leaves the form usable: the server checks the
		 * limit and the reason itself and refuses with its own sentence.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-declared-suspension-and-extension-lengths-are-enforced-req-term-066
		 */
		async loadCaseTypeLimits() {
			if (this.resolvedCaseId === '') {
				return
			}
			let caseTypeId = ''
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/dossiq/api/case/${encodeURIComponent(this.resolvedCaseId)}/lifecycle`,
					),
				)
				this.pauseReasons = Array.isArray(data?.pauseReasons)
					? data.pauseReasons
					: []
				this.suspended = data?.suspended === true
				caseTypeId = String(data?.caseType || '')
			} catch {
				this.pauseReasons = []
			}
			if (caseTypeId === '') {
				return
			}
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/openregister/api/objects/dossiq/caseType/${encodeURIComponent(caseTypeId)}`,
					),
				)
				this.maxDays = maxSuspensionDaysOf(data)
				this.caseTerm = data?.processingDeadline
					? formatDuration(String(data.processingDeadline))
					: ''
			} catch {
				this.maxDays = 0
			}
		},

		/**
		 * Read the case's title and its parties, and pick the applicant.
		 *
		 * A case with no parties, or parties that could not be read, keeps the
		 * free address field, so the ask can still be made.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		async loadRecipients() {
			if (this.resolvedCaseId === '') {
				return
			}
			const [kase, listing] = await Promise.all([
				fetchCaseSummary(this.resolvedCaseId),
				fetchCaseParties(this.resolvedCaseId),
			])
			this.caseTitle = String(kase?.title ?? '').trim()
			this.recipientOptions = recipientOptionsOf(listing)
			if (this.form.party === '' && this.recipientOptions.length > 0) {
				this.chooseRecipient(this.recipientOptions[0])
			}
		},

		/**
		 * Take a recipient: its party, and its address when it has one.
		 *
		 * @param {object|null} option The option picked.
		 * @return {void}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		chooseRecipient(option) {
			this.form.party = String(option?.id || '')
			this.form.recipient = String(option?.email || '')
		},

		/**
		 * Take a term.
		 *
		 * @param {object|null} option The option picked.
		 * @return {void}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		chooseTerm(option) {
			if (Number.isInteger(option?.id)) {
				this.form.durationDays = String(option.id)
			}
		},

		/**
		 * Add the typed item to the list.
		 *
		 * @return {void}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		addItem() {
			const item = String(this.form.newItem || '').trim()
			if (item === '') {
				return
			}
			this.form.items.push(item)
			this.form.newItem = ''
		},

		/**
		 * Remove one item from the list.
		 *
		 * @param {number} index The item's place.
		 * @return {void}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		removeItem(index) {
			this.form.items.splice(index, 1)
		},

		/**
		 * Take a pause reason, and its default term when the handler has not changed the term.
		 *
		 * @param {object|null} reason The option picked.
		 * @return {void}
		 */
		chooseReason(reason) {
			this.form.pauseReason = String(reason?.key || '')
			if (
				Number.isInteger(reason?.defaultDays)
				&& this.form.durationDays === String(DEFAULT_DAYS)
			) {
				this.form.durationDays = String(reason.defaultDays)
			}
		},

		/**
		 * The request as the endpoint takes it. A typed item not yet added still counts.
		 *
		 * @return {object} The payload.
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		payload() {
			const request = {
				items: missingItemsOf([...this.form.items, this.form.newItem]),
				recipient: this.form.recipient.trim() || this.form.party,
				durationDays: Number.parseInt(this.form.durationDays, 10),
				pauseReason: this.form.pauseReason,
				rationale: this.form.rationale.trim(),
			}
			if (this.form.party !== '') {
				request.party = this.form.party
			}
			return request
		},

		/**
		 * What stops the form being sent, before it is sent.
		 *
		 * @param {object} payload The request.
		 * @return {{field: string, sentence: string}|null} The field and sentence, or null.
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		formRefusal(payload) {
			if (payload.items.length === 0) {
				return {
					field: 'items',
					sentence: t(
						'dossiq',
						'Name at least one thing the applicant has to send.',
					),
				}
			}
			if (payload.recipient === '') {
				return {
					field: 'recipient',
					sentence: t('dossiq', 'Name who the request goes to.'),
				}
			}
			if (
				Number.isInteger(payload.durationDays) === false
				|| payload.durationDays < 1
			) {
				return {
					field: 'durationDays',
					sentence: t(
						'dossiq',
						'Give the applicant a term of at least one day.',
					),
				}
			}
			if (this.maxDays > 0 && payload.durationDays > this.maxDays) {
				return {
					field: 'durationDays',
					sentence: t(
						'dossiq',
						'This case type allows a suspension of at most {max}.',
						{ max: termLabelOf(this.maxDays) },
					),
				}
			}
			if (payload.rationale === '') {
				return {
					field: 'rationale',
					sentence: t('dossiq', 'Say why the information is needed.'),
				}
			}
			return null
		},

		/**
		 * Send the request; show the server's sentence when it is refused.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
		 */
		async send() {
			const payload = this.payload()
			const refused = this.formRefusal(payload)
			this.refusal = refused?.field || ''
			this.error = refused?.sentence || ''
			this.refusedByServer = false
			if (refused !== null) {
				return
			}

			this.sending = true
			const answer = await requestInformation(this.resolvedCaseId, payload)
			this.sending = false

			if (answer.ok !== true) {
				this.error = refusalSentenceOf(answer.body)
				this.refusedByServer = true
				return
			}
			this.$emit('sent', answer.body)
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.aanvulling-vragen {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-bottom: calc(var(--default-grid-baseline) * 2);
}

.aanvulling-vragen__items {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	border: none;
}

.aanvulling-vragen__label {
	font-weight: bold;
	padding: 0;
	margin-bottom: var(--default-grid-baseline);
}

.aanvulling-vragen__list {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: 0;
	padding: 0;
	list-style: none;
}

.aanvulling-vragen__item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 2);
	padding: 0 0 0 calc(var(--default-grid-baseline) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.aanvulling-vragen__item-text {
	overflow-wrap: anywhere;
}

.aanvulling-vragen__add {
	display: flex;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 2);
}

.aanvulling-vragen__row {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
	gap: calc(var(--default-grid-baseline) * 3);
}

.aanvulling-vragen__cell {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.aanvulling-vragen__cell :deep(.v-select.select) {
	min-width: 0;
	width: 100%;
}

.aanvulling-vragen__hint {
	margin: var(--default-grid-baseline) 0 0;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 0.85em);
}

.aanvulling-vragen__actions {
	display: flex;
	gap: calc(var(--default-grid-baseline) * 2);
	justify-content: flex-end;
}
</style>
