<?php

/**
 * Dossiq Admin Tab State
 *
 * The stored settings each admin tab reads at page load.
 *
 * @category Settings
 * @package  OCA\Dossiq\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Settings;

use OCA\Dossiq\Kernel\Contracts\PackageAdminTabsInterface;
use OCA\Dossiq\Kernel\Contracts\QueueUrgencySettingsInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Settings\MenuStructure;
use OCA\Dossiq\Service\TenantConfigurationService;
use OCP\AppFramework\Services\IInitialState;

/**
 * Provides the stored settings each admin tab reads, with the tab's own
 * defaults for what is not stored, as the admin page's initial state.
 *
 * Split from AdminSettings (admin-settings-tabs 2.3), which keeps the
 * instance facts and the page's settings reads.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class AdminTabState {
	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface      $settingsService Reads the stored config values.
	 * @param QueueUrgencySettingsInterface $queueUrgency    The queue thresholds and weights.
	 * @param PackageAdminTabsInterface     $packageTabs     The installed packages that declare an admin tab.
	 */
	public function __construct(
		private SettingsServiceInterface $settingsService,
		private QueueUrgencySettingsInterface $queueUrgency,
		private PackageAdminTabsInterface $packageTabs,
	) {
	}//end __construct()

	/**
	 * Provide the stored settings each admin tab reads.
	 *
	 * @param IInitialState $initialState The page's initial state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	public function provide(IInitialState $initialState): void {
		$this->provideStored(initialState: $initialState);
		$this->provideChoices(initialState: $initialState);
		$this->provideNormalised(initialState: $initialState);
	}//end provide()

	/**
	 * Provide the settings the tabs read as they are stored.
	 *
	 * @param IInitialState $initialState The page's initial state.
	 *
	 * @return void
	 */
	private function provideStored(IInitialState $initialState): void {
		// The publication card on VTH: the template and the publication date rule.
		$initialState->provideInitialState(
			'publicationSettings',
			[
				'template' => $this->settingsService->getConfigValue('publication_template', ''),
				'dateRule' => $this->settingsService->getConfigValue('publication_date_rule', ''),
			]
		);
		$initialState->provideInitialState(
			'consultationSettings',
			$this->consultationSettings()
		);
	}//end provideStored()

	/**
	 * Provide the choices the tabs offer: the time zones and the mandate settings.
	 *
	 * @param IInitialState $initialState The page's initial state.
	 *
	 * @return void
	 */
	private function provideChoices(IInitialState $initialState): void {
		// The time zones the save accepts: the General tab offers exactly
		// these, so the select and the server rule cannot drift apart (#6600).
		$initialState->provideInitialState(
			'allowedTimezones',
			TenantConfigurationService::ALLOWED_TIMEZONES
		);
		$initialState->provideInitialState(
			'mandaatSettings',
			$this->mandateSettings()
		);
	}//end provideChoices()

	/**
	 * Provide the settings the tabs read after they are normalised.
	 *
	 * @param IInitialState $initialState The page's initial state.
	 *
	 * @return void
	 */
	private function provideNormalised(IInitialState $initialState): void {
		// What the queue scores with now, already normalised, so a stored
		// value out of bounds shows as the number the queue actually uses.
		$initialState->provideInitialState(
			'queueUrgencySettings',
			$this->queueUrgency->profile()->toArray()
		);
		// The structure tab reads what is stored now, already normalised, so a
		// mistyped stored value shows as the simple structure it behaves as.
		$initialState->provideInitialState(
			MenuStructure::KEY,
			(new MenuStructure())->normalise(stored: $this->settingsService->getConfigValue(MenuStructure::KEY, ''))
		);

		// One tab per installed package that declares one, with the ids of
		// what it installed, read from the shipped-set ledger. This page is
		// admin-only, so the list never reaches anybody else.
		$initialState->provideInitialState(
			'packageAdminTabs',
			$this->packageTabs->installed()
		);
	}//end provideNormalised()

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
}//end class
