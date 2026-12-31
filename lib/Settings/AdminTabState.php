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
		foreach ($this->settingsStates() + $this->structureStates() as $key => $state) {
			$initialState->provideInitialState($key, $state);
		}
	}//end provide()

	/**
	 * The stored settings of the VTH, consultation, General and mandate tabs, by initial-state key.
	 *
	 * @return array<string, mixed> The states.
	 */
	private function settingsStates(): array {
		return [
			// The publication card on VTH: the template and the publication date rule.
			'publicationSettings' => [
				'template' => $this->stored(key: 'publication_template', default: ''),
				'dateRule' => $this->stored(key: 'publication_date_rule', default: ''),
			],
			'consultationSettings' => $this->consultationSettings(),
			// The time zones the save accepts: the General tab offers exactly
			// these, so the select and the server rule cannot drift apart (#6600).
			'allowedTimezones' => TenantConfigurationService::ALLOWED_TIMEZONES,
			'mandaatSettings' => $this->mandateSettings(),
		];
	}//end settingsStates()

	/**
	 * What the queue, structure and package tabs read, by initial-state key.
	 *
	 * @return array<string, mixed> The states.
	 */
	private function structureStates(): array {
		return [
			// What the queue scores with now, already normalised, so a stored
			// value out of bounds shows as the number the queue actually uses.
			'queueUrgencySettings' => $this->queueUrgency->profile()->toArray(),
			// The structure tab reads what is stored now, already normalised, so a
			// mistyped stored value shows as the simple structure it behaves as.
			MenuStructure::KEY => (new MenuStructure())->normalise(stored: $this->stored(key: MenuStructure::KEY, default: '')),
			// One tab per installed package that declares one, with the ids of
			// what it installed, read from the shipped-set ledger. This page is
			// admin-only, so the list never reaches anybody else.
			'packageAdminTabs' => $this->packageTabs->installed(),
		];
	}//end structureStates()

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
			'defaultDeadlineDays' => (int)$this->stored(key: 'consultation_default_deadline_days', default: '28'),
			'warningOffsetDays' => (int)$this->stored(key: 'consultation_warning_offset_days', default: '5'),
			'externalResponseUrl' => $this->stored(key: 'consultation_external_response_url', default: ''),
			'bottleneckThreshold' => (float)$this->stored(key: 'consultation_bottleneck_threshold', default: '0.2'),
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
			'decideskConnection' => $this->stored(key: 'mandaat_decidesk_connection', default: 'decidesk-default'),
			'defaultExtensionDays' => (int)$this->stored(key: 'mandaat_default_extension_days', default: '14'),
			'autoFinalizeApproved' => $this->stored(key: 'mandaat_auto_finalize_approved', default: '') === '1',
			'writable' => true,
		];
	}//end mandateSettings()

	/**
	 * One stored app config value.
	 *
	 * @param string $key     The config key.
	 * @param string $default The value when the key is not set.
	 *
	 * @return string The stored value.
	 */
	private function stored(string $key, string $default): string {
		return $this->settingsService->getConfigValue($key, $default);
	}//end stored()
}//end class
