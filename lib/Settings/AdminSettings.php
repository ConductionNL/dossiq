<?php

/**
 * Dossiq Admin Settings
 *
 * Provides the admin settings form for the Dossiq application.
 *
 * @category Settings
 * @package  OCA\Dossiq\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Settings;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\PackageAdminTabsInterface;
use OCA\Dossiq\Kernel\Contracts\ProvisionAssignedGroupsInterface;
use OCA\Dossiq\Kernel\Contracts\QueueUrgencySettingsInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Prerequisites;
use OCA\Dossiq\Service\Access\RoleActs;
use OCA\Dossiq\Service\Settings\MenuStructure;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\ServerVersion;
use OCP\Settings\IDelegatedSettings;

/**
 * Provides the admin settings form for the Dossiq application.
 *
 * Implements IDelegatedSettings so the form can be guarded by
 * #[AuthorizedAdminSetting(settings: AdminSettings::class)] on the
 * controllers that mutate Dossiq configuration.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class AdminSettings implements IDelegatedSettings {
	/**
	 * The shared mailbox keys of the Mail tab a delegated admin may manage.
	 *
	 * @var string[]
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-delegated-settings-panel
	 */
	private const MAIL_TAB_KEYS = [
		'email_mail_account_id',
		'email_imap_folder',
		'email_intake_blocklist',
		'email_intake_junk_rules',
		'email_intake_role',
		'email_transport',
		'email_poll_interval',
		'email_poll_batch_size',
		'email_fallback_case_type',
		'email_from_address',
		'email_from_name',
		'email_recipient_allowlist',
		'email_case_matching_enabled',
		'email_case_matching_pattern',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IInitialState $initialState The initial state service.
	 * @param SettingsServiceInterface $settingsService Reads the stored config values.
	 * @param QueueUrgencySettingsInterface $queueUrgency The queue thresholds and weights.
	 * @param ServerVersion        $serverVersion The Nextcloud this instance runs.
	 * @param PackageAdminTabsInterface $packageTabs The installed packages that declare an admin tab.
	 * @param AdminSettingsReads|null   $reads       The page's settings reads, answered in this request.
	 */
	public function __construct(
		private IAppManager $appManager,
		private IInitialState $initialState,
		private SettingsServiceInterface $settingsService,
		private QueueUrgencySettingsInterface $queueUrgency,
		private ServerVersion $serverVersion,
		private PackageAdminTabsInterface $packageTabs,
		private ?AdminSettingsReads $reads=null,
	) {
	}//end __construct()

	/**
	 * Get the settings form template.
	 *
	 * Also seeds the initial state the consultation and mandate-matrix tabs
	 * already call `loadState()` for. Both tabs shipped reading
	 * `consultationSettings` / `mandaatSettings` and both defaulted to `{}`
	 * because nothing ever provided them, so the form showed hardcoded
	 * defaults regardless of what an administrator had saved — the read half of
	 * the same silent failure as procest#794's dead write routes.
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/vth-cases-run-end-to-end
	 */
	public function getForm(): TemplateResponse {
		$version = $this->appManager->getAppVersion(appId: AppIdentity::APP_ID);

		$this->provideInstanceState(version: $version);
		$this->provideTabState();
		$this->provideSettingsReads();

		return new TemplateResponse(
			AppIdentity::APP_ID,
			'settings/admin',
			[]
		);
	}//end getForm()

	/**
	 * Provide the answers of the settings reads the page sends at load, so it
	 * seeds its sections with them instead of starting a burst of GETs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/admin-settings-tabs/tasks.md
	 */
	private function provideSettingsReads(): void {
		if ($this->reads === null) {
			return;
		}

		$this->initialState->provideInitialState('settingsReads', $this->reads->answers());
	}//end provideSettingsReads()

	/**
	 * Provide the version, the prerequisites and the sibling apps this instance has.
	 *
	 * @param string $version The app version.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function provideInstanceState(string $version): void {
		$this->initialState->provideInitialState('version', $version);
		// What this instance actually has, read at page load and never cached.
		// A cached answer is exactly the wrong thing to show somebody who has
		// just installed the extension the block told them about.
		$this->initialState->provideInitialState(
			'prerequisites',
			(new Prerequisites())->check(
				appManager: $this->appManager,
				nextcloudMajor: $this->serverVersion->getMajorVersion()
			)
		);
		// The apps whose records the admin tables list (integriq's connection
		// registry and DSO mappings, shillinq's fee schedules), so a missing
		// app reads as missing rather than as an empty table.
		$this->initialState->provideInitialState(
			'ownerApps',
			[
				'integriq' => $this->appManager->isInstalled(appId: 'integriq'),
				'shillinq' => $this->appManager->isInstalled(appId: 'shillinq'),
			]
		);
		// The siblings named by product name, with the app id each was found under.
		$this->initialState->provideInitialState(
			'dependencyApps',
			(new DependencyApps())->read(appManager: $this->appManager)
		);
		// What each provisioned role allows (REQ-CRS-14), in provisioning order.
		$this->initialState->provideInitialState(
			'roleActs',
			(new RoleActs())->table(groups: ProvisionAssignedGroupsInterface::ASSIGNED_GROUPS)
		);
	}//end provideInstanceState()

	/**
	 * Provide the stored settings each admin tab reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function provideTabState(): void {
		// The publication card on VTH: the template and the publication date rule.
		$this->initialState->provideInitialState(
			'publicationSettings',
			[
				'template' => $this->settingsService->getConfigValue('publication_template', ''),
				'dateRule' => $this->settingsService->getConfigValue('publication_date_rule', ''),
			]
		);
		$this->initialState->provideInitialState(
			'consultationSettings',
			$this->consultationSettings()
		);
		$this->initialState->provideInitialState(
			'mandaatSettings',
			$this->mandateSettings()
		);
		// What the queue scores with now, already normalised, so a stored
		// value out of bounds shows as the number the queue actually uses.
		$this->initialState->provideInitialState(
			'queueUrgencySettings',
			$this->queueUrgency->profile()->toArray()
		);
		// The structure tab reads what is stored now, already normalised, so a
		// mistyped stored value shows as the simple structure it behaves as.
		$this->initialState->provideInitialState(
			MenuStructure::KEY,
			(new MenuStructure())->normalise(stored: $this->settingsService->getConfigValue(MenuStructure::KEY, ''))
		);

		// One tab per installed package that declares one, with the ids of
		// what it installed, read from the shipped-set ledger. This page is
		// admin-only, so the list never reaches anybody else.
		$this->initialState->provideInitialState(
			'packageAdminTabs',
			$this->packageTabs->installed()
		);
	}//end provideTabState()

	/**
	 * Build the consultation tab's initial state.
	 *
	 * Unset keys fall back to the same defaults the Vue component declares, so
	 * a fresh instance renders identically to before this was wired up.
	 *
	 * @return array<string, mixed> The consultation settings.
	 */
	private function consultationSettings(): array {
		return [
			'defaultDeadlineDays' => (int)$this->settingsService->getConfigValue(
				'consultation_default_deadline_days',
				'28'
			),
			'warningOffsetDays' => (int)$this->settingsService->getConfigValue(
				'consultation_warning_offset_days',
				'5'
			),
			'externalResponseUrl' => $this->settingsService->getConfigValue(
				'consultation_external_response_url',
				''
			),
			'bottleneckThreshold' => (float)$this->settingsService->getConfigValue(
				'consultation_bottleneck_threshold',
				'0.2'
			),
			'writable' => true,
		];
	}//end consultationSettings()

	/**
	 * Build the mandate-matrix tab's initial state.
	 *
	 * @return array<string, mixed> The mandate matrix settings.
	 */
	private function mandateSettings(): array {
		return [
			'decideskConnection' => $this->settingsService->getConfigValue(
				'mandaat_decidesk_connection',
				'decidesk-default'
			),
			'defaultExtensionDays' => (int)$this->settingsService->getConfigValue(
				'mandaat_default_extension_days',
				'14'
			),
			'autoFinalizeApproved' => $this->settingsService->getConfigValue(
				'mandaat_auto_finalize_approved',
				''
			) === '1',
			'writable' => true,
		];
	}//end mandaatSettings()

	/**
	 * Get the section ID this settings page belongs to.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getSection(): string {
		return 'dossiq';
	}//end getSection()

	/**
	 * Get the priority for ordering within the section.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getPriority(): int {
		return 10;
	}//end getPriority()

	/**
	 * Human-readable name of the delegated settings section.
	 *
	 * @return string|null The section name, or null to use the section default.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getName(): ?string {
		return null;
	}//end getName()

	/**
	 * App config keys an authorized (delegated) admin may manage.
	 *
	 * Returned as a map of appId => list of allowed config keys: the shared
	 * mailbox keys of the Mail tab, which a separate, empty EmailSettings panel
	 * used to delegate before the page became one delegated panel.
	 *
	 * @return array<string,string[]> Map of appId to allowed config keys.
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-delegated-settings-panel
	 */
	public function getAuthorizedAppConfig(): array {
		return [AppIdentity::APP_ID => self::MAIL_TAB_KEYS];
	}//end getAuthorizedAppConfig()
}//end class
