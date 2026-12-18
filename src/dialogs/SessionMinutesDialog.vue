<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Record the minutes of a session the case holds (board DqComplaints,
  "Verslag vastleggen" on the hearing card).

  Reads the case's sessions (`GET /api/cases/{caseId}/sessions`) and offers
  the ones without minutes, the latest first; the only one is chosen. The
  handler writes what was said and the dialog posts it
  (`POST /api/cases/{caseId}/sessions/{sessionId}/minutes`). The server
  closes the session as held and marks the case, so its "What now?"
  checklist ticks the step; a refusal stays in the dialog in the server's
  words.

  @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
-->
<template>
	<CnDialog
		width="form"
		:name="t('dossiq', 'Record minutes')"
		data-testid="session-minutes"
		@closing="$emit('close')">
		<div class="session-minutes">
			<p v-if="loading" data-testid="session-minutes-loading">
				{{ t('dossiq', 'Loading the sessions of this case …') }}
			</p>
			<p
				v-else-if="open.length === 0 && error === ''"
				data-testid="session-minutes-empty">
				{{ t('dossiq', 'This case holds no session without minutes.') }}
			</p>
			<template v-else-if="open.length > 0">
				<NcSelect
					v-if="open.length > 1"
					v-model="sessionId"
					data-testid="session-minutes-session"
					:inputLabel="t('dossiq', 'Session')"
					:options="sessionOptions"
					:reduce="(option) => option.id"
					label="label" />
				<p
					v-else
					class="session-minutes__session"
					data-testid="session-minutes-only">
					{{ sessionOptions[0].label }}
				</p>
				<NcTextArea
					:modelValue="summary"
					data-testid="session-minutes-summary"
					:label="t('dossiq', 'Minutes')"
					resize="vertical"
					@update:modelValue="(value) => (summary = value)" />
			</template>
			<p
				v-if="error"
				class="session-minutes__error"
				role="alert"
				data-testid="session-minutes-error">
				{{ error }}
			</p>
		</div>
		<template #actions>
			<NcButton data-testid="session-minutes-cancel" @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				data-testid="session-minutes-submit"
				:disabled="!canSave || saving"
				variant="primary"
				@click="save">
				<template #icon>
					<FileDocumentEditOutline :size="20" />
				</template>
				{{ saving ? t('dossiq', 'Saving …') : t('dossiq', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import FileDocumentEditOutline from 'vue-material-design-icons/FileDocumentEditOutline.vue'

/**
 * The URL of a case's sessions, or of one session's minutes.
 *
 * @param {string} caseId The case uuid.
 * @param {string} [sessionId] The session uuid.
 * @return {string}
 */
function sessionsUrl(caseId, sessionId = '') {
	const base = `/apps/dossiq/api/cases/${encodeURIComponent(caseId)}/sessions`
	return generateUrl(
		sessionId === '' ? base : `${base}/${encodeURIComponent(sessionId)}/minutes`,
	)
}

/**
 * The message a refused call carries, else the fallback.
 *
 * @param {Error} e The axios error.
 * @param {string} fallback What to say when the server said nothing.
 * @return {string}
 */
function refusalOf(e, fallback) {
	return e?.response?.data?.message || e?.response?.data?.error || fallback
}

/**
 * A stored session's id.
 *
 * @param {object} session The session.
 * @return {string}
 */
function idOf(session) {
	return String(session?.id ?? session?.['@self']?.id ?? '')
}

export default {
	name: 'SessionMinutesDialog',

	components: {
		FileDocumentEditOutline,
		NcButton,
		CnDialog,
		NcSelect,
		NcTextArea,
	},

	props: {
		/** The case uuid whose session gets its minutes. */
		caseId: { type: String, required: true },
	},

	emits: ['close', 'done'],

	data() {
		return {
			sessions: [],
			sessionId: null,
			summary: '',
			loading: false,
			saving: false,
			error: '',
		}
	},

	computed: {
		/**
		 * The case's sessions that have no minutes yet, the latest first.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
		 */
		open() {
			return this.sessions
				.filter(
					(session) =>
						idOf(session) !== ''
						&& !session.minutesSummary
						&& !session.minutesDocument,
				)
				.slice()
				.sort((a, b) =>
					String(b.scheduledDate ?? '').localeCompare(
						String(a.scheduledDate ?? ''),
					),
				)
		},

		/**
		 * The open sessions in the picker: title and day.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
		 */
		sessionOptions() {
			return this.open.map((session) => {
				const when = session.scheduledDate
					? new Date(session.scheduledDate)
					: null
				const day =
					when && Number.isNaN(when.getTime()) === false
						? when.toLocaleDateString(undefined, {
								day: 'numeric',
								month: 'long',
								year: 'numeric',
							})
						: ''
				const title =
					session.title || session.sessionKey || t('dossiq', 'Session')
				return {
					id: idOf(session),
					label: day === '' ? title : `${title}, ${day}`,
				}
			})
		},

		/**
		 * Whether a session is chosen and something is written.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
		 */
		canSave() {
			return (
				typeof this.sessionId === 'string'
				&& this.sessionId !== ''
				&& this.summary.trim() !== ''
			)
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the case's sessions; the latest open one is chosen.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const { data } = await axios.get(sessionsUrl(this.caseId))
				this.sessions = Array.isArray(data?.sessions) ? data.sessions : []
				this.sessionId = this.open.length > 0 ? idOf(this.open[0]) : null
			} catch (e) {
				this.sessions = []
				this.error = refusalOf(
					e,
					t('dossiq', 'The sessions of this case could not be read.'),
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Post the minutes; close on success, keep a refusal in the dialog.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
		 */
		async save() {
			if (this.canSave === false || this.saving) {
				return
			}
			this.saving = true
			this.error = ''
			try {
				const { data } = await axios.post(
					sessionsUrl(this.caseId, this.sessionId),
					{ minutesSummary: this.summary.trim() },
				)
				showSuccess(t('dossiq', 'Minutes recorded.'))
				this.$emit('done', data)
				this.$emit('close')
			} catch (e) {
				this.error = refusalOf(
					e,
					t('dossiq', 'The minutes could not be recorded.'),
				)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.session-minutes {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}

.session-minutes__session {
	margin: 0;
	font-weight: bold;
}

.session-minutes__error {
	color: var(--color-error-text);
}
</style>
