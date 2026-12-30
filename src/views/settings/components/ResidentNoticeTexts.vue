<!--
  The resident notice texts (board DqSettingsGeneral, card 'Tekst per melding'): one row per
  notice with its subject, text and channels; Edit opens an inline editor with the keys as
  buttons, the standard text can be restored, and a preview fills the text in for a case number.

  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
-->
<template>
	<div class="resident-notice-texts" data-testid="dossiq-notice-texts">
		<NcLoadingIcon v-if="loading" :size="32" />
		<NcNoteCard v-else-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<table v-else class="resident-notice-texts__table">
			<thead>
				<tr>
					<th scope="col">{{ t('dossiq', 'Notice') }}</th>
					<th scope="col">{{ t('dossiq', 'Subject') }}</th>
					<th scope="col">{{ t('dossiq', 'Text') }}</th>
					<th scope="col">{{ t('dossiq', 'Channels') }}</th>
					<th scope="col">
						<span class="hidden-visually">{{
							t('dossiq', 'Actions')
						}}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<template v-for="notice in notices" :key="notice.key">
					<tr :data-testid="`dossiq-notice-text-${notice.key}`">
						<td class="resident-notice-texts__name">
							{{ noticeLabel(notice.key) }}
							<span
								v-if="notice.customised"
								class="resident-notice-texts__own"
								>{{ t('dossiq', 'own text') }}</span
							>
						</td>
						<td>{{ notice.subject }}</td>
						<td class="resident-notice-texts__excerpt">
							{{ excerpt(notice.body) }}
						</td>
						<td>{{ channelLabels(notice.channels) }}</td>
						<td>
							<NcButton
								variant="secondary"
								size="small"
								:disabled="editing === notice.key"
								@click="edit(notice)">
								<template #icon>
									<PencilIcon :size="16" />
								</template>
								{{ t('dossiq', 'Edit') }}
							</NcButton>
						</td>
					</tr>
					<tr
						v-if="editing === notice.key"
						class="resident-notice-texts__editor-row">
						<td colspan="5">
							<div
								class="resident-notice-texts__editor"
								:data-testid="`dossiq-notice-text-editor-${notice.key}`">
								<NcTextField
									v-model="draft.subject"
									:label="t('dossiq', 'Subject')" />
								<label
									class="resident-notice-texts__label"
									:for="`dossiq-notice-body-${notice.key}`"
									>{{ t('dossiq', 'Text') }}</label
								>
								<textarea
									:id="`dossiq-notice-body-${notice.key}`"
									ref="body"
									v-model="draft.body"
									class="resident-notice-texts__body"
									rows="8" />
								<div class="resident-notice-texts__keys">
									<span>{{ t('dossiq', 'Insert') }}</span>
									<NcButton
										v-for="key in notice.placeholders"
										:key="key"
										variant="secondary"
										size="small"
										:title="keyLabel(key)"
										@click="insertKey(key)">
										{{ braced(key) }}
									</NcButton>
								</div>
								<ul class="resident-notice-texts__key-list">
									<li
										v-for="key in notice.placeholders"
										:key="`${key}-meaning`">
										<code>{{ braced(key) }}</code>
										{{ keyLabel(key) }}
									</li>
								</ul>
								<div class="resident-notice-texts__actions">
									<NcButton
										variant="primary"
										:disabled="saving"
										@click="save(notice)">
										{{ t('dossiq', 'Save') }}
									</NcButton>
									<NcButton
										variant="secondary"
										:disabled="saving"
										@click="cancel">
										{{ t('dossiq', 'Cancel') }}
									</NcButton>
									<NcButton
										variant="tertiary"
										:disabled="saving || !notice.customised"
										@click="restore(notice)">
										{{ t('dossiq', 'Restore standard text') }}
									</NcButton>
								</div>
								<div class="resident-notice-texts__preview-ask">
									<NcTextField
										v-model="caseNumber"
										:label="
											t(
												'dossiq',
												'Case number for the preview',
											)
										" />
									<NcButton
										variant="secondary"
										@click="showPreview(notice)">
										{{
											t(
												'dossiq',
												'Preview with case {number}',
												{
													number:
														caseNumber || '2026-0110',
												},
											)
										}}
									</NcButton>
								</div>
								<div
									v-if="preview"
									class="resident-notice-texts__preview"
									data-testid="dossiq-notice-text-preview">
									<strong>{{ preview.subject }}</strong>
									<p>{{ preview.body }}</p>
								</div>
							</div>
						</td>
					</tr>
				</template>
			</tbody>
		</table>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard, NcTextField } from '@nextcloud/vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import { loadOnMount } from '../../../mixins/loadOnMount.js'
import {
	listNoticeTexts,
	previewNoticeText,
	restoreNoticeText,
	saveNoticeText,
} from '../../../services/noticeTextsApi.js'

export default {
	name: 'ResidentNoticeTexts',

	components: { NcButton, NcLoadingIcon, NcNoteCard, NcTextField, PencilIcon },

	mixins: [loadOnMount],

	/**
	 * Gives the template the translator.
	 *
	 * @return {{t: (app: string, text: string, vars?: object) => string}} The translator.
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	setup() {
		return { t }
	},

	data() {
		return {
			loading: true,
			error: '',
			notices: [],
			editing: '',
			draft: { subject: '', body: '' },
			saving: false,
			caseNumber: '2026-0110',
			preview: null,
		}
	},

	methods: {
		/**
		 * Read the four notices.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				this.notices = await listNoticeTexts()
			} catch {
				this.error = t('dossiq', 'The notice texts could not be read.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The notice's name as the card shows it.
		 *
		 * @param {string} key The notice.
		 * @return {string} The name.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		noticeLabel(key) {
			return (
				{
					ontvangstbevestiging: t('dossiq', 'Acknowledgement of receipt'),
					'status-changed': t('dossiq', 'Status change'),
					'hersteltermijn-reminder': t('dossiq', 'Term reminder'),
					'decision-made': t('dossiq', 'Decision sent'),
				}[key] || key
			)
		},

		/**
		 * A key as the text writes it, in braces.
		 *
		 * @param {string} key The key.
		 * @return {string} The key in braces.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		braced(key) {
			return '{' + key + '}'
		},

		/**
		 * What a key in braces is filled with, in words.
		 *
		 * @param {string} key The key.
		 * @return {string} Its meaning.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		keyLabel(key) {
			return (
				{
					reference: t('dossiq', 'the case number'),
					subjectPhrase: t(
						'dossiq',
						'"about" and the case subject, when the case has one',
					),

					status: t('dossiq', 'the name of the new status'),
					termStartLines: t(
						'dossiq',
						'when the request came in and the term started',
					),

					termLine: t('dossiq', 'the date by which a decision is due'),
					contactLine: t('dossiq', 'who to contact with questions'),
					chaseLine: t('dossiq', 'what is still missing'),
					due: t('dossiq', 'the date the answer is due'),
				}[key] || key
			)
		},

		/**
		 * The channels as one line.
		 *
		 * @param {Array<string>} channels The channels.
		 * @return {string} The line.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		channelLabels(channels) {
			const labels = {
				portal: t('dossiq', 'Portal'),
				email: t('dossiq', 'E-mail'),
				'digital-post': t('dossiq', 'Digital post'),
			}
			return (channels || [])
				.map((channel) => labels[channel] || channel)
				.join(', ')
		},

		/**
		 * The first line of a text, cut short.
		 *
		 * @param {string} body The text.
		 * @return {string} The excerpt.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		excerpt(body) {
			const line =
				String(body || '')
					.split('\n')
					.find(
						(part) =>
							part.trim() !== '' && !/^(Beste|Dear)\b/.test(part),
					) || ''
			return line.length > 90 ? `${line.slice(0, 89)}…` : line
		},

		/**
		 * Open the editor on a notice.
		 *
		 * @param {object} notice The notice.
		 * @return {void}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		edit(notice) {
			this.editing = notice.key
			this.draft = { subject: notice.subject, body: notice.body }
			this.preview = null
		},

		/**
		 * Close the editor without saving.
		 *
		 * @return {void}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		cancel() {
			this.editing = ''
			this.preview = null
		},

		/**
		 * Put a key in braces into the text at the cursor.
		 *
		 * @param {string} key The key.
		 * @return {void}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		insertKey(key) {
			const area = Array.isArray(this.$refs.body)
				? this.$refs.body[0]
				: this.$refs.body
			const token = this.braced(key)
			const at =
				area && typeof area.selectionStart === 'number'
					? area.selectionStart
					: this.draft.body.length
			this.draft.body =
				this.draft.body.slice(0, at) + token + this.draft.body.slice(at)
		},

		/**
		 * Replace a notice in the list with the server's answer.
		 *
		 * @param {object} updated The notice.
		 * @return {void}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		replace(updated) {
			this.notices = this.notices.map((notice) =>
				notice.key === updated.key ? updated : notice,
			)
		},

		/**
		 * Save the draft.
		 *
		 * @param {object} notice The notice.
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		async save(notice) {
			await this.act(
				() => saveNoticeText(notice.key, this.draft),
				t('dossiq', 'Notice text saved.'),
			)
		},

		/**
		 * Put the standard text back.
		 *
		 * @param {object} notice The notice.
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		async restore(notice) {
			await this.act(
				() => restoreNoticeText(notice.key),
				t('dossiq', 'Standard text restored.'),
			)
		},

		/**
		 * Run a save or restore, take the answer into the list and close the editor.
		 *
		 * @param {() => Promise<object>} call The request.
		 * @param {string} done The message when it worked.
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		async act(call, done) {
			this.saving = true
			try {
				this.replace(await call())
				this.editing = ''
				this.preview = null
				showSuccess(done)
			} catch (e) {
				showError(
					e?.response?.data?.message
						|| t('dossiq', 'The notice text could not be saved.'),
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Fill the draft in for the case number.
		 *
		 * @param {object} notice The notice.
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
		 */
		async showPreview(notice) {
			try {
				this.preview = await previewNoticeText(notice.key, {
					...this.draft,
					caseNumber: this.caseNumber,
				})
			} catch {
				showError(t('dossiq', 'The preview could not be made.'))
			}
		},
	},
}
</script>

<style scoped>
.resident-notice-texts__table {
	width: 100%;
	border-collapse: collapse;
}

.resident-notice-texts__table th,
.resident-notice-texts__table td {
	padding: 8px 10px;
	text-align: start;
	vertical-align: top;
	border-bottom: 1px solid var(--color-border);
}

.resident-notice-texts__table th {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	white-space: nowrap;
}

/* The board look sets tables to nowrap; the cells wrap so Channels and Edit stay inside the card. */
.resident-notice-texts__table td {
	white-space: normal;
}

.resident-notice-texts__name {
	font-weight: normal;
}

.resident-notice-texts__own {
	display: block;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
}

.resident-notice-texts__excerpt {
	color: var(--color-text-maxcontrast);
}

.resident-notice-texts__editor {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.resident-notice-texts__body {
	width: 100%;
	font-family: inherit;
}

.resident-notice-texts__keys,
.resident-notice-texts__actions,
.resident-notice-texts__preview-ask {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.resident-notice-texts__key-list {
	margin: 0;
	padding: 0;
	list-style: none;
	color: var(--color-text-maxcontrast);
}

.resident-notice-texts__preview {
	padding: 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	white-space: pre-line;
}
</style>
