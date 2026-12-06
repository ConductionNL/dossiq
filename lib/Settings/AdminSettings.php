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
use OCA\Dossiq\Kernel\Contracts\ProvisionAssignedGroupsInterface;
use OCA\Dossiq\Prerequisites;
use OCA\Dossiq\Service\Access\RoleActs;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\ServerVersion;
use OCP\Settings\IDelegatedSettings;
use Override;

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
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-delegated-settings-panel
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
	 * @param IAppManager             $appManager    The app manager.
	 * @param IInitialState           $initialState  The initial state service.
	 * @param ServerVersion           $serverVersion The Nextcloud this instance runs.
	 * @param AdminTabState           $tabState      The stored settings each tab reads.
	 * @param AdminSettingsReads|null $reads         The page's settings reads, answered in this request.
	 */
	public function __construct(
		private IAppManager $appManager,
		private IInitialState $initialState,
		private ServerVersion $serverVersion,
		private AdminTabState $tabState,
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
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	#[Override]
	public function getForm(): TemplateResponse {
		$version = $this->appManager->getAppVersion(appId: AppIdentity::APP_ID);

		$this->provideInstanceState(version: $version);
		$this->tabState->provide(initialState: $this->initialState);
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
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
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
	 * Get the section ID this settings page belongs to.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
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
	#[Override]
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
	#[Override]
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
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-delegated-settings-panel
	 */
	#[Override]
	public function getAuthorizedAppConfig(): array {
		return [AppIdentity::APP_ID => self::MAIL_TAB_KEYS];
	}//end getAuthorizedAppConfig()
}//end class
