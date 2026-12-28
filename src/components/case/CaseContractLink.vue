<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
	A synced case's link to its Jira or GitHub issue, read from the contract.

	The case stores no URL. With no link, with integriq not installed or with a
	case the reader may not open, the panel draws nothing at all: no empty block.

	@spec openspec/changes/case-contract-link/specs/case-management/spec.md
-->
<template>
	<div
		v-if="links.length > 0"
		class="case-contract-link"
		data-testid="case-contract-link">
		<a
			v-for="(link, index) in links"
			:key="`${index}-${link.url}`"
			class="case-contract-link__anchor"
			:href="link.url"
			target="_blank"
			rel="noopener noreferrer"
			data-testid="case-contract-link-anchor">
			{{ label(link) }}
		</a>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { readCaseLinks } from '../../services/contractLinksApi.js'

export default {
	name: 'CaseContractLink',

	props: {
		/** The case this panel belongs to, bound by CnTabsWidget. */
		objectId: {
			type: [String, Number],
			default: '',
		},
	},

	data() {
		return { links: [] }
	},

	computed: {
		/**
		 * The case this panel is about.
		 *
		 * @return {string} The case uuid, or the empty string.
		 *
		 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
		 */
		caseId() {
			return String(this.objectId || this.$route?.params?.id || '')
		},
	},

	watch: {
		caseId: {
			immediate: true,

			/**
			 * Read the links of whichever case this panel is now about.
			 *
			 * @return {Promise<void>}
			 *
			 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
			 */
			async handler() {
				this.links =
					this.caseId === '' ? [] : await readCaseLinks(this.caseId)
			},
		},
	},

	methods: {
		/**
		 * The link text, naming the source when it is known.
		 *
		 * @param {{source: string}} link The link.
		 * @return {string} "Open in Jira", or "Open in the source system" without a name.
		 *
		 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
		 */
		label(link) {
			return link.source
				? t('dossiq', 'Open in {source}', { source: link.source })
				: t('dossiq', 'Open in the source system')
		},
	},
}
</script>

<style scoped>
.case-contract-link {
	padding: var(--default-grid-baseline, 4px) 0;
}
</style>
