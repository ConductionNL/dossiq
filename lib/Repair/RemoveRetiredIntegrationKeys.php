<?php

/**
 * Dossiq Remove Retired Integration Keys Repair Step
 *
 * Deletes the service address and API key stored under the four BRK and WOZ
 * settings that nothing reads any more, so an API key an administrator once
 * typed does not stay in the app config for good. The address and key of those
 * services live in integriq's property sources.
 *
 * SAFE TO RUN TWICE. A key that is not there is skipped.
 *
 * IT NEVER THROWS. A repair step that throws aborts the upgrade. A failure is
 * reported in the upgrade output and the value stays.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;
use Override;

/**
 * Deletes the retired BRK and WOZ address and key settings.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class RemoveRetiredIntegrationKeys implements IRepairStep {

	/**
	 * The keys no code reads any more.
	 *
	 * @var string[]
	 */
	public const KEYS = [
		'integration.brk.baseUrl',
		'integration.brk.apiKey',
		'integration.woz.baseUrl',
		'integration.woz.apiKey',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 */
	public function __construct(private readonly IAppConfig $appConfig) {
	}//end __construct()

	/**
	 * The step's name, as the upgrade output shows it.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Remove the retired BRK and WOZ address and key settings';
	}//end getName()

	/**
	 * Delete every retired key that is stored.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$removed = count(array_filter(array_map(fn (string $key): bool => $this->remove(key: $key, output: $output), self::KEYS)));
		if ($removed > 0) {
			$output->info('Removed '.$removed.' retired BRK and WOZ setting(s).');
		}
	}//end run()

	/**
	 * Delete one key when it is stored; a failure is reported and the value stays.
	 *
	 * @param string  $key    The key.
	 * @param IOutput $output The upgrade output.
	 *
	 * @return bool True when the key was deleted.
	 */
	private function remove(string $key, IOutput $output): bool {
		try {
			if ($this->appConfig->hasKey(AppIdentity::APP_ID, $key) === false) {
				return false;
			}

			$this->appConfig->deleteKey(AppIdentity::APP_ID, $key);
			return true;
		} catch (Throwable $e) {
			$output->warning('Could not remove the retired setting '.$key.': '.$e->getMessage());
			return false;
		}
	}//end remove()
}//end class
