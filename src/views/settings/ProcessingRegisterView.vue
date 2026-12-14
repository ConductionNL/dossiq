<template>
	<NcAppContent>
		<div class="processing-register">
			<header class="processing-register__head">
				<h1 class="processing-register__title">
					{{ t('dossiq', 'Processing register (DPO)') }}
				</h1>
				<p class="processing-register__audience">
					{{ t('dossiq', 'Only visible to the data protection officer') }}
				</p>
			</header>

			<p class="processing-register__lead">
				{{
					t(
						'dossiq',
						'The overview for the data protection officer, limited to the registers of Dossiq. Whoever lacks the DPO role gets no access from OpenRegister.',
					)
				}}
			</p>

			<NcNoteCard
				v-if="forbidden"
				type="error"
				data-testid="processing-register-forbidden">
				{{
					t(
						'dossiq',
						'No access to the processing of Dossiq. Only the data protection officer reads it.',
					)
				}}
			</NcNoteCard>

			<NcLoadingIcon v-else-if="loading" :size="32" />

			<div v-else class="processing-register__card">
				<table
					class="processing-register__table"
					data-testid="processing-register-table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('dossiq', 'Part of the register') }}
							</th>
							<th scope="col">
								{{ t('dossiq', 'Where it stands') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{
									t('dossiq', 'Actions')
								}}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr data-testid="processing-register-catalogue">
							<td>{{ t('dossiq', 'Processing catalogue') }}</td>
							<td>
								<CnStatusBadge :label="catalogueText" size="small" />
							</td>
							<td class="processing-register__action">
								<NcButton
									:href="openRegisterAvgUrl"
									variant="secondary">
									{{ t('dossiq', 'Open in OpenRegister') }}
								</NcButton>
							</td>
						</tr>
						<tr data-testid="processing-register-unclassified">
							<td>{{ t('dossiq', 'Unclassified processing') }}</td>
							<td>
								<CnStatusBadge
									:label="unclassifiedText"
									:variant="
										unclassified.length > 0
											? 'warning'
											: 'success'
									"
									size="small" />
							</td>
							<td class="processing-register__action">
								<NcButton :href="caseTypesUrl" variant="secondary">
									{{ t('dossiq', 'Classify') }}
								</NcButton>
							</td>
						</tr>
						<tr data-testid="processing-register-subject-access">
							<td>
								{{
									t('dossiq', 'Subject access request per person')
								}}
							</td>
							<td>
								<CnStatusBadge
									:label="
										t(
											'dossiq',
											'Export by the platform, with purpose and legal basis per line',
										)
									"
									size="small" />
							</td>
							<td class="processing-register__action">
								<NcButton
									:href="openRegisterAvgUrl"
									variant="primary">
									{{
										t(
											'dossiq',
											'Export a subject access request',
										)
									}}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<p v-if="!forbidden && !loading" class="processing-register__note">
				{{
					t(
						'dossiq',
						'OpenRegister makes the export, limited to the registers of Dossiq, and logs the export itself.',
					)
				}}
			</p>
		</div>
	</NcAppContent>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcAppContent, NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import logger from '../../logger.js'
import { catalogueState, unclassifiedCaseTypes } from './processingRegisterRows.js'

/**
 * Board DqAdminAdvanced 'Verwerkingen (FG)' on its in-app page (admin-processing-register,
 * DECISIONS 2026-12-07T05:35:51Z (a)). It keeps nothing of its own: the catalogue and the
 * subject access export are OpenRegister's, the classification is the case type's
 * `verwerkingsactiviteit`. OpenRegister refuses the register to anyone outside its FG group,
 * which is what the page shows as no access.
 *
 * @spec openspec/specs/admin-data-access/spec.md
 */
export default {
	name: 'ProcessingRegisterView',

	components: { CnStatusBadge, NcAppContent, NcButton, NcLoadingIcon, NcNoteCard },

	data() {
		return {
			loading: true,
			forbidden: false,
			catalogue: { total: 0, confirmed: 0, lastChanged: null },
			unclassified: [],
		}
	},

	computed: {
		/**
		 * The catalogue row's state.
		 *
		 * @return {string} The text.
		 */
		catalogueText() {
			if (this.catalogue.total === 0) {
				return t('dossiq', 'No activities of Dossiq in the register yet')
			}
			const confirmed = t(
				'dossiq',
				'{confirmed} of {total} activities confirmed',
				this.catalogue,
			)
			if (!this.catalogue.lastChanged) {
				return confirmed
			}
			const date = new Date(this.catalogue.lastChanged).toLocaleDateString(
				undefined,
				{ day: 'numeric', month: 'short', year: 'numeric' },
			)
			return t('dossiq', 'Last changed on {date}, {confirmed}', {
				date,
				confirmed,
			})
		},

		/**
		 * The unclassified row's state.
		 *
		 * @return {string} The text.
		 */
		unclassifiedText() {
			if (this.unclassified.length === 0) {
				return t('dossiq', 'Every case type names its processing')
			}
			return n(
				'dossiq',
				'%n to classify',
				'%n to classify',
				this.unclassified.length,
			)
		},

		/**
		 * OpenRegister's AVG page: the catalogue and the subject access export.
		 *
		 * @return {string} The address.
		 */
		openRegisterAvgUrl() {
			return generateUrl('/apps/openregister/avg')
		},

		/**
		 * Dossiq's case types, where a case type gets its processing activity.
		 *
		 * @return {string} The address.
		 */
		caseTypesUrl() {
			return generateUrl('/apps/dossiq/settings/case-types')
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Read the register and the case types.
		 *
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			try {
				const [activities, caseTypes] = await Promise.all([
					axios.get(
						generateUrl(
							'/apps/openregister/api/avg/processing-activities',
						),
					),
					axios.get(
						generateUrl(
							'/apps/openregister/api/objects/dossiq/caseType',
						),
						{ params: { _limit: 500 } },
					),
				])
				this.catalogue = catalogueState(activities.data?.results)
				this.unclassified = unclassifiedCaseTypes(caseTypes.data?.results)
			} catch (error) {
				if ([401, 403].includes(error?.response?.status)) {
					this.forbidden = true
				} else {
					logger.error(
						'ProcessingRegisterView: the processing register could not be read',
						{ error },
					)
				}
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.processing-register {
	display: flex;
	flex-direction: column;
	gap: 16px;
	/* Clear of the navigation toggle, where board DqProcessingRegister puts the title. */
	padding: 44px 16px 16px;
	max-width: 1152px;
}

.processing-register__head {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.processing-register__title {
	margin: 0;
	font-size: 28px;
	font-weight: 700;
	line-height: 1.2;
}

.processing-register__audience {
	margin: 0;
	color: var(--color-primary-element);
}

.processing-register__lead,
.processing-register__note {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.processing-register__card {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-container, 12px);
	background: var(--color-main-background);
	overflow: hidden;
}

.processing-register__table {
	width: 100%;
	border-collapse: collapse;
}

.processing-register__table th,
.processing-register__table td {
	padding: 14px 16px;
	text-align: start;
	line-height: 1.2;
}

.processing-register__table tbody tr {
	border-top: 1px solid var(--color-border);
}

.processing-register__table th {
	padding-block: 12px;
	font-size: var(--font-size-small, 13px);
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-hover);
}

.processing-register__table td:first-child {
	font-weight: 600;
}

.processing-register__action {
	text-align: end !important;
}

.processing-register__action :deep(.button-vue) {
	margin-inline-start: auto;
}
</style>
