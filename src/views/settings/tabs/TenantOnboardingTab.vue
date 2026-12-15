<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Tenant onboarding — 7-step progress, go-live readiness check, activate-tenant
  action. Renders the TenantOnboardingService progress and validateGoLive()
  output (chain member 07).

  A settings SECTION, not a page: onboarding a tenant is one-time setup, and it
  sat in the daily operational navigation as a top-level entry. The section
  frame supplies the heading; this component renders its controls and body only.
-->
<template>
	<div class="tenant-onboarding">
		<div class="tenant-onboarding__header">
			<div class="tenant-onboarding__controls">
				<NcSelect
					:modelValue="selectedTenant"
					:options="tenantOptions"
					:inputLabel="t('dossiq', 'Tenant')"
					:placeholder="t('dossiq', 'Pick a tenant')"
					@update:modelValue="onTenantChange" />
				<NcButton variant="secondary" @click="loadProgress">
					<template #icon>
						<Refresh :size="18" />
					</template>
					{{ t('dossiq', 'Refresh') }}
				</NcButton>
			</div>
		</div>

		<NcLoadingIcon v-if="loading" :size="32" />
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<!--
			The words go in `name`. NcEmptyContent renders the slots icon,
			name, description and action and no default slot, so the text that
			sat in #default never reached the page and the section showed a
			bare icon (round-4 cloud check).
		-->
		<NcEmptyContent
			v-if="!loading && !tenantId"
			data-testid="tenant-onboarding-empty"
			:name="t('dossiq', 'Select a tenant to view onboarding progress.')">
			<template #icon>
				<AccountTie :size="48" />
			</template>
		</NcEmptyContent>

		<div v-if="!loading && tenantId && progress" class="tenant-onboarding__body">
			<div class="tenant-onboarding__progress">
				<div class="tenant-onboarding__progress-bar">
					<div
						class="tenant-onboarding__progress-bar-fill"
						:style="{ width: progressPercent + '%' }" />
				</div>
				<span class="tenant-onboarding__progress-label">
					{{ completedSteps }} / {{ totalSteps }}
					{{ t('dossiq', 'steps complete') }} ({{ progressPercent }}%)
				</span>
			</div>

			<ul class="tenant-onboarding__steps">
				<li
					v-for="step in steps"
					:key="step.step"
					class="tenant-onboarding__step"
					:class="{
						'tenant-onboarding__step--done': step.status === 'completed',
					}">
					<div class="tenant-onboarding__step-icon">
						<CheckCircle v-if="step.status === 'completed'" :size="22" />
						<CircleOutline v-else :size="22" />
					</div>
					<div class="tenant-onboarding__step-body">
						<div class="tenant-onboarding__step-title">
							{{ stepLabel(step.step) }}
						</div>
						<div
							v-if="step.completedAt"
							class="tenant-onboarding__step-meta">
							{{
								t('dossiq', 'Completed {at} by {who}', {
									at: step.completedAt,
									who: step.completedBy || '—',
								})
							}}
						</div>
					</div>
					<NcButton
						v-if="step.status !== 'completed'"
						size="small"
						variant="primary"
						:disabled="markingStep === step.step"
						@click="markComplete(step.step)">
						<template #icon>
							<NcLoadingIcon
								v-if="markingStep === step.step"
								:size="16" />
							<Check v-else :size="16" />
						</template>
						{{ t('dossiq', 'Mark complete') }}
					</NcButton>
				</li>
			</ul>

			<div class="tenant-onboarding__go-live">
				<h3>{{ t('dossiq', 'Go-live readiness') }}</h3>
				<NcButton
					:disabled="checkingGoLive"
					variant="secondary"
					@click="checkGoLive">
					<template #icon>
						<NcLoadingIcon v-if="checkingGoLive" :size="18" />
						<RocketLaunch v-else :size="18" />
					</template>
					{{ t('dossiq', 'Check readiness') }}
				</NcButton>
				<div v-if="goLiveResult" class="tenant-onboarding__go-live-result">
					<div
						v-if="goLiveResult.ready"
						class="tenant-onboarding__go-live-ready">
						<CheckCircle :size="24" />
						<span>{{ t('dossiq', 'Tenant is ready to go live.') }}</span>
						<NcButton
							variant="primary"
							:disabled="activating"
							@click="activate">
							<template #icon>
								<NcLoadingIcon v-if="activating" :size="18" />
								<Power v-else :size="18" />
							</template>
							{{ t('dossiq', 'Activate tenant') }}
						</NcButton>
					</div>
					<div v-else class="tenant-onboarding__go-live-blocked">
						<AlertCircle :size="24" />
						<div>
							<strong>{{ t('dossiq', 'Not ready. Missing:') }}</strong>
							<ul class="tenant-onboarding__missing">
								<li v-for="m in goLiveResult.missing || []" :key="m">
									{{ m }}
								</li>
							</ul>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
} from '@nextcloud/vue'
import AccountTie from 'vue-material-design-icons/AccountTie.vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import Check from 'vue-material-design-icons/Check.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import CircleOutline from 'vue-material-design-icons/CircleOutline.vue'
import Power from 'vue-material-design-icons/Power.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import RocketLaunch from 'vue-material-design-icons/RocketLaunch.vue'

const STEP_LABELS = {
	tenant_provisioning: 'Tenant provisioning',
	mandate_validation: 'Mandate validation',
	contract_signature: 'Contract signature',
	admin_account: 'Admin account creation',
	zaaktype_seed: 'Zaaktype configuration',
	branding: 'Tenant branding',
	welcome_email: 'Welcome email',
}

/**
 * The url of one onboarding route of a tenant.
 *
 * @param {string} tenantId The tenant (OpenRegister organisation) uuid.
 * @param {string} path The route below `/onboarding/`, already encoded.
 * @return {string} The url.
 */
function onboardingUrl(tenantId, path) {
	return generateUrl(
		'/apps/dossiq/api/saas/tenants/'
			+ encodeURIComponent(tenantId)
			+ '/onboarding/'
			+ path,
	)
}

/**
 * What to say about a failed request: the server's message, the error's own,
 * or the fallback sentence.
 *
 * @param {object} error The failure.
 * @param {string} fallback The sentence when neither says anything.
 * @return {string} The message.
 */
function failureMessage(error, fallback) {
	return error?.response?.data?.message || error.message || fallback
}

/**
 * The tenant options from OpenRegister's organisation list: a bare list or a
 * `results` page, keeping the organisations that have a uuid.
 *
 * @param {Array|object} data The response body.
 * @return {Array<{id: string, label: string}>} The options.
 */
function tenantOptionsFrom(data) {
	const list = Array.isArray(data) ? data : data?.results || []
	return list
		.filter((org) => org && org.uuid)
		.map((org) => ({
			id: org.uuid,
			label: org.name || org.slug || org.uuid,
		}))
}

/**
 * The go-live readiness the server returned inline, if any.
 *
 * @param {object|null} data The progress response body.
 * @return {object|null} The readiness, or null.
 */
function reportedGoLive(data) {
	return data?.goLive || data?.readiness || null
}

export default {
	name: 'TenantOnboardingTab',
	components: {
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		Refresh,
		RocketLaunch,
		CheckCircle,
		CircleOutline,
		AlertCircle,
		Power,
		Check,
		AccountTie,
	},

	data() {
		return {
			loading: false,
			error: null,
			tenantOptions: [],
			tenantId: '',
			progress: null,
			markingStep: '',
			goLiveResult: null,
			checkingGoLive: false,
			activating: false,
		}
	},

	computed: {
		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		selectedTenant() {
			return this.tenantOptions.find((o) => o.id === this.tenantId) || null
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		steps() {
			if (!this.progress) return []
			return this.progress.steps || this.progress.tasks || []
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		totalSteps() {
			return this.steps.length || 7
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		completedSteps() {
			return this.steps.filter((s) => s.status === 'completed').length
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		progressPercent() {
			if (!this.totalSteps) return 0
			return Math.round((this.completedSteps / this.totalSteps) * 100)
		},
	},

	mounted() {
		this.loadTenants()
	},

	methods: {
		t,
		/**
		 * Human-readable label for an onboarding step.
		 *
		 * @param {string} step The step key.
		 * @return {string} The translated label, falling back to the key.
		 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md
		 */
		stepLabel(step) {
			return t('dossiq', STEP_LABELS[step] || step)
		},

		/**
		 * Switch the section to another tenant and reload its progress.
		 *
		 * @param {object|null} opt The selected tenant option, or null to clear.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md
		 */
		onTenantChange(opt) {
			this.tenantId = opt ? opt.id : ''
			this.progress = null
			this.goLiveResult = null
			if (this.tenantId) this.loadProgress()
		},

		/**
		 * List the tenants to onboard: OpenRegister's organisations.
		 *
		 * A tenant is an OpenRegister Organisation, and its uuid is the tenant
		 * id the onboarding routes take. dossiq's own tenant list retired
		 * with the tenant admin store.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/specs/tenant-organisation-boundary/spec.md
		 */
		async loadTenants() {
			this.loading = true
			try {
				const res = await axios.get(
					generateUrl('/apps/openregister/api/organisations'),
				)
				this.tenantOptions = tenantOptionsFrom(res.data)
			} catch (e) {
				this.error = failureMessage(e, t('dossiq', 'Failed to load tenants'))
			} finally {
				this.loading = false
			}
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		async loadProgress() {
			if (!this.tenantId) return
			this.loading = true
			this.error = null
			try {
				const res = await axios.get(onboardingUrl(this.tenantId, 'progress'))
				this.progress = res.data || null
			} catch (e) {
				await this.recoverProgress(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * After a failed progress read: initialise a tenant that has none yet
		 * (404), else name the failure.
		 *
		 * @param {object} e The failure.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md
		 */
		async recoverProgress(e) {
			if (e?.response?.status === 404) {
				// Not initialised yet — offer to init.
				await this.initialise()
				return
			}
			this.error = failureMessage(e, t('dossiq', 'Failed to load progress'))
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		async initialise() {
			try {
				await axios.post(onboardingUrl(this.tenantId, 'initialise'))
				const res = await axios.get(onboardingUrl(this.tenantId, 'progress'))
				this.progress = res.data
			} catch (e) {
				this.error = failureMessage(e, t('dossiq', 'Failed to initialise'))
			}
		},

		/**
		 * Mark one onboarding step complete for the selected tenant.
		 *
		 * @param {string} step The step key to complete.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md
		 */
		async markComplete(step) {
			this.markingStep = step
			try {
				await axios.post(
					onboardingUrl(
						this.tenantId,
						encodeURIComponent(step) + '/complete',
					),
				)
				await this.loadProgress()
			} catch (e) {
				this.error = failureMessage(
					e,
					t('dossiq', 'Failed to mark step complete'),
				)
			} finally {
				this.markingStep = ''
			}
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		async checkGoLive() {
			this.checkingGoLive = true
			try {
				const res = await axios.get(
					onboardingUrl(this.tenantId, 'progress'),
					{ params: { check: 'go-live' } },
				)
				this.goLiveResult = reportedGoLive(res.data) || this.derivedGoLive()
			} catch (e) {
				this.error = failureMessage(e, t('dossiq', 'Go-live check failed'))
			} finally {
				this.checkingGoLive = false
			}
		},

		/**
		 * Go-live readiness derived from the steps, for a backend that does
		 * not return it inline: ready once every step is completed.
		 *
		 * @return {{ready: boolean, missing: Array<string>}} The readiness.
		 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md
		 */
		derivedGoLive() {
			const ready = this.completedSteps === this.totalSteps
			return {
				ready,
				missing: ready ? [] : [t('dossiq', 'Open onboarding steps')],
			}
		},

		/** @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md */
		async activate() {
			this.activating = true
			try {
				await axios.post(onboardingUrl(this.tenantId, 'activate'))
				await this.loadProgress()
				await this.checkGoLive()
			} catch (e) {
				this.error = failureMessage(e, t('dossiq', 'Activate failed'))
			} finally {
				this.activating = false
			}
		},
	},
}
</script>

<style scoped>
/* A section of the admin card: no frame of its own. The tenant field and
   Refresh stack at the content edge, as board DqAdminAdvanced draws them. */
.tenant-onboarding {
	padding: 0;
}

.tenant-onboarding__header {
	margin-bottom: 16px;
}

.tenant-onboarding__controls {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 16px;
	max-width: 560px;
}

.tenant-onboarding__controls > :first-child {
	align-self: stretch;
}

.tenant-onboarding__progress {
	display: flex;
	align-items: center;
	gap: 12px;
	margin: 12px 0 16px 0;
}

.tenant-onboarding__progress-bar {
	flex: 1;
	height: 10px;
	background: var(--color-background-dark);
	border-radius: 5px;
	overflow: hidden;
}

.tenant-onboarding__progress-bar-fill {
	height: 100%;
	background: var(--color-success);
	transition: width 0.3s ease-out;
}

.tenant-onboarding__progress-label {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.tenant-onboarding__steps {
	list-style: none;
	padding: 0;
	margin: 0 0 20px 0;
}

.tenant-onboarding__step {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 10px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	margin-bottom: 6px;
}

.tenant-onboarding__step--done {
	background: var(--color-background-dark);
	opacity: 0.7;
}

.tenant-onboarding__step-icon {
	color: var(--color-success-text);
}

.tenant-onboarding__step-body {
	flex: 1;
}

.tenant-onboarding__step-title {
	font-weight: 500;
}

.tenant-onboarding__step-meta {
	font-size: 11px;
	color: var(--color-text-maxcontrast);
}

.tenant-onboarding__go-live {
	margin-top: 24px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.tenant-onboarding__go-live-result {
	margin-top: 12px;
}

.tenant-onboarding__go-live-ready {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 12px;
	background: var(--color-success);
	color: var(--color-success-text);
	border-radius: var(--border-radius);
}

.tenant-onboarding__go-live-blocked {
	display: flex;
	gap: 12px;
	padding: 12px;
	background: var(--color-warning);
	color: var(--color-warning-text);
	border-radius: var(--border-radius);
}

.tenant-onboarding__missing {
	margin: 4px 0 0 16px;
	padding: 0;
}

@media (prefers-reduced-motion: reduce) {
	.tenant-onboarding__progress-bar-fill {
		transition: none;
	}
}
</style>
