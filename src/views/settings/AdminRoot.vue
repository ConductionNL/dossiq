<template>
	<CnAdminSettingsShell
		appId="dossiq"
		appName="Dossiq"
		look="board"
		:title="pageTitle"
		docUrl="https://dossiq.conduction.nl/docs/category/admin-guide/"
		:breadcrumbs="breadcrumbs"
		:breadcrumbNote="breadcrumbNote"
		:tabs="adminTabs"
		tabInFragment
		tabStorageKey="dossiq.admin.activeTab"
		tabsVariant="underline"
		:compact="true"
		:descGap="6"
		plainNotes
		:sectionColumns="['general', 'vth'].includes(activeTab) ? 2 : 1"
		:formatters="adminFormatters"
		:showSetup="true"
		:setupSteps="setupSteps"
		lazyTabs
		@tabChange="onTabChange"
		@reimported="onReimported">
		<CnSettingsFieldsSection
			id="section-house-style"
			appId="dossiq"
			:name="t('dossiq', 'House style')"
			:columns="4"
			:wide="true"
			valuesPath="config"
			:fields="houseStyleFields" />

		<CnSettingsFieldsSection
			id="section-texts-and-access"
			appId="dossiq"
			:name="t('dossiq', 'Texts and access')"
			:columns="1"
			valuesPath="config"
			:fields="textsAndAccessFields">
		</CnSettingsFieldsSection>

		<CnSettingsSection
			id="section-working-days"
			:actionsInTitle="true"
			:name="t('dossiq', 'Working days and holidays')">
			<template #actions>
				<NcButton
					variant="secondary"
					data-testid="dossiq-working-days-add"
					@click="$refs.workingCalendar.openAdd()">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('dossiq', 'Add day') }}
				</NcButton>
			</template>
			<CnWorkingCalendarWidget
				ref="workingCalendar"
				:content="workingCalendarContent" />
		</CnSettingsSection>

		<!-- DqSettingsGeneral: the working calendar sits beside Texts and access; the long list of
		     notification texts follows across the whole width, two fields a row. -->
		<CnSettingsFieldsSection
			id="section-notification-texts"
			appId="dossiq"
			:name="t('dossiq', 'Notification texts')"
			:columns="2"
			:wide="true"
			valuesPath="config"
			:fields="notificationTextFields" />

		<!-- DqSettingsGeneral 'Tekst per melding': the instance-wide text of each resident notice
		     (instance-notice-texts), full width under the notification texts. -->
		<CnSettingsSection
			id="section-resident-notice-texts"
			:wide="true"
			:name="t('dossiq', 'Resident notice texts')"
			:description="
				t(
					'dossiq',
					'The text a resident receives for each notice from the case. Keys in braces are filled in from the case; an unknown key is refused on save, with its name. A case type with its own message template on a moment keeps its template.',
				)
			">
			<WhenNearView
				data-section="section-resident-notice-texts"
				placeholderHeight="360px">
				<ResidentNoticeTexts />
			</WhenNearView>
		</CnSettingsSection>

		<template #tab-system>
			<CnRegisterMapping
				id="section-configuration"
				:name="t('dossiq', 'Configuration')"
				:description="
					t(
						'dossiq',
						'Which register Dossiq stores cases in, and with which schemas.',
					)
				"
				docUrl="https://dossiq.conduction.nl/docs/category/admin-guide/"
				boardLayout="selects"
				:groups="registerGroups"
				:configuration="registerConfiguration"
				:saving="registerSaving"
				:saveButtonText="t('dossiq', 'Save')"
				@save="saveRegisterMapping" />

			<CnSettingsFieldsSection
				id="section-menu-structure"
				appId="dossiq"
				:name="t('dossiq', 'Menu structure')"
				:description="
					t('dossiq', 'How much the menu shows. Simple is the default.')
				"
				valuesPath="config"
				:autoSave="true"
				:savedMessage="
					t(
						'dossiq',
						'Saved. People see the change the next time they open Dossiq.',
					)
				"
				:fields="menuStructureFields" />

			<CnSettingsFieldsSection
				id="section-background-service-account"
				:name="t('dossiq', 'Background service account')"
				:description="
					t(
						'dossiq',
						'The account Dossiq works as while nobody is signed in, such as for term monitoring and fetching mail.',
					)
				"
				url="/apps/dossiq/api/settings/background-service-account"
				:reloadAfterSave="true"
				:saveLabel="t('dossiq', 'Use this account')"
				saveVariant="secondary"
				:saveInline="true"
				:savedMessage="t('dossiq', 'Background jobs now save as {userId}.')"
				:fields="backgroundAccountFields" />

			<CnSettingsFieldsSection
				id="section-widget-audience"
				:name="t('dossiq', 'Dashboard widgets')"
				:description="
					t(
						'dossiq',
						'Which groups see each Dossiq widget on the dashboard. An administrator outside the groups does not see it either.',
					)
				"
				:url="widgetAudienceUrl"
				:saveAll="true"
				:saveLabel="t('dossiq', 'Save')"
				:savedMessage="
					t(
						'dossiq',
						'Saved. The widgets follow the new groups the next time the dashboard is opened.',
					)
				"
				:fields="widgetAudienceFields" />

			<!-- Below the fold: reads its settings when the reader scrolls towards it (2.3). -->
			<WhenNearView data-section="section-mailbox" placeholderHeight="560px">
				<CnSettingsFieldsSection
					id="section-mailbox"
					:name="t('dossiq', 'Case email: shared mailbox')"
					:description="
						t(
							'dossiq',
							'Mail to the shared mailbox comes in as a case or on an existing case.',
						)
					"
					url="/apps/dossiq/api/settings/email"
					:columns="2"
					:saveAll="true"
					:hintsToggle="true"
					:saveLabel="t('dossiq', 'Save')"
					:savedMessage="t('dossiq', 'Mailbox settings saved.')"
					:fields="sharedMailboxFields" />
			</WhenNearView>

			<CnSettingsFieldsSection
				id="section-ai"
				:name="t('dossiq', 'AI-assisted processing')"
				:description="
					t(
						'dossiq',
						'Summarise, classify and anonymise with a language model you choose.',
					)
				"
				url="/apps/dossiq/api/ai/settings"
				:columns="2"
				valuesPath="settings"
				saveMethod="POST"
				:autoSave="true"
				:fields="aiFields" />

			<!-- Below the fold: reads its settings when the reader scrolls towards it (2.3). -->
			<WhenNearView
				data-section="section-consultation"
				placeholderHeight="320px">
				<CnSettingsFieldsSection
					id="section-consultation"
					appId="dossiq"
					:name="t('dossiq', 'Consultation management')"
					:description="
						t(
							'dossiq',
							'Standards for advice requests to other departments and organisations.',
						)
					"
					docUrl="https://dossiq.conduction.nl/docs/n8n-consultation-workflows"
					:columns="2"
					valuesPath="config"
					:saveLabel="t('dossiq', 'Save')"
					:fields="consultationFields" />
			</WhenNearView>

			<CnSettingsSection
				id="section-search-index"
				:name="t('dossiq', 'Search index')"
				:description="
					t(
						'dossiq',
						'Cases, documents and contacts in the Dossiq search bar.',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<SearchIndexTab v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>
		</template>

		<template #tab-integrations>
			<CnSettingsSection
				id="section-connections"
				:name="t('dossiq', 'Integrations')"
				:description="
					t(
						'dossiq',
						'A connection stays off until you choose a source. Off means: not one request goes outside. The rows come from one dossiq file, in this order; integriq keeps them in its register and measures the status. A row without Settings has nothing to set here.',
					)
				">
				<div
					v-if="ownerApps.integriq"
					class="dq-settings-action-row cn-settings-row-actions">
					<NcButton
						:href="integriqConnectionsUrl"
						variant="secondary"
						data-testid="dossiq-add-connection">
						{{ t('dossiq', 'Add connection in integriq') }}
					</NcButton>
					<span class="dq-settings-action-row__note">
						{{
							t(
								'dossiq',
								"Opens integriq, Connections, filtered on app dossiq. There is no general Add button, and dossiq's app menu shows no Integrations.",
							)
						}}
					</span>
				</div>
				<NcNoteCard v-if="!ownerApps.integriq" type="info">
					{{ appNotInstalledNote('integriq') }}
				</NcNoteCard>
				<CnWidgetObjectTable
					v-else
					:hideWrapper="true"
					:source="connectionsSource"
					:sortable="true"
					:filterable="true"
					:columns="connectionColumns"
					:emptyText="
						t(
							'dossiq',
							'No connections reported yet. They appear once integriq has read dossiq\'s declaration.',
						)
					">
					<template #row-actions="{ row }">
						<CnRowActions
							v-if="row.settingsUrl"
							:actions="connectionRowActions"
							:row="row" />
					</template>
				</CnWidgetObjectTable>
			</CnSettingsSection>

			<CnSettingsFieldsSection
				id="section-kadaster"
				appId="dossiq"
				:name="t('dossiq', 'Set up Kadaster (BRK) and WOZ')"
				:openedFrom="t('dossiq', 'Kadaster (BRK) and WOZ')"
				:description="
					t(
						'dossiq',
						'Off until you choose a source. Off means: no request goes outside.',
					)
				"
				:columns="3"
				valuesPath="config"
				:fields="kadasterFields" />

			<CnSettingsSection
				id="section-dependency-apps"
				:name="t('dossiq', 'Apps dossiq needs and apps dossiq works with')"
				:description="
					t(
						'dossiq',
						'Named by their product name, looked up by their app id. Needed: Openregister and Integriq. Works alongside: Filinq, Pipelinq, Portaliq, Humaniq.',
					)
				">
				<DependencyAppsList />
			</CnSettingsSection>

			<CnSettingsSection
				id="section-term-definitions"
				:actionsInTitle="true"
				:footerLink="{
					label: t('dossiq', 'All term definitions'),
					href: allTermDefinitionsUrl,
				}"
				:name="t('dossiq', 'Term definitions (Awb)')"
				:description="
					t(
						'dossiq',
						'One table for every statutory term. A new version gets a new row; the old one keeps applying to cases that started under it.',
					)
				"
				:loading="!storesReady">
				<template v-if="storesReady" #actions>
					<span class="cn-settings-row-actions">
						<NcButton
							variant="secondary"
							data-testid="dossiq-add-term-definition"
							@click="$refs.termSummary.openNew()">
							{{ t('dossiq', 'Add definition') }}
						</NcButton>
					</span>
				</template>
				<DeadlineDefinitionsTab
					v-if="storesReady"
					ref="termSummary"
					:summary="true" />
			</CnSettingsSection>

			<div class="dq-settings-pair cn-settings-cards">
				<CnSettingsFieldsSection
					id="section-queue-order"
					appId="dossiq"
					:name="t('dossiq', 'Urgency in the queue')"
					:description="
						t(
							'dossiq',
							'Decides the order of the team queue and Assigned to me. Save sends only what changed; an unchanged form sends nothing.',
						)
					"
					:columns="2"
					valuesPath="config"
					:fields="queueOrderFields" />

				<CnSettingsSection
					id="section-search-index-run"
					:name="t('dossiq', 'Search index')"
					:description="
						t(
							'dossiq',
							'Search index maintenance runs as a background job. This shows when it last ran.',
						)
					">
					<SearchIndexFacts variant="run" />
				</CnSettingsSection>
			</div>

			<CnSettingsSection
				id="section-woo-refusal-grounds"
				:actionsInTitle="true"
				:name="t('dossiq', 'Woo refusal grounds')"
				:description="
					t(
						'dossiq',
						'The grounds on which a Woo request is refused in whole or in part. Every change to this list is recorded.',
					)
				">
				<template #actions>
					<span class="cn-settings-row-actions">
						<NcButton
							:href="wooRefusalGroundsUrl"
							variant="secondary"
							data-testid="dossiq-add-refusal-ground">
							{{ t('dossiq', 'Add ground') }}
						</NcButton>
					</span>
				</template>
				<CnWidgetObjectTable
					:hideWrapper="true"
					:source="wooRefusalGroundSource"
					:columns="wooRefusalGroundColumns"
					:emptyText="t('dossiq', 'No refusal grounds yet.')" />
			</CnSettingsSection>
		</template>

		<template #tab-mail>
			<CnSettingsSection
				id="section-mail-intake"
				:name="t('dossiq', 'Mail to cases')"
				:description="
					t(
						'dossiq',
						'Every mail the shared mailbox took in, and the case it went to or why it was skipped. The mailbox itself is set up under General.',
					)
				">
				<NcButton :href="mailIntakeLogUrl" variant="secondary">
					{{ t('dossiq', 'View the mail intake log') }}
				</NcButton>
			</CnSettingsSection>
		</template>

		<template #tab-map-layers>
			<CnSettingsSection
				id="section-map-layers"
				:name="t('dossiq', 'Map layers')"
				:description="
					t(
						'dossiq',
						'The WMS and WMTS layers the case map and the location fields offer. Each layer is a record you add, order and switch on in the map layers list.',
					)
				">
				<NcButton :href="mapLayersUrl" variant="secondary">
					{{ t('dossiq', 'Open the map layers') }}
				</NcButton>
			</CnSettingsSection>
		</template>

		<template v-for="pkg in packageTabs" :key="pkg.id" #[`tab-${pkg.id}`]>
			<!-- The generic package lists lead every package's tab; on VTH they
			     follow the sections DqVthSettings draws, which already show the
			     fee rules, checklists, DSO links and (in the last band) flows. -->
			<PackageAdminTab v-if="pkg.id !== 'vth'" :pkg="pkg" />
			<template v-if="pkg.id === 'vth'">
				<CnSettingsSection
					id="section-intake-activities"
					:actionsInTitle="true"
					:wide="true"
					:name="t('dossiq', 'Activities from the Omgevingsloket')"
					:description="
						t(
							'dossiq',
							'An application from the DSO becomes a case of the linked case type.',
						)
					"
					:footerLink="
						ownerApps.integriq
							? {
									label: t(
										'dossiq',
										'Manage the links in integriq',
									),
									href: integriqAdminUrl,
								}
							: null
					">
					<template v-if="ownerApps.integriq" #actions>
						<NcButton :href="integriqAdminUrl" variant="secondary">
							<template #icon>
								<OpenInNew :size="20" />
							</template>
							{{ t('dossiq', 'Link activity') }}
						</NcButton>
					</template>
					<NcNoteCard v-if="!ownerApps.integriq" type="info">
						{{ appNotInstalledNote('integriq') }}
					</NcNoteCard>
					<CnWidgetObjectTable
						v-else
						:hideWrapper="true"
						:endpointSource="intakeActivitySource"
						:rowClass="[
							{
								when: { field: 'unmapped', value: true },
								class: 'dq-dso-activity--unmapped',
							},
						]"
						:sortable="true"
						:filterable="true"
						:columns="intakeActivityColumns"
						:emptyText="t('dossiq', 'No activities linked yet.')" />
				</CnSettingsSection>

				<CnSettingsSection
					id="section-fee-schedules"
					:actionsInTitle="true"
					:wide="true"
					:name="t('dossiq', 'Fee rules')"
					:description="
						t('dossiq', 'Loaded at installation; adjusted per year.')
					"
					:footerLink="
						ownerApps.shillinq
							? {
									label: t('dossiq', 'Manage fees in shillinq'),
									href: feeSchedulesUrl,
								}
							: null
					">
					<template v-if="ownerApps.shillinq" #actions>
						<NcButton :href="feeSchedulesUrl" variant="secondary">
							<template #icon>
								<OpenInNew :size="20" />
							</template>
							{{ t('dossiq', 'Add rule') }}
						</NcButton>
					</template>
					<NcNoteCard v-if="!ownerApps.shillinq" type="info">
						{{ appNotInstalledNote('shillinq') }}
					</NcNoteCard>
					<CnWidgetObjectTable
						v-else
						:hideWrapper="true"
						:source="feeScheduleSource"
						:sortable="true"
						:filterable="true"
						:columns="feeScheduleColumns"
						:emptyText="t('dossiq', 'No fee rules for dossiq yet.')" />
				</CnSettingsSection>

				<div class="dq-settings-trio cn-settings-cards">
					<CnSettingsSection
						:actionsInTitle="true"
						:name="t('dossiq', 'Inspection checklists')"
						:loading="!storesReady">
						<template v-if="storesReady" #actions>
							<NcButton variant="secondary" @click="openNewChecklist">
								<template #icon>
									<Plus :size="20" />
								</template>
								{{ t('dossiq', 'Add checklist') }}
							</NcButton>
						</template>
						<ChecklistTemplatesTab
							v-if="storesReady"
							ref="checklists"
							:hideAddButton="true" />
					</CnSettingsSection>

					<CnSettingsSection
						id="section-advice"
						:name="t('dossiq', 'Advice and advisers')"
						:description="
							t(
								'dossiq',
								'An advice request makes a task for the adviser and puts the request on the case timeline.',
							)
						">
						<AdviceSettingsFacts />
					</CnSettingsSection>

					<CnSettingsSection
						id="section-publications"
						:name="t('dossiq', 'Public notices')"
						:description="
							t(
								'dossiq',
								'After the decision dossiq writes the publication text and watches the objection period.',
							)
						">
						<SettingsFactsList :rows="publicationRows" />
					</CnSettingsSection>

					<CnSettingsSection
						id="section-enforcement-strategy"
						:name="t('dossiq', 'Enforcement strategy')">
						<!-- The lhs-matrix package keeps one active matrix; an instance
					     that already holds two (dossiq#6031) says so here, as the
					     facts above show only one of them. -->
						<NcNoteCard
							v-if="activeMatrixCount > 1"
							type="warning"
							data-testid="enforcement-two-active">
							{{
								t(
									'dossiq',
									'More than one enforcement matrix is active, and the recommendation reads only one of them. Earlier versions lists them all: keep only one active.',
								)
							}}
						</NcNoteCard>
						<CnFactsWidget :content="enforcementMatrixFacts" />
						<CnFactsWidget
							data-testid="enforcement-decision-table"
							:content="enforcementDecisionTableFacts" />
						<p>
							<a
								href="#section-enforcement-strategy"
								role="button"
								class="dq-text-link"
								data-testid="enforcement-earlier-versions"
								:aria-expanded="String(showEarlierMatrices)"
								@click.prevent="
									showEarlierMatrices = !showEarlierMatrices
								">
								{{
									showEarlierMatrices
										? t('dossiq', 'Hide earlier versions')
										: t('dossiq', 'Earlier versions')
								}}
							</a>
						</p>
						<CnWidgetObjectTable
							v-if="showEarlierMatrices"
							:hideWrapper="true"
							:source="enforcementMatrixSource"
							:columns="enforcementMatrixColumns"
							:emptyText="t('dossiq', 'No enforcement matrix yet.')" />
					</CnSettingsSection>
				</div>

				<!-- Board DqVthSettings, card Toezichtplan: the editor the plan page's
			     'Set categories and capacity' opens (supervision-plan-page). -->
				<CnSettingsSection
					id="section-supervision-plan"
					:wide="true"
					:name="t('dossiq', 'Supervision plan')"
					:description="
						t(
							'dossiq',
							'Per year the capacity in hours and the categories with their planned inspections.',
						)
					"
					:footerLink="{
						label: t('dossiq', 'Go to the supervision plan'),
						href: supervisionPlanPageUrl,
					}">
					<PlanCategoriesSettings />
				</CnSettingsSection>

				<CnSettingsSection
					id="section-package-workflows"
					:wide="true"
					:name="t('dossiq', 'Workflows, preview and DSO mapping')"
					:description="
						t(
							'dossiq',
							'The VTH workflows with version and state, the checklist as the phone shows it, and the mapping of DSO fields with what could not be mapped.',
						)
					">
					<PackageWorkflowsBand
						:pkg="pkg"
						:integriqUrl="ownerApps.integriq ? integriqAdminUrl : ''" />
				</CnSettingsSection>

				<PackageAdminTab :pkg="pkg" />
			</template>
		</template>

		<template #tab-substitution>
			<CnSettingsSection
				id="section-substitution"
				:name="t('dossiq', 'Substitution')"
				:description="
					t(
						'dossiq',
						'Who takes over the cases of an absent handler, and the bulk reassignment of their work.',
					)
				">
				<SubstitutionAdmin />
			</CnSettingsSection>
		</template>

		<template #tab-advanced>
			<CnSettingsSection
				id="section-zgw"
				:name="t('dossiq', 'ZGW API connection')"
				:description="
					t(
						'dossiq',
						'Configure property mappings between English OpenRegister fields and Dutch ZGW API fields',
					)
				"
				:loading="!storesReady">
				<ZgwMappingSettings v-if="storesReady" />
			</CnSettingsSection>

			<CnSettingsFieldsSection
				id="section-kcc"
				appId="dossiq"
				:name="t('dossiq', 'KCC-werkplek integration')"
				:description="
					t(
						'dossiq',
						'Burger identification, case-voorblad limits, sentiment trigger words, and belplan overflow thresholds for the KCC contact-center bridge.',
					)
				"
				:columns="2"
				valuesPath="config"
				:saveLabel="t('dossiq', 'Save KCC settings')"
				:fields="contactCentreFields" />

			<CnSettingsSection
				id="section-search-index-rows"
				:name="t('dossiq', 'Search index')"
				:description="
					t(
						'dossiq',
						'The state of OpenRegister\'s search index, read on opening. Dossiq keeps none of it itself.',
					)
				">
				<WhenNearView>
					<SearchIndexFacts variant="rows" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsSection
				id="section-dmn"
				:name="t('dossiq', 'Decision tables (DMN)')"
				:loading="!storesReady">
				<p class="dq-settings-body-text">
					{{
						t(
							'dossiq',
							'Decision tables live in the decision-tables register of OpenRegister. Dossiq stores its own tables there under keys that start with dossiq. and evaluates them from workflow steps and the enforcement recommendation. Open OpenRegister to read or change a table.',
						)
					}}
				</p>
			</CnSettingsSection>

			<CnSettingsFieldsSection
				id="section-financial"
				appId="dossiq"
				:name="t('dossiq', 'Financial integration: dwangsom callback')"
				:description="
					t(
						'dossiq',
						'Configure the shared secret used to validate ERP payment-confirmation callbacks for dwangsom (penalty payment) uitbetalingen.',
					)
				"
				:detailedDescription="
					t(
						'dossiq',
						'Configure the shared secret used to validate the X-Procest-Signature HMAC-SHA256 header on the public dwangsom payment-confirmation callback ({endpoint}). Without a configured secret, every callback request is rejected (HTTP 401). An unconfigured secret is never treated as an implicit pass.',
						{ endpoint: '/apps/dossiq/api/dwangsom/payment-callback' },
					)
				"
				valuesPath="config"
				:fields="paymentCallbackFields" />

			<CnSettingsSection
				id="section-stuf"
				:name="t('dossiq', 'StUF-ZKN endpoints')"
				:description="
					t(
						'dossiq',
						'Outbound StUF-ZKN/BG zaaksysteem endpoints per gemeente, with per-endpoint circuit-breaker health. Endpoints, WSSE credentials and mTLS certificates are managed by the platform operator.',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<StufEndpoints v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsSection
				:name="t('dossiq', 'StUF-ZKN audit log')"
				:description="
					t(
						'dossiq',
						'Per-call audit log for outbound and inbound StUF SOAP envelopes (full XML, HTTP status, duration, retry history).',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<StufAuditLog v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsFieldsSection
				id="section-store"
				:name="t('dossiq', 'Marketplace registry')"
				:description="
					t(
						'dossiq',
						'Connect the OpenRegister instance the Marketplace page browses. Without one, dossiq stays offline and shows only its own templates.',
					)
				"
				url="/apps/dossiq/api/store/settings"
				:saveLabel="t('dossiq', 'Save marketplace settings')"
				:fields="storeRegistryFields" />

			<CnSettingsSection
				id="section-first-run"
				:name="t('dossiq', 'First run')"
				:description="
					t(
						'dossiq',
						'What this instance still needs before it can take a case. Reported, never required. Repair the register with the Re-import configuration button.',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<FirstRunTab v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsSection
				id="section-prerequisites"
				:name="t('dossiq', 'Prerequisites')"
				:description="
					t(
						'dossiq',
						'What dossiq needs to run, and what this instance has. Read live, every time you open this page.',
					)
				">
				<PrerequisitesTab />
			</CnSettingsSection>

			<CnSettingsSection
				id="section-shipped-configuration"
				:name="t('dossiq', 'What shipped with dossiq')"
				:description="
					t(
						'dossiq',
						'Every case type, status, result and role dossiq seeded, and whether you changed it since. A newer shipped version is offered per object and never overwrites a change you made.',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<ShippedConfiguration v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsSection
				:name="t('dossiq', 'Tenant onboarding')"
				:description="
					t(
						'dossiq',
						'Track a tenant through the seven onboarding steps, run the go-live readiness check and activate the tenant. One-time setup, so it belongs here rather than in the daily navigation.',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<TenantOnboardingTab v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsSection
				:name="t('dossiq', 'Case type management')"
				:description="
					t(
						'dossiq',
						'Case types, with their statuses, fields, messages and workflow, are managed on the Case types page.',
					)
				">
				<NcButton :href="caseTypesUrl" variant="secondary">
					{{ t('dossiq', 'Open the case types') }}
				</NcButton>
			</CnSettingsSection>

			<CnSettingsSection
				id="section-term-definitions-all"
				:name="t('dossiq', 'AWB term definitions')"
				:description="
					t(
						'dossiq',
						'Configure statutory term definitions per zaaktype for AWB termijnbewaking (legal basis, duration, validity). Versioning is enforced on save.',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<DeadlineDefinitionsTab v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<CnSettingsFieldsSection
				id="section-queue-urgency"
				appId="dossiq"
				:name="t('dossiq', 'Queue urgency')"
				:description="
					t(
						'dossiq',
						'When a case counts as critical or almost due, and how much priority and time lying still weigh in the order.',
					)
				"
				:detailedDescription="
					t(
						'dossiq',
						'Decides the order of the cases assigned to someone. A case type can set the two thresholds itself.',
					)
				"
				:columns="2"
				valuesPath="config"
				:fields="queueUrgencyFields" />

			<CnSettingsSection
				id="section-role-acts"
				:name="t('dossiq', 'What each role may do')"
				:description="
					t(
						'dossiq',
						'The groups dossiq creates, with what membership allows. A member who holds only that role is refused anything not listed.',
					)
				">
				<table class="dq-role-acts" data-testid="dossiq-role-acts">
					<thead>
						<tr>
							<th scope="col">
								{{ t('dossiq', 'Group') }}
							</th>
							<th scope="col">
								{{ t('dossiq', 'Allows') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in roleActRows" :key="row.group">
							<th scope="row">
								<code>{{ row.group }}</code>
							</th>
							<td>
								<ul class="dq-role-acts__list">
									<li v-for="act in row.acts" :key="act">
										{{ act }}
									</li>
								</ul>
							</td>
						</tr>
					</tbody>
				</table>
			</CnSettingsSection>

			<CnSettingsSection
				:name="t('dossiq', 'Mandate matrix: administration')"
				:description="
					t(
						'dossiq',
						'Configure mandate decisions, organisational roles, role assignments, and import legacy mandate exports',
					)
				"
				:loading="!storesReady">
				<WhenNearView>
					<DelegationMatrixTab v-if="storesReady" />
				</WhenNearView>
			</CnSettingsSection>

			<!-- Board DqAdminAdvanced 'Adviesinstanties': the advisory bodies as
			     OpenRegister objects, searched on name or specialisation, added and
			     edited here (advisory-bodies-in-the-admin-settings). -->
			<CnSettingsSection
				id="section-advisory-bodies"
				:name="t('dossiq', 'Advisory bodies')"
				:description="
					t(
						'dossiq',
						'Departments and outside bodies that can receive an advice request. Each body is an object in OpenRegister; when asking for advice, a handler searches here by name or specialisation.',
					)
				">
				<WhenNearView>
					<AdvisoryBodiesTable />
				</WhenNearView>
			</CnSettingsSection>

			<!-- Below the fold: reads its settings when the reader scrolls towards it (2.3). -->
			<WhenNearView data-section="section-archival" placeholderHeight="200px">
				<CnSettingsFieldsSection
					id="section-archival"
					:name="t('dossiq', 'Archiving')"
					:description="
						t(
							'dossiq',
							'How often a reviewer is reminded of the archival decisions they hold. The setting lives in OpenRegister, which runs the archiving process; dossiq keeps no copy of it.',
						)
					"
					url="/apps/openregister/api/settings/archival"
					saveMethod="POST"
					:fields="archivalFields" />
			</WhenNearView>

			<CnSettingsFieldsSection
				id="section-woo-reports"
				appId="dossiq"
				:name="t('dossiq', 'Woo review reports')"
				:description="
					t(
						'dossiq',
						'Choose which Woo review reports your organisation uses, and who may read the throughput per reviewer.',
					)
				"
				:detailedDescription="
					t(
						'dossiq',
						'Both reports are off until you switch them on. The throughput report counts what each reviewer did per day, so only the group you name may read it.',
					)
				"
				valuesPath="config"
				:fields="reviewReportFields" />

			<!-- DqAdminAdvanced 'Privacy: datalekken' (admin-privacy-breaches, DECISIONS 2026-12-07T05:35:51Z (a)):
			     the register itself lives on the in-app page the privacy role reads; the admin tab links to it. -->
			<CnSettingsSection
				id="section-privacy-breaches"
				:name="t('dossiq', 'Privacy: data breaches')"
				:description="
					t(
						'dossiq',
						'The data breach register is kept in Dossiq itself, where people with the privacy permission record, follow and export breaches.',
					)
				">
				<NcButton
					:href="breachRegisterUrl"
					variant="secondary"
					data-testid="dossiq-breach-register-link">
					{{ t('dossiq', 'Open the data breach register') }}
				</NcButton>
			</CnSettingsSection>

			<!-- DqAdminAdvanced 'Verwerkingen (FG)' (admin-processing-register, DECISIONS 2026-12-07T05:35:51Z (a)):
			     the overview lives on the in-app page the DPO reads; the admin tab links to it. -->
			<CnSettingsSection
				id="section-processing-register"
				:name="t('dossiq', 'Processing (DPO)')"
				:description="
					t(
						'dossiq',
						'The processing overview for the data protection officer is kept in Dossiq itself, where the DPO role reads the catalogue, classifies processing and exports a subject access request.',
					)
				">
				<NcButton
					:href="processingRegisterUrl"
					variant="secondary"
					data-testid="dossiq-processing-register-link">
					{{ t('dossiq', 'Open the processing register') }}
				</NcButton>
			</CnSettingsSection>

			<!-- Board DqAdminAdvanced, last card: 'Rolset van de gemeente'. -->
			<CnSettingsSection
				id="section-role-set"
				:name="t('dossiq', 'The municipal role set')"
				:description="
					t(
						'dossiq',
						'A shipped set of role types: handler, coordinator, team lead, intake, archive and reader. Dormant until an administrator takes it into use; one act, recorded with who and when.',
					)
				">
				<WhenNearView>
					<MunicipalRoleSetCard />
				</WhenNearView>
			</CnSettingsSection>
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import {
	CnAdminSettingsShell,
	CnFactsWidget,
	CnRegisterMapping,
	CnRowActions,
	CnSettingsFieldsSection,
	CnSettingsSection,
	CnWidgetObjectTable,
	CnWorkingCalendarWidget,
	sharedSettingsRead,
} from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { getCanonicalLocale } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import SubstitutionAdmin from '../admin/SubstitutionAdmin.vue'
import AdviceSettingsFacts from './components/AdviceSettingsFacts.vue'
import AdvisoryBodiesTable from './components/AdvisoryBodiesTable.vue'
import DependencyAppsList from './components/DependencyAppsList.vue'
import MunicipalRoleSetCard from './components/MunicipalRoleSetCard.vue'
import PackageAdminTab from './components/PackageAdminTab.vue'
import PackageWorkflowsBand from './components/PackageWorkflowsBand.vue'
import ResidentNoticeTexts from './components/ResidentNoticeTexts.vue'
import SearchIndexFacts from './components/SearchIndexFacts.vue'
import SettingsFactsList from './components/SettingsFactsList.vue'
import WhenNearView from './components/WhenNearView.vue'
import ShippedConfiguration from './ShippedConfiguration.vue'
import StufAuditLog from './StufAuditLog.vue'
import StufEndpoints from './StufEndpoints.vue'
import ChecklistTemplatesTab from './tabs/ChecklistTemplatesTab.vue'
import DeadlineDefinitionsTab from './tabs/DeadlineDefinitionsTab.vue'
import DelegationMatrixTab from './tabs/DelegationMatrixTab.vue'
import FirstRunTab from './tabs/FirstRunTab.vue'
import PlanCategoriesSettings from './tabs/PlanCategoriesSettings.vue'
import PrerequisitesTab from './tabs/PrerequisitesTab.vue'
import SearchIndexTab from './tabs/SearchIndexTab.vue'
import TenantOnboardingTab from './tabs/TenantOnboardingTab.vue'
import ZgwMappingSettings from './ZgwMappingSettings.vue'
import manifest from '../../manifest.json'
import { adminBootReads, SETTINGS_PATH } from '../../services/adminBootReads.js'
import { fetchAdminTabCounts } from '../../services/adminTabCounts.js'
import { initializeStores } from '../../store/store.js'
import {
	feeRuleBasis,
	feeRuleCalculation,
	feeRuleName,
} from '../../utils/feeRules.js'
import { INTEGRIQ_CONNECTIONS_PATH } from '../../utils/integriqConnections.js'
import { packageTabsOf } from '../../utils/packageAdminTab.js'
import { activityOverviewFormatters } from './activityOverviewFormatters.js'
import {
	aiFields,
	archivalFields,
	backgroundAccountFields,
	CONNECTION_STATUS_TONES,
	consultationFields,
	contactCentreFields,
	houseStyleFields,
	kadasterFields,
	menuStructureFields,
	notificationTextFields,
	paymentCallbackFields,
	queueOrderFields,
	queueUrgencyFields,
	registerMappingGroups,
	reviewReportFields,
	sharedMailboxFields,
	storeRegistryFields,
	textsAndAccessFields,
	WIDGET_AUDIENCE_URL,
	widgetAudienceFields,
} from './adminFields.js'
import {
	publicationRows,
	WOO_REFUSAL_GROUNDS_PATH,
	wooRefusalGroundColumns,
	wooRefusalGroundSource,
} from './adminSettingsBlocks.js'
import { roleActRows } from './roleActs.js'

/**
 * The key of the stored decision table the enforcement recommendation reads
 * (LhsLookupService::DECISION_TABLE, seeded by the lhs-intervention package).
 */
const LHS_DECISION_TABLE = 'dossiq.lhs-intervention'

/**
 * The base an app-relative Nextcloud path goes after: the webroot, plus
 * /index.php on an instance without pretty URLs.
 *
 * @return {string} The base, without a trailing slash.
 */
export function connectionUrlBase() {
	return generateUrl('/').replace(/\/$/, '')
}

/**
 * Where a connection's settings open. connections.json declares an
 * app-relative path with its ?tab= query and #section- anchor; anything else
 * (an absolute URL, an anchor) is used as it is (#5868).
 *
 * @param {string} url The row's settingsUrl.
 * @return {string} The href.
 */
export function connectionSettingsHref(url) {
	const value = String(url || '')
	return value.startsWith('/') ? `${connectionUrlBase()}${value}` : value
}

/**
 * integriq's generic status lines that tell an administrator nothing: the
 * board shows no line on those rows (#5871).
 *
 * @type {Array<string>}
 */
const SILENT_CONNECTION_MESSAGES = [
	'Not checked yet.',
	'Required settings are filled.',
]

/**
 * Why a connection row is in its state, in the reader's language: the
 * messages dossiq declares are in its catalogue; another text shows as
 * the source wrote it.
 *
 * @param {object} row The connection row.
 * @param {(app: string, text: string) => string} t The app's translate.
 * @return {string} The line, or '' when there is nothing to say.
 */
export function connectionMessage(row, t) {
	const message = String(row?.statusMessage || '').trim()
	if (message === '' || SILENT_CONNECTION_MESSAGES.includes(message)) {
		return ''
	}
	return t('dossiq', message)
}

export default {
	name: 'AdminRoot',
	components: {
		OpenInNew,
		Plus,
		FirstRunTab,
		PrerequisitesTab,
		TenantOnboardingTab,
		CnAdminSettingsShell,
		CnFactsWidget,
		CnRegisterMapping,
		CnRowActions,
		CnSettingsFieldsSection,
		CnSettingsSection,
		CnWidgetObjectTable,
		CnWorkingCalendarWidget,
		ZgwMappingSettings,
		SearchIndexTab,
		ChecklistTemplatesTab,
		PlanCategoriesSettings,
		DeadlineDefinitionsTab,
		DelegationMatrixTab,
		ShippedConfiguration,
		StufEndpoints,
		StufAuditLog,
		NcButton,
		NcNoteCard,
		SubstitutionAdmin,
		AdviceSettingsFacts,
		AdvisoryBodiesTable,
		DependencyAppsList,
		MunicipalRoleSetCard,
		PackageAdminTab,
		PackageWorkflowsBand,
		ResidentNoticeTexts,
		SearchIndexFacts,
		SettingsFactsList,
		WhenNearView,
	},

	/**
	 * The admin page has no CnAppRoot, so it hands the library dossiq's own
	 * translate itself: the setup wizard reads its step copy from the manifest
	 * through `cnTranslate`.
	 *
	 * @return {object} The provided values.
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	provide() {
		return {
			cnTranslate: (key, vars) => this.t('dossiq', key, vars),
			// Cell formatters for the admin tables. A connection's title and
			// description arrive in English from integriq's registry, which
			// stores dossiq's declaration as written.
			cnFormatters: {
				translated: (value) =>
					typeof value === 'string' && value !== ''
						? this.t('dossiq', value)
						: value,

				// A shillinq fee rule: its name, its basis and its calculation in words.
				feeRuleName: (value, row) => feeRuleName(row),
				feeRuleBasis: (value, row) => feeRuleBasis(row),
				feeRuleCalculation: (value, row) =>
					feeRuleCalculation(row, {
						t: (text, vars) => this.t('dossiq', text, vars),
						locale: getCanonicalLocale(),
					}),
			},
		}
	},

	data() {
		return {
			// Cell formatters for the tables on this page, handed to the shell.
			adminFormatters: activityOverviewFormatters,
			storesReady: false,
			registerConfiguration: {},
			registerSaving: false,
			activeTab: 'general',
			tabCounts: {},
			/** Whether the enforcement strategy card shows every matrix version. */
			showEarlierMatrices: false,
			/** How many enforcement matrices are active, read up to 2 (dossiq#6031). */
			activeMatrixCount: 0,
			ownerApps: loadState('dossiq', 'ownerApps', {
				integriq: true,
				shillinq: true,
			}),

			publicationSettings: loadState('dossiq', 'publicationSettings', {}),
			/** The installed packages that declare an admin tab, with what each installed. */
			packageTabs: loadState('dossiq', 'packageAdminTabs', []),
			roleActs: loadState('dossiq', 'roleActs', []),
		}
	},

	computed: {
		/**
		 * The roles card's rows: each provisioned group with its acts in words.
		 *
		 * @return {Array<{group: string, acts: Array<string>}>} The rows.
		 * @spec openspec/specs/case-access-control/spec.md#requirement-each-application-role-states-what-its-members-may-do-req-crs-14
		 */
		roleActRows() {
			return roleActRows(this.t, this.roleActs)
		},

		/**
		 * The tabs of the page, in the order the board draws them. Every
		 * section the page had before sits on one of them. Integrations and
		 * Map layers carry how many there are, once that is read.
		 *
		 * @return {Array<{id: string, label: string, count?: number}>} The tabs.
		 * @spec openspec/specs/admin-settings/spec.md
		 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
		 */
		adminTabs() {
			return this.withCounts([
				{ id: 'general', label: this.t('dossiq', 'General') },
				{ id: 'system', label: this.t('dossiq', 'System') },
				{
					id: 'integrations',
					label: this.t('dossiq', 'Integrations'),
				},
				{ id: 'mail', label: this.t('dossiq', 'Mail') },
				{ id: 'map-layers', label: this.t('dossiq', 'Map layers') },
				// One tab per installed package that declares one (package.json
				// `adminTab`); a package not installed here has none.
				...packageTabsOf(this.packageTabs),
				{ id: 'substitution', label: this.t('dossiq', 'Substitution') },
				// The settings set once or by a specialist: ZGW, KCC, StUF, Store,
				// first run, prerequisites, terms, mandates, archiving, reports.
				{ id: 'advanced', label: this.t('dossiq', 'Advanced') },
			])
		},

		/**
		 * The open tab's label.
		 *
		 * @return {string} The label, or the app's settings title before a tab is known.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		activeTabLabel() {
			const tab = this.adminTabs.find((entry) => entry.id === this.activeTab)
			return tab ? tab.label : this.t('dossiq', 'Dossiq settings')
		},

		/**
		 * The page title names the app and the open tab.
		 *
		 * @return {string} The title.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		pageTitle() {
			return this.t('dossiq', 'Dossiq administration: {tab}', {
				tab: /^[A-Z]{2,}$/.test(this.activeTabLabel)
					? this.activeTabLabel
					: this.activeTabLabel.toLocaleLowerCase(),
			})
		},

		/**
		 * The path under the title: the Nextcloud administration settings,
		 * the app, then the open tab.
		 *
		 * @return {Array<{label: string, href?: string}>} The crumbs.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		breadcrumbs() {
			return [
				{
					label: this.t('dossiq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Dossiq' },
				{ label: this.activeTabLabel },
			]
		},

		/**
		 * The note after the path: what the open tab's settings hold for.
		 *
		 * @return {string} The note.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		breadcrumbNote() {
			if (this.activeTab === 'vth') {
				return this.t(
					'dossiq',
					'permits, supervision and enforcement, for the whole organisation',
				)
			}
			// The Algemeen board ends the path with the short note; the other
			// tabs say where the in-app settings are.
			if (this.activeTab === 'general') {
				return this.t('dossiq', 'applies to the whole organisation')
			}
			if (this.activeTab === 'advanced') {
				return this.t(
					'dossiq',
					'applies to the whole organisation; settings you set once or with a specialist',
				)
			}
			return this.t(
				'dossiq',
				'applies to the whole organisation; case types, flows and departments are in the app under Settings',
			)
		},

		/**
		 * The first-run wizard's steps, as the app's manifest declares them,
		 * so the version card can start the wizard again.
		 *
		 * @return {Array<object>} The steps.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		setupSteps() {
			return manifest.setup?.steps ?? []
		},

		/**
		 * dossiq's rows in integriq's connection registry.
		 *
		 * @return {object} The table source.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		connectionsSource() {
			return {
				register: 'integriq',
				schema: 'app_connection',
				filter: { app: 'dossiq' },
				order: { order: 'asc' },
				limit: 50,
			}
		},

		/**
		 * A connection row's menu: what the row itself offers, opening its
		 * settings card on this page.
		 *
		 * @return {Array<object>} The row actions.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-a-connection-row-has-a-menu-with-what-the-row-offers
		 */
		connectionRowActions() {
			return [
				{
					id: 'open-settings',
					label: this.t('dossiq', 'Open settings'),
					icon: 'CogOutline',
					href: (row) => connectionSettingsHref(row.settingsUrl),
					linkTarget: '_self',
				},
			]
		},

		/**
		 * The connection table's columns, as the board draws them.
		 *
		 * @return {Array<object>} The columns.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		connectionColumns() {
			return [
				{
					key: 'title',
					label: this.t('dossiq', 'Link'),
					cellClass: 'cn-cell--strong',
					formatter: 'translated',
					// A row opens its settings card on this page.
					widget: 'link',
					// settingsUrl is app-relative (connections.json); the base
					// adds /index.php and a subfolder webroot where needed (#5868).
					widgetProps: {
						href: `${connectionUrlBase()}{settingsUrl}`,
						target: '_self',
					},

					// The description, then why the row is in its state (#5871).
					secondary: (row) =>
						[
							row.description ? this.t('dossiq', row.description) : '',
							connectionMessage(row, this.t.bind(this)),
						]
							.filter(Boolean)
							.join(' '),
				},
				{
					key: 'source',
					label: this.t('dossiq', 'Source'),
					resolve: {
						register: 'integriq',
						schema: 'source',
						labelField: 'name',
					},
				},
				{
					key: 'status',
					label: this.t('dossiq', 'Status'),
					widget: 'badge',
					widgetProps: { colorMap: CONNECTION_STATUS_TONES },
					enum: [
						'configured',
						'unconfigured',
						'unavailable',
						'simulated',
						'disabled',
						'error',
					],

					enumLabels: {
						configured: 'On',
						unconfigured: 'Off',
						unavailable: 'Not available',
						simulated: 'Simulated',
						disabled: 'Off',
						error: 'Error',
					},
				},
				{
					key: 'checkedAt',
					label: this.t('dossiq', 'Last contact'),
					formatter: 'relativeDate',
					formatterOptions: { time: true },
				},
			]
		},

		/**
		 * integriq's DSO activity overview: every mapping row with when an
		 * application last arrived for it, then the activities no row links yet.
		 *
		 * @return {object} The table's endpoint source.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-dso-activity-table-shows-what-each-activity-becomes-and-when-it-last-arrived
		 */
		intakeActivitySource() {
			return {
				url: '/apps/integriq/api/admin/dso-activities',
				responsePath: 'results',
			}
		},

		/**
		 * The DSO activity table's columns, as the board draws them.
		 *
		 * @return {Array<object>} The columns.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-dso-activity-table-shows-what-each-activity-becomes-and-when-it-last-arrived
		 */
		intakeActivityColumns() {
			return [
				{
					key: 'activityName',
					label: this.t('dossiq', 'DSO activity'),
					// The row's note and a switched-off row stay readable here.
					secondary: 'note',
					pills: [
						{
							field: 'isActive',
							equals: false,
							label: this.t('dossiq', 'Inactive'),
						},
					],
				},
				{
					key: 'caseTypes',
					label: this.t('dossiq', 'Becomes case type'),
					formatter: 'activityCaseTypes',
					cellClass: 'dq-dso-activity__case-types',
				},
				{
					key: 'variant',
					valueField: 'caseTypes',
					label: this.t('dossiq', 'Variant'),
					formatter: 'activityVariants',
				},
				{
					key: 'lastReceivedAt',
					label: this.t('dossiq', 'Last received'),
					formatter: 'relativeDate',
				},
			]
		},

		/**
		 * shillinq's fee schedules for dossiq's records.
		 *
		 * @return {object} The table source.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		feeScheduleSource() {
			return {
				register: 'shillinq',
				schema: 'FeeSchedule',
				filter: { targetApp: 'dossiq' },
				limit: 50,
			}
		},

		/**
		 * The fee table's columns.
		 *
		 * @return {Array<object>} The columns.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		feeScheduleColumns() {
			return [
				{
					key: 'name',
					label: this.t('dossiq', 'Rule'),
					formatter: 'feeRuleName',
				},
				{
					key: 'legalBasis',
					label: this.t('dossiq', 'Basis'),
					formatter: 'feeRuleBasis',
				},
				{
					key: 'calculation',
					label: this.t('dossiq', 'Amount'),
					formatter: 'feeRuleCalculation',
				},
				{ key: 'validFrom', label: this.t('dossiq', 'Valid from') },
			]
		},

		/**
		 * The Kadaster (BRK) and WOZ bindings IntegrationMode reads: the
		 * source, the service address and the key, which is written and never
		 * read back.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		kadasterFields() {
			return kadasterFields(this.t.bind(this))
		},

		/**
		 * Huisstijl: the organisation's name and logo are Nextcloud theming's,
		 * the theme is thematiq's brand for dossiq, and only the name staff know
		 * the app by is dossiq's own setting.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		houseStyleFields() {
			return houseStyleFields(this.t.bind(this))
		},

		/**
		 * Teksten en toegang: the sender of dossiq's messages and the text above
		 * Mijn zaken in the portal; which websites may call the portal is
		 * configured where the portal runs, so it is a pointer here.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		textsAndAccessFields() {
			return textsAndAccessFields(this.t.bind(this))
		},

		/**
		 * The administrator's own text per notification kind (REQ-CRS-13).
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-notification-req-crs-13
		 */
		notificationTextFields() {
			return notificationTextFields(this.t.bind(this))
		},

		/**
		 * The menu structure choice.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		menuStructureFields() {
			return menuStructureFields(this.t.bind(this))
		},

		/**
		 * The groups per contributed dashboard widget, one field each.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/dashboard-widget-visibility/spec.md
		 */
		widgetAudienceFields() {
			return widgetAudienceFields(this.t.bind(this))
		},

		/**
		 * Where the widget audience is read and saved.
		 *
		 * @return {string} The endpoint.
		 */
		widgetAudienceUrl() {
			return WIDGET_AUDIENCE_URL
		},

		/**
		 * The queue urgency thresholds and weights.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		queueUrgencyFields() {
			return queueUrgencyFields(this.t.bind(this))
		},

		/**
		 * The consultation behaviour.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		consultationFields() {
			return consultationFields(this.t.bind(this))
		},

		/**
		 * The review report switches and their reader group.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		reviewReportFields() {
			return reviewReportFields(this.t.bind(this))
		},

		/**
		 * The payment callback secret.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		paymentCallbackFields() {
			return paymentCallbackFields(this.t.bind(this))
		},

		/**
		 * The store registry connection.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		storeRegistryFields() {
			return storeRegistryFields(this.t.bind(this))
		},

		/**
		 * OpenRegister's archival reminder interval.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		archivalFields() {
			return archivalFields(this.t.bind(this))
		},

		/**
		 * The register dossiq keeps its records in, and a schema per kind.
		 *
		 * @return {Array<object>} The groups.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		registerGroups() {
			return registerMappingGroups(this.t.bind(this))
		},

		/**
		 * The shared mailbox intake, matching and sender.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/case-email-integration/spec.md
		 */
		sharedMailboxFields() {
			return sharedMailboxFields(this.t.bind(this))
		},

		/**
		 * The AI switches, model and connection test.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		aiFields() {
			return aiFields(this.t.bind(this))
		},

		/**
		 * The background service account and why it cannot be used.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		backgroundAccountFields() {
			return backgroundAccountFields(this.t.bind(this))
		},

		/**
		 * The KCC bridge behaviour.
		 *
		 * @return {Array<object>} The fields.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		contactCentreFields() {
			return contactCentreFields(this.t.bind(this))
		},

		/**
		 * The organisation's working calendar in OpenRegister: the default
		 * calendar dossiq's terms count on (`nl-national`, OpenRegister's
		 * `WorkingCalendar::DEFAULT_SLUG`), so a closure day added here is
		 * skipped by the next term (REQ-CRS-20).
		 *
		 * @return {object} The widget content.
		 * @spec openspec/specs/admin-settings/spec.md
		 * @spec openspec/specs/termijnbewaking-schemas/spec.md
		 */
		workingCalendarContent() {
			return {
				calendar: {
					register: 'flow-timers',
					schema: 'working-calendar',
					filter: { slug: 'nl-national' },
				},

				// The section's title row draws Add day.
				addButton: false,

				// DqSettingsGeneral says what the red days mean under
				// the calendar, not under the card title.
				footnote: this.t(
					'dossiq',
					'Red: a holiday or closing day. A term in working days does not count these days, a term in calendar days does; you choose which per term at the case type. One calendar for the whole organisation.',
				),
			}
		},

		/**
		 * The active enforcement matrix as facts (DqVthSettings
		 * Handhavingsstrategie): its name, version and last change, in the
		 * reader's language (dossiq#6028).
		 *
		 * @return {object} The facts widget content.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		enforcementMatrixFacts() {
			return {
				source: {
					register: 'dossiq',
					schema: 'lhsMatrix',
					filter: { active: true },
				},

				fields: [
					{ label: this.t('dossiq', 'Matrix'), path: 'name' },
					{ label: this.t('dossiq', 'Version'), path: 'version' },
					{
						label: this.t('dossiq', 'Last changed'),
						path: '@self.updated',
						format: 'date',
					},
				],

				emptyText: this.t('dossiq', 'No active enforcement matrix yet'),
			}
		},

		/**
		 * The decision table the enforcement recommendation is answered from
		 * (DqVthSettings Handhavingsstrategie, "Beslistabel"): the stored table
		 * `dossiq.lhs-intervention` (LhsLookupService::DECISION_TABLE) in
		 * OpenRegister's decision-tables register, with its version and a link
		 * that opens it in OpenRegister. Without the table the card says so
		 * (dossiq#6027).
		 *
		 * @return {object} The facts widget content.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		enforcementDecisionTableFacts() {
			return {
				source: {
					register: 'decision-tables',
					schema: 'decision-table',
					filter: { key: LHS_DECISION_TABLE },
				},

				fields: [
					{ label: this.t('dossiq', 'Decision table'), path: 'name' },
					{
						label: this.t('dossiq', 'Table version'),
						path: '@self.version',
					},
				],

				link: {
					label: this.t(
						'dossiq',
						'Open the decision table in OpenRegister',
					),

					href: 'objects/decision-tables/decision-table/{@self.id}',
					hrefBase: '/apps/openregister',
				},

				emptyText: this.t(
					'dossiq',
					'No decision table yet. The recommendation reads the matrix.',
				),
			}
		},

		/**
		 * The enforcement matrices dossiq's recommendation reads.
		 *
		 * @return {object} The table source.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		enforcementMatrixSource() {
			return { register: 'dossiq', schema: 'lhsMatrix', limit: 10 }
		},

		/**
		 * The enforcement matrix table's columns.
		 *
		 * @return {Array<object>} The columns.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		enforcementMatrixColumns() {
			return [
				{
					key: 'name',
					label: this.t('dossiq', 'Matrix'),
					cellClass: 'cn-cell--strong',
				},
				{ key: 'version', label: this.t('dossiq', 'Version') },
				{
					key: 'active',
					label: this.t('dossiq', 'Active'),
					widget: 'badge',
				},
				{ key: '@self.updated', label: this.t('dossiq', 'Last changed') },
			]
		},

		/**
		 * The in-app log of the mail the shared mailbox took in.
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		mailIntakeLogUrl() {
			return generateUrl('/apps/dossiq/mail-intake-log')
		},

		/**
		 * The in-app data breach register (board DqAdminAdvanced 'Privacy: datalekken').
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-data-access/spec.md#requirement-the-data-breach-register-shows-the-boards-columns-req-dlk-001
		 */
		breachRegisterUrl() {
			return generateUrl('/apps/dossiq/settings/avg-incidents')
		},

		/**
		 * The in-app processing register for the DPO (board DqAdminAdvanced 'Verwerkingen (FG)').
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-data-access/spec.md#requirement-the-processing-register-shows-the-dpos-three-rows-req-fg-001
		 */
		processingRegisterUrl() {
			return generateUrl('/apps/dossiq/settings/processing-register')
		},

		/**
		 * integriq's admin settings, where a DSO activity is linked to a case type.
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		integriqAdminUrl() {
			return generateUrl('/settings/admin/integriq')
		},

		/**
		 * The supervision plan page, where the figures of the plan edited on
		 * the VTH tab are counted (board DqSupervisionPlan).
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/vth-module/spec.md#requirement-the-supervision-plan-has-a-page-of-its-own
		 */
		supervisionPlanPageUrl() {
			return generateUrl('/apps/dossiq/inspection-plan')
		},

		/**
		 * The full term table on the Advanced tab.
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		allTermDefinitionsUrl() {
			return (
				generateUrl('/settings/admin/dossiq')
				+ '?tab=advanced#section-term-definitions-all'
			)
		},

		/**
		 * Integriq's Connections, filtered on dossiq, with the link dialog open.
		 *
		 * @return {string} The URL.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		integriqConnectionsUrl() {
			return generateUrl(INTEGRIQ_CONNECTIONS_PATH)
		},

		/**
		 * The full list of Woo refusal grounds, where a ground is added.
		 *
		 * @return {string} The URL.
		 * @spec openspec/specs/woo-refusal-grounds/spec.md
		 */
		wooRefusalGroundsUrl() {
			return generateUrl(WOO_REFUSAL_GROUNDS_PATH)
		},

		/**
		 * @return {object} The Woo refusal grounds table source.
		 *
		 * @spec openspec/specs/woo-refusal-grounds/spec.md
		 */
		wooRefusalGroundSource() {
			return wooRefusalGroundSource()
		},

		/**
		 * @return {Array<object>} The Woo refusal grounds columns.
		 *
		 * @spec openspec/specs/woo-refusal-grounds/spec.md
		 */
		wooRefusalGroundColumns() {
			return wooRefusalGroundColumns(this.t.bind(this))
		},

		/**
		 * @return {Array<object>} The queue order fields on Integrations.
		 *
		 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
		 */
		queueOrderFields() {
			return queueOrderFields(this.t.bind(this))
		},

		/**
		 * @return {Array<object>} The publication card's rows.
		 *
		 * @spec openspec/specs/vth-admin-settings/spec.md
		 */
		publicationRows() {
			return publicationRows(this.t.bind(this), this.publicationSettings)
		},

		/**
		 * shillinq's fee schedules, where a fee rule is added.
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		feeSchedulesUrl() {
			return generateUrl('/apps/shillinq/overheid/fee-schedules')
		},

		/**
		 * The in-app list of map layers, where a layer is added and ordered.
		 *
		 * @return {string} The address.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		mapLayersUrl() {
			return generateUrl('/apps/dossiq/settings/wms-layers')
		},

		/**
		 * @return {string} The Case types page, where case types are managed.
		 */
		caseTypesUrl() {
			return generateUrl('/apps/dossiq/settings/case-types')
		},
	},

	watch: {
		activeTab: {
			/**
			 * Count the active enforcement matrices when the VTH tab opens.
			 *
			 * @param {string} tab The tab now open.
			 * @spec openspec/specs/admin-settings/spec.md
			 */
			handler(tab) {
				if (tab === 'vth') {
					this.loadActiveMatrixCount()
				}
			},

			immediate: true,
		},
	},

	/**
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-admin-settings/tasks.md
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	async created() {
		fetchAdminTabCounts().then((counts) => {
			this.tabCounts = counts
		})
		// The form answered /api/settings in its own request: the register ids
		// and the stores take that answer, the sections its seed (settings.js).
		const settings = adminBootReads()[SETTINGS_PATH]
		if (settings && typeof settings === 'object') {
			this.registerConfiguration = settings.config ?? {}
		} else {
			this.loadRegisterConfiguration()
		}
		await initializeStores({ settings })
		this.storesReady = true
	},

	methods: {
		/**
		 * The note shown where a section lists another app's data and that app is missing.
		 *
		 * @param {string} app The app id
		 * @return {string}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		appNotInstalledNote(app) {
			return t(
				'dossiq',
				'The {app} app is not installed, so there is nothing to list here.',
				{ app },
			)
		},

		/**
		 * How many enforcement matrices are active, read up to two: one is the
		 * rule, two is an instance the lhs-matrix seed once gave a second one
		 * (dossiq#6031). A failed read shows no warning.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async loadActiveMatrixCount() {
			try {
				const { data } = await axios.get(
					generateUrl('/apps/openregister/api/objects/dossiq/lhsMatrix'),
					{
						params: { active: true, _limit: 2 },
					},
				)
				const rows = Array.isArray(data?.results) ? data.results : []
				this.activeMatrixCount = rows.filter(
					(row) => row?.active === true,
				).length
			} catch {
				this.activeMatrixCount = 0
			}
		},

		/**
		 * Open the checklist editor on a new checklist. The checklist card sits
		 * in a package tab drawn per package, so its ref is a list.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
		 */
		openNewChecklist() {
			const editor = [].concat(this.$refs.checklists ?? [])[0]
			editor?.openEditor(null)
		},

		/**
		 * Add the known counts to the tabs.
		 *
		 * @param {Array<{id: string, label: string}>} tabs The tabs.
		 * @return {Array<{id: string, label: string, count?: number}>} The tabs with their counts.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		withCounts(tabs) {
			return tabs.map((tab) =>
				typeof this.tabCounts[tab.id] === 'number'
					? { ...tab, count: this.tabCounts[tab.id] }
					: tab,
			)
		},

		/**
		 * Read the register and schema ids from dossiq's settings. The page's
		 * settings sections read the same `/api/settings` while it loads, so
		 * this joins their in-flight read instead of sending its own
		 * (PERF-HANDOFF 29 Nov: five reads on #system, six on #advanced).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async loadRegisterConfiguration() {
			const url = generateUrl('/apps/dossiq/api/settings')
			try {
				const { data } = await sharedSettingsRead(url, () => axios.get(url))
				this.registerConfiguration = data?.config ?? {}
			} catch {
				this.registerConfiguration = {}
			}
		},

		/**
		 * Save the register and schema ids, keeping the ids the app config
		 * has always held.
		 *
		 * @param {object} configuration The register and schema ids by key.
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async saveRegisterMapping(configuration) {
			this.registerSaving = true
			try {
				const { data } = await axios.put(
					generateUrl('/apps/dossiq/api/settings'),
					configuration,
				)
				this.registerConfiguration = data?.config ?? configuration
				showSuccess(this.t('dossiq', 'Configuration saved'))
			} catch (error) {
				showError(
					error?.response?.data?.message
						|| this.t('dossiq', 'That change could not be saved.'),
				)
			} finally {
				this.registerSaving = false
			}
		},

		/**
		 * Remember which tab is open, for the title and the path, and show the
		 * new tab from its top. A link inside the page (the First run card's
		 * items, Back) switches the tab while the reader is scrolled far down
		 * the previous one; the new tab would open at that offset, mid-page,
		 * with neither its tab strip nor its first card in view.
		 *
		 * @param {string} id The open tab's id.
		 * @spec openspec/specs/admin-settings/spec.md
		 * @spec openspec/specs/first-time-setup/spec.md
		 */
		onTabChange(id) {
			this.activeTab = id
			this.$nextTick(() => {
				const shell = this.$el
				if (typeof shell?.getBoundingClientRect !== 'function') {
					return
				}
				if (shell.getBoundingClientRect().top < 0) {
					shell.scrollIntoView({ block: 'start' })
				}
			})
		},

		/**
		 * Refresh the app stores after the shell re-imports the OpenRegister configuration.
		 *
		 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-admin-settings/tasks.md
		 */
		async onReimported() {
			this.storesReady = false
			await initializeStores()
			this.storesReady = true
		},
	},
}
</script>

<style>
/* A link inside a card's text, drawn as one (DqVthSettings "Eerdere versies",
   #5881): primary colour and underline, with a focus ring, where Nextcloud's
   server.css would otherwise draw an anchor as body text. */
.dq-text-link {
	color: var(--color-primary-element);
	text-decoration: underline;
	text-underline-offset: 2px;
	border-radius: var(--border-radius-small, 4px);
}

.dq-text-link:hover {
	text-decoration-thickness: 2px;
}

.dq-text-link:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

/* The roles card (REQ-CRS-14): a group per row, its acts as a list. */
.dq-role-acts {
	width: 100%;
	border-collapse: collapse;
}

.dq-role-acts th,
.dq-role-acts td {
	padding: calc(var(--default-grid-baseline) * 2);
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: top;
}

.dq-role-acts__list {
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 4);
	list-style: disc;
}

/* A card whose text is its body, drawn as body text 16px under the title
   (DqAdminAdvanced "Beslistabellen (DMN)"); the card's gap is 14px. */
.dq-settings-body-text {
	margin: 2px 0 0;
	font-size: 15px;
	line-height: 1.5;
	color: var(--color-main-text);
}

/* Two cards side by side on Integrations (urgency and search index), and the
   VTH cards three abreast, as the boards lay them out. */
.dq-settings-pair,
.dq-settings-trio {
	display: grid;
	grid-column: 1 / -1;
	grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));
	gap: 20px;
	align-items: start;
}

.dq-settings-trio {
	grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
	align-items: stretch;
}

/* A button with its note under it, below a card's description (Koppelingen). */
.dq-settings-action-row {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 6px;
}

.dq-settings-action-row__note {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

/* An activity no mapping links yet: its case type cell reads as a warning. */
.dq-dso-activity--unmapped .dq-dso-activity__case-types {
	color: var(--color-error-text);
	font-weight: 600;
}
</style>
