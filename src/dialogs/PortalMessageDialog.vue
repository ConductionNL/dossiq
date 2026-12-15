<template>
	<CnDialog
		v-if="isOpen"
		width="form"
		:name="t('dossiq', 'Message the applicant')"
		size="normal"
		data-testid="portal-message-dialog"
		@close="$emit('close')">
		<div class="portal-message">
			<p class="portal-message__intro">
				{{
					t(
						'dossiq',
						'The applicant reads this in their portal inbox and on the case page.',
					)
				}}
			</p>
			<NcTextField
				:modelValue="form.subject"
				:label="t('dossiq', 'Subject')"
				data-testid="portal-message-subject"
				@update:modelValue="(v) => (form.subject = v)" />
			<NcTextArea
				:modelValue="form.content"
				:label="t('dossiq', 'Message')"
				:error="error !== '' && form.content.trim() === ''"
				rows="8"
				data-testid="portal-message-content"
				@update:modelValue="(v) => (form.content = v)" />
			<div class="portal-message__files">
				<label
					for="portal-message-files"
					class="portal-message__files-label">
					{{ t('dossiq', 'Attachments') }}
				</label>
				<input
					id="portal-message-files"
					type="file"
					multiple
					:accept="acceptedTypes"
					data-testid="portal-message-files"
					@change="pickFiles" />
			</div>
			<div v-if="error" role="alert">
				<NcNoteCard type="error">
					{{ error }}
				</NcNoteCard>
			</div>
			<div class="portal-message__actions">
				<NcButton
					variant="primary"
					:disabled="sending"
					data-testid="portal-message-send"
					@click="send">
					{{ sending ? t('dossiq', 'Sending…') : t('dossiq', 'Send') }}
				</NcButton>
				<NcButton @click="$emit('close')">
					{{ t('dossiq', 'Cancel') }}
				</NcButton>
			</div>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard, NcTextArea, NcTextField } from '@nextcloud/vue'
import { caseDialogResolved } from '../mixins/caseDialog.js'
import { openableDialog } from '../mixins/openable.js'
import { logContactMoment } from '../services/pipelinqCaseApi.js'
import { serverSentence } from '../utils/serverSentence.js'

/**
 * The handler writes to the applicant of a case, in the portal.
 *
 * 🔴 `recipientRef` IS THE CASE'S `portalSubject`, NEVER A USER ID. The
 * resident's inbox is scoped on `recipientRef`, so a message carrying the
 * handler's uid there reaches nobody, and one carrying another resident's
 * reference reaches the wrong person. The value is read off the case the
 * moment the dialog opens, and a case without one sends nothing.
 *
 * The message is a `portaalBericht` written straight into OpenRegister:
 * `PortalMessageTimelineListener` puts it on the case timeline as a public
 * entry, and portaliq shows it in the inbox. Opened from the timeline's Reply
 * on a resident's message, it emits `sent` so the timeline closes that
 * message's follow-up; a refusal keeps the dialog open with the reason.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
/**
 * The file kinds a handler may attach: the same list a resident may send back
 * (lib/Portal/PortalConversation.php ATTACHMENTS_FIELD).
 *
 * @type {Array<string>}
 */
const ACCEPTED_TYPES = ['.pdf', '.jpg', '.jpeg', '.png', '.doc', '.docx', '.odt']

/**
 * The portal account a case's messages go to.
 *
 * @param {object|null} kase The case.
 * @return {string} The portal subject, or ''.
 */
function portalRecipient(kase) {
	return String(kase?.portalSubject || '')
}

/**
 * The sender fields for the current user.
 *
 * @param {object|null} user The current user.
 * @return {{senderRef: string, senderType: string, senderName: string}} The sender.
 */
function senderOf(user) {
	return {
		senderRef: user?.uid || '',
		senderType: 'medewerker',
		senderName: user?.displayName || user?.uid || '',
	}
}

export default {
	name: 'PortalMessageDialog',
	components: {
		NcButton,
		CnDialog,
		NcNoteCard,
		NcTextArea,
		NcTextField,
	},

	mixins: [caseDialogResolved, openableDialog],

	props: {
		/** The subject of the message being answered, or '' for a new message. */
		subject: { type: String, default: '' },
		/** A reply already written elsewhere (the case's conversation thread), to start the message with. */
		text: { type: String, default: '' },
		/** Also log the message as an outgoing contact moment on the case (the conversation's reply switch). */
		logContactMoment: { type: Boolean, default: false },
	},

	emits: ['close', 'sent'],
	data() {
		return {
			form: {
				subject: this.subject ? `Re: ${this.subject}` : '',
				content: this.text,
			},

			files: [],

			kase: null,
			caseLoading: null,
			sending: false,
			error: '',
		}
	},

	computed: {
		/**
		 * The file kinds a message may carry: the ones the resident may send
		 * back (PortalConversation::ATTACHMENTS_FIELD), so both directions agree.
		 *
		 * @return {string} The accept attribute.
		 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/specs/portal-contribution/spec.md
		 */
		acceptedTypes() {
			return ACCEPTED_TYPES.join(',')
		},
	},

	watch: {
		isOpen: {
			immediate: true,
			/**
			 * Read the case the moment the dialog opens.
			 *
			 * @param {boolean} opened Whether the dialog is showing.
			 * @return {void}
			 * @spec openspec/specs/portal-contribution/spec.md
			 */
			handler(opened) {
				if (opened === true) {
					this.caseLoading = this.loadCase()
				}
			},
		},
	},

	methods: {
		t,

		/**
		 * Keep the files the handler picked.
		 *
		 * @param {Event} event The input's change event.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/specs/portal-contribution/spec.md
		 */
		pickFiles(event) {
			this.files = Array.from(event?.target?.files || [])
		},

		/**
		 * Put the picked files in the message's own folder, where portaliq
		 * serves a message's attachments from (`_files`, design D-2 of
		 * communication-portal-conversation-on-the-case).
		 *
		 * @param {string} messageId The message just written.
		 * @return {Promise<boolean>} Whether every file was added.
		 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/specs/portal-contribution/spec.md
		 */
		async uploadAttachments(messageId) {
			const files = Array.isArray(this.files) ? this.files : []
			if (files.length === 0) {
				return true
			}
			if (messageId === '') {
				return false
			}
			const body = new FormData()
			for (const file of files) {
				body.append('files[]', file)
			}
			try {
				await axios.post(
					generateUrl(
						`/apps/openregister/api/objects/dossiq/portaalBericht/${encodeURIComponent(messageId)}/files-multipart`,
					),
					body,
				)
				return true
			} catch {
				return false
			}
		},

		/**
		 * Read the case: its portal subject and its reference.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		async loadCase() {
			if (this.resolvedCaseId === '') {
				return
			}
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/openregister/api/objects/dossiq/case/${encodeURIComponent(this.resolvedCaseId)}`,
					),
				)
				this.kase = data || null
			} catch {
				this.kase = null
			}
		},

		/**
		 * Log a sent message as an outgoing contact moment on the case,
		 * visible to the applicant, through the case's own contact route.
		 *
		 * @param {object} message The message as it was sent.
		 * @return {Promise<boolean>} Whether it was logged.
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		async logAsContactMoment(message) {
			try {
				await logContactMoment(this.resolvedCaseId, {
					notificationChannel: 'webformulier',
					direction: 'outbound',
					startTime: message.sentAt,
					summary: message.content,
					visibleToApplicant: true,
				})
				return true
			} catch {
				return false
			}
		},

		/**
		 * Write the message to the applicant's inbox.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		async send() {
			// The case is read when the dialog opens. A Send pressed before
			// that read returns must wait for it, not refuse the message as if
			// the case had no portal account.
			if (this.caseLoading !== null) {
				await this.caseLoading
			}
			this.error = this.sendRefusal()
			if (this.error !== '') {
				return
			}
			await this.sendPayload(this.messagePayload())
		},

		/**
		 * Send the message while showing that it is being sent.
		 *
		 * @param {object} payload The message.
		 * @return {Promise<void>}
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		async sendPayload(payload) {
			this.sending = true
			try {
				await this.postMessage(payload)
			} catch (failure) {
				this.error = serverSentence(
					failure,
					t(
						'dossiq',
						'The message could not be sent. Try again in a moment.',
					),
				)
			} finally {
				this.sending = false
			}
		},

		/**
		 * Why nothing is sent, or '' when the message can go.
		 *
		 * @return {string} The sentence.
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		sendRefusal() {
			if (this.form.content.trim() === '') {
				return t('dossiq', 'Write a message first.')
			}
			if (portalRecipient(this.kase) === '') {
				return t(
					'dossiq',
					'This case has no portal account to write to. Nothing was sent.',
				)
			}
			return ''
		},

		/**
		 * The inbox message the form describes, sent now by the current user.
		 *
		 * @return {object} The message.
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		messagePayload() {
			return {
				caseId: this.resolvedCaseId,
				caseReference: String(this.kase?.identifier || ''),
				recipientRef: portalRecipient(this.kase),
				...senderOf(getCurrentUser()),
				subject: this.form.subject.trim(),
				content: this.form.content.trim(),
				direction: 'handler_to_citizen',
				sentAt: new Date().toISOString(),
			}
		},

		/**
		 * Write the message, then follow it up.
		 *
		 * @param {object} payload The message.
		 * @return {Promise<void>}
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		async postMessage(payload) {
			const { data } = await axios.post(
				generateUrl('/apps/openregister/api/objects/dossiq/portaalBericht'),
				payload,
			)
			if (
				(await this.uploadAttachments(String(data?.id || data?.uuid || '')))
				=== false
			) {
				this.$emit('sent', data)
				this.error = t(
					'dossiq',
					'The message was sent, but its attachments could not be added.',
				)
				return
			}
			await this.afterSent(data, payload)
		},

		/**
		 * Tell the page a message was sent, log it when asked to, and close.
		 *
		 * @param {object} data What the write answered.
		 * @param {object} payload The message as it was sent.
		 * @return {Promise<void>}
		 * @spec openspec/specs/portal-contribution/spec.md
		 */
		async afterSent(data, payload) {
			this.$emit('sent', data)
			// A reply saved as a draft on this case is now sent (the conversation widget clears it).
			emit('cn:conversation:reply-sent', { objectId: this.resolvedCaseId })
			if (
				this.logContactMoment === true
				&& (await this.logAsContactMoment(payload)) === false
			) {
				this.error = t(
					'dossiq',
					'The message was sent, but it could not be logged as a contact moment.',
				)
				return
			}
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.portal-message {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.portal-message__intro {
	color: var(--color-text-maxcontrast);
}

.portal-message__files {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.portal-message__files-label {
	font-weight: bold;
}

.portal-message__actions {
	display: flex;
	gap: 8px;
	justify-content: flex-end;
}
</style>
