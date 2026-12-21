<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  One document of a case's review: its pages, and the reviewer's marking.

  The reviewer reads the document page by page (PagedDocumentViewer reports
  the pages seen, REQ-WRT-005) and marks it relevant or not (REQ-WRT-001).
  When a triage rule had marked it the other way, the server records the
  rule as overturned and a later run of the rules leaves it alone
  (REQ-WRT-002); this dialog only says what the server answered.

  GENERIC (decision 182). Any case type that reviews its documents opens it
  from the review panel.

  @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
-->
<template>
	<CnDialog
		:name="title || t('dossiq', 'Document without a title')"
		size="large"
		data-testid="review-document-dialog"
		@closing="$emit('close')">
		<p
			v-if="ruleName"
			class="review-document__rule"
			data-testid="review-document-rule">
			{{
				t(
					'dossiq',
					'The rule {rule} marked this document. Your marking overrules it.',
					{
						rule: ruleName,
					},
				)
			}}
		</p>
		<PagedDocumentViewer
			ref="viewer"
			:caseId="caseId"
			:documentRef="documentRef"
			:title="title" />
		<p
			v-if="error"
			class="review-document__error"
			role="alert"
			data-testid="review-document-error">
			{{ error }}
		</p>

		<template #actions>
			<NcButton data-testid="review-document-close" @click="$emit('close')">
				{{ t('dossiq', 'Close') }}
			</NcButton>
			<NcButton
				:disabled="busy"
				data-testid="review-document-out"
				@click="mark('out-of-scope')">
				{{ t('dossiq', 'Not relevant') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="busy"
				data-testid="review-document-in"
				@click="mark('in-scope')">
				{{ t('dossiq', 'Relevant') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import PagedDocumentViewer from '../components/review/PagedDocumentViewer.vue'
import { markRelevance } from '../services/reviewDocuments.js'

export default {
	name: 'ReviewDocumentDialog',

	components: {
		NcButton,
		CnDialog,
		PagedDocumentViewer,
	},

	props: {
		/** The case under review. */
		caseId: {
			type: String,
			required: true,
		},

		/** The document. */
		documentRef: {
			type: String,
			required: true,
		},

		/** What the document is called. */
		title: {
			type: String,
			default: '',
		},

		/** The triage rule that marked it, when one did. */
		ruleName: {
			type: String,
			default: '',
		},
	},

	emits: ['close', 'marked'],

	data() {
		return {
			busy: false,
			error: '',
		}
	},

	methods: {
		t,

		/**
		 * Mark the document, and close on success; a refusal is shown as the server said it.
		 *
		 * @param {'in-scope'|'out-of-scope'} relevance The marking.
		 * @return {Promise<void>}
		 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
		 */
		async mark(relevance) {
			this.busy = true
			this.error = ''
			try {
				// The pages seen are recorded first: sent side by side, that report saved its older copy of the review over this marking.
				await this.$refs?.viewer?.settle?.()
				const review = await markRelevance(
					this.caseId,
					this.documentRef,
					relevance,
				)
				this.$emit('marked', review)
			} catch (failure) {
				this.error =
					failure?.response?.data?.message
					|| t('dossiq', 'The marking could not be saved.')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.review-document__rule {
	color: var(--color-text-maxcontrast);
	margin-bottom: 8px;
}

.review-document__error {
	color: var(--color-error-text);
	margin-top: 8px;
}
</style>
