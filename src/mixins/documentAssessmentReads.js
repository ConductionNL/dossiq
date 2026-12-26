/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { generateUrl } from '@nextcloud/router'
import { caseDialogTokenAware } from './caseDialog.js'

/**
 * The reads a document-assessment dialog makes for its case: the documents
 * still to assess and every assessed document, at configurable urls with
 * `{caseId}` filled in.
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md
 */
export const documentAssessmentReads = {
	mixins: [caseDialogTokenAware],

	props: {
		/** Where the outstanding documents are read; `{caseId}` is filled in. */
		outstandingUrl: {
			type: String,
			default:
				'/apps/dossiq/api/cases/{caseId}/document-assessments/outstanding',
		},

		/**
		 * Every document under review with its assessment, read to tell a case
		 * without documents from one whose documents are all assessed. ''
		 * skips the read.
		 */
		assessedUrl: {
			type: String,
			default: '/apps/dossiq/api/cases/{caseId}/document-assessments',
		},
	},

	methods: {
		/**
		 * A configured url with the case filled in.
		 *
		 * @param {string} template The url with `{caseId}`.
		 * @return {string} The url to call.
		 */
		urlOf(template) {
			return generateUrl(
				String(template).replace(
					'{caseId}',
					encodeURIComponent(this.targetCaseId),
				),
			)
		},
	},
}
