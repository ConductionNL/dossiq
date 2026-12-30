/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { caseEyebrow, fetchCaseSummary } from '../services/caseSummary.js'
import { dialogNotice, dialogNoticeProps } from '../utils/dialogNotice.js'

/**
 * The shared part of the advice dialogs (request and response): the case
 * eyebrow, the error notice and the post that closes the dialog.
 *
 * @param {{noticeTitle: function(): string, fallbackError: function(): string}} words The notice title and the sentence a failed post shows, read when shown.
 * @return {object} The mixin.
 * @spec openspec/specs/advice-management/spec.md
 */
export function adviceDialog({ noticeTitle, fallbackError }) {
	return {
		data() {
			return {
				busy: false,
				error: '',
				kase: null,
			}
		},

		computed: {
			/** @spec openspec/specs/advice-management/spec.md */
			eyebrow() {
				return caseEyebrow(t('dossiq', 'Advice'), this.kase)
			},

			/** @spec openspec/specs/advice-management/spec.md */
			notice() {
				return this.error
					? dialogNotice('error', noticeTitle(), this.error)
					: null
			},

			/** @spec openspec/specs/advice-management/spec.md */
			noticeProps() {
				return dialogNoticeProps(this.notice)
			},
		},

		/** @spec openspec/specs/advice-management/spec.md */
		mounted() {
			if (this.targetCaseId !== '') {
				fetchCaseSummary(this.targetCaseId).then((kase) => {
					this.kase = kase
				})
			}
		},

		methods: {
			/**
			 * Post the dialog's body, refresh the page and close; a refusal
			 * stays open with the server's error or the fallback sentence.
			 *
			 * @param {object} post The post.
			 * @param {string} post.url The route.
			 * @param {object} post.body The posted body.
			 * @param {function(object): void} post.done Runs with the answer before the dialog closes.
			 * @return {Promise<void>}
			 * @spec openspec/specs/advice-management/spec.md
			 */
			async postAndClose({ url, body, done }) {
				this.busy = true
				this.error = ''
				try {
					const { data } = await axios.post(url, body)
					done(data)
					emit('cn:page:refresh', {})
					this.$emit('close')
				} catch (e) {
					this.error = String(e?.response?.data?.error || fallbackError())
				} finally {
					this.busy = false
				}
			},
		},
	}
}
