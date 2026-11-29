<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Every flow run on this case, for an administrator who needs the run's
  variables and the steps it took (REQ-CRS-27, matrix row 2.22).

  The runs come from OpenRegister's subject-scoped reads, the same two the
  case's Flows card uses: `flow-runs/active` for what is still running and
  `flow-runs/completed` for what finished. Each run opens OpenRegister's run
  page, /apps/openregister/flow-runs/{uuid}, whose Steps tab lists each step
  and whose Context tab holds the run's variables. dossiq keeps no copy.

  Why a dialog and not a link: the entry used to navigate to
  `/apps/openregister/#/flows/runs?subjectUuid=…`. OpenRegister's router uses
  HTML5 history, so the fragment was never read, and it has no runs list per
  subject either: the administrator landed on OpenRegister's start page.

  It reads the case from the ROUTE, as CaseRawDataDialog does: a manifest
  `open-modal` carries no object context. Hiding the entry from a handler is
  an affordance; OpenRegister's run page and reads refuse on their own.

  @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
-->
<template>
	<CnDialog
		:subtitle="t('dossiq', 'Each run opens in OpenRegister with its steps and its variables.')"
		:name="t('dossiq', 'Flow runs')"
		size="normal"
		data-testid="case-flow-runs-dialog"
		@closing="$emit('close')">
		<div class="case-flow-runs">
			<NcLoadingIcon v-if="busy" :size="32" />

			<p
				v-else-if="!error && runs.length === 0"
				class="case-flow-runs__empty"
				data-testid="case-flow-runs-empty">
				{{ t('dossiq', 'No flow has run on this case.') }}
			</p>

			<ul v-else-if="runs.length > 0" class="case-flow-runs__list" data-testid="case-flow-runs-list">
				<li v-for="run in runs" :key="run.uuid" class="case-flow-runs__row">
					<a
						:href="runUrl(run)"
						target="_blank"
						rel="noopener noreferrer"
						class="case-flow-runs__link"
						data-testid="case-flow-runs-link">
						{{ run.flowName || t('dossiq', 'Flow run') }}
					</a>
					<span class="case-flow-runs__meta">{{ metaOf(run) }}</span>
				</li>
			</ul>

			<p class="case-flow-runs__note" data-testid="case-flow-runs-note">
				{{ t('dossiq', 'Only for administrators.') }}
			</p>

			<p
				v-if="error"
				class="case-flow-runs__error"
				data-testid="case-flow-runs-error"
				role="alert">
				{{ error }}
			</p>
		</div>

		<template #actions>
			<NcButton data-testid="case-flow-runs-close" @click="$emit('close')">
				{{ t('dossiq', 'Close') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { caseDialogFromRoute } from '../mixins/caseDialog.js'
import { loadOnMount } from '../mixins/loadOnMount.js'

/** OpenRegister's subject-scoped run reads, still running first. */
const RUN_READS = ['/apps/openregister/api/flow-runs/active', '/apps/openregister/api/flow-runs/completed']

/** The most rows OpenRegister answers per read. */
const RUN_LIMIT = 50

export default {
	name: 'CaseFlowRunsDialog',

	components: { NcButton, CnDialog, NcLoadingIcon },

	mixins: [caseDialogFromRoute, loadOnMount],

	emits: ['close'],

	data() {
		return {
			runs: [],
			error: '',
			busy: false,
		}
	},

	methods: {
		t,

		/**
		 * OpenRegister's page of one run: its steps, objects, tasks, context and log.
		 *
		 * @param {object} run A run row.
		 * @return {string} The address of the run page.
		 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
		 */
		runUrl(run) {
			return generateUrl(`/apps/openregister/flow-runs/${encodeURIComponent(String(run.uuid))}`)
		},

		/**
		 * The run's status and when it started, as one line.
		 *
		 * @param {object} run A run row.
		 * @return {string} The line.
		 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
		 */
		metaOf(run) {
			const started = run.created ? new Date(run.created).toLocaleString() : ''
			return [run.status, started].filter((part) => part).join(' · ')
		},

		/**
		 * Read the running and the finished runs of the case, running first.
		 *
		 * A refused or failed read says so in words: the reader is here
		 * because something on the case is not adding up.
		 *
		 * @return {Promise<void>} Nothing.
		 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-management/spec.md#requirement-an-admin-reads-a-cases-flow-variables-and-run-log-req-crs-27
		 */
		async load() {
			if (!this.targetCaseId) {
				this.error = t('dossiq', 'This dialog was opened without a case.')
				return
			}
			this.busy = true
			this.error = ''
			try {
				const answers = await Promise.all(
					RUN_READS.map((url) =>
						axios.get(generateUrl(url), { params: { subject: this.targetCaseId, limit: RUN_LIMIT } }),
					),
				)
				const seen = new Set()
				this.runs = answers
					.flatMap(({ data }) => (Array.isArray(data?.results) ? data.results : []))
					.filter((run) => run?.uuid && !seen.has(run.uuid) && seen.add(run.uuid))
			} catch (err) {
				this.runs = []
				this.error =
					err?.response?.status === 403
						? t('dossiq', 'You may not read the flow runs of this case.')
						: t('dossiq', 'The flow runs could not be read.')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.case-flow-runs {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 8px 0;
}

.case-flow-runs__list {
	display: flex;
	flex-direction: column;
	margin: 0;
	padding: 0;
	list-style: none;
}

.case-flow-runs__row {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	justify-content: space-between;
	gap: 4px 12px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.case-flow-runs__link {
	color: var(--color-primary-element);
	text-decoration: underline;
}

.case-flow-runs__empty,
.case-flow-runs__meta,
.case-flow-runs__note {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
	margin: 0;
}

.case-flow-runs__error {
	color: var(--color-error);
	margin: 0;
}
</style>
