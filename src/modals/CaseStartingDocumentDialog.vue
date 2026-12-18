<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<template>
	<CnDialog
		width="form"
		:name="t('dossiq', 'New document')"
		size="normal"
		@closing="$emit('close')">
		<div class="starting-document-dialog">
			<p class="starting-document-dialog__lead">
				{{
					t(
						'dossiq',
						'The document is filed on this case under its type and opens in the editor.',
					)
				}}
			</p>

			<NcLoadingIcon v-if="loading" />

			<p
				v-else-if="types.length === 0"
				class="starting-document-dialog__empty"
				data-testid="starting-document-empty">
				{{ t('dossiq', 'This case type offers no document to start from.') }}
			</p>

			<ul v-else class="starting-document-dialog__types">
				<li
					v-for="type in types"
					:key="type.id"
					class="starting-document-dialog__type"
					data-testid="starting-document-type">
					<NcCheckboxRadioSwitch
						type="radio"
						name="starting-document-type"
						:modelValue="selected"
						:value="type.id"
						@update:modelValue="selected = $event">
						{{ type.name }}
					</NcCheckboxRadioSwitch>
					<span
						v-if="type.description"
						class="starting-document-dialog__description"
						>{{ type.description }}</span
					>
				</li>
			</ul>

			<p
				v-if="error"
				class="starting-document-dialog__error"
				data-testid="starting-document-error">
				{{ error }}
			</p>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('dossiq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="selected === '' || making"
				data-testid="starting-document-make"
				@click="make">
				{{ t('dossiq', 'Make and open') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcLoadingIcon } from '@nextcloud/vue'
import { caseDialog } from '../mixins/caseDialog.js'
import { resolveCaseId } from '../utils/resolveCaseId.js'

/**
 * Make a new document on the case from a document type's starting file.
 *
 * Opened from the case's Documents tab as a manifest `open-modal` action. It
 * lists the document types of the case's case type that name a starting file
 * (`documentType.startingFile`, configuration in a package or an example set);
 * the server files a copy on the case under the chosen type and answers with
 * the link that opens it in the instance's editor, which this dialog follows.
 *
 * @spec openspec/specs/case-management/spec.md
 */
export default {
	name: 'CaseStartingDocumentDialog',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcLoadingIcon,
	},

	mixins: [caseDialog],

	emits: ['close'],

	data() {
		return {
			types: [],
			selected: '',
			loading: true,
			making: false,
			error: '',
		}
	},

	computed: {
		/**
		 * The case uuid: the prop when it holds one, else the route's.
		 *
		 * @return {string} The uuid.
		 * @spec openspec/specs/case-management/spec.md
		 */
		resolvedCaseId() {
			return resolveCaseId(this.caseId, this.$route, ['id', 'objectId'])
		},
	},

	created() {
		this.loadTypes()
	},

	methods: {
		t,

		/**
		 * The document types this case can start a document from; the first is chosen.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/case-management/spec.md
		 */
		async loadTypes() {
			this.loading = true
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/starting-documents`,
					),
				)
				this.types = Array.isArray(data?.documentTypes)
					? data.documentTypes
					: []
				this.selected = this.types.length > 0 ? this.types[0].id : ''
			} catch {
				this.types = []
				this.error = t(
					'dossiq',
					'The documents this case can start from could not be read.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Make the document on the case and open it in the editor.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/case-management/spec.md
		 */
		async make() {
			if (this.selected === '') {
				return
			}
			this.making = true
			this.error = ''
			try {
				const { data } = await axios.post(
					generateUrl(
						`/apps/dossiq/api/cases/${encodeURIComponent(this.resolvedCaseId)}/starting-documents/${encodeURIComponent(this.selected)}`,
					),
				)
				if (typeof data?.url !== 'string' || data.url === '') {
					throw new Error('no editor link')
				}
				window.location.assign(data.url)
			} catch (e) {
				this.error =
					e?.response?.data?.error
					|| t('dossiq', 'The document could not be made on this case.')
				this.making = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.starting-document-dialog {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}

.starting-document-dialog__lead,
.starting-document-dialog__empty {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.starting-document-dialog__types {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 1);
	margin: 0;
	padding: 0;
	list-style: none;
}

.starting-document-dialog__type {
	display: flex;
	flex-direction: column;
}

.starting-document-dialog__description {
	margin-inline-start: calc(var(--default-grid-baseline) * 9);
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.starting-document-dialog__error {
	margin: 0;
	color: var(--color-error-text, var(--color-error));
}
</style>
