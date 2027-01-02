<?php

/**
 * Dossiq shared read plumbing of the service-account background jobs.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 *
 * @spec exclude Shared job plumbing; each job that uses it names the spec of its own work.
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Throwable;

/**
 * What a job that reads OpenRegister as the service account does the same way.
 *
 * The using class holds `$appManager` (IAppManager), `$settingsService` (SettingsServiceInterface) and
 * `$logger` (LoggerInterface) as properties.
 */
trait ReadsAsServiceAccount {
	use SearchesObjects;

	/**
	 * OpenRegister as this job sees it.
	 *
	 * @return OpenRegisterObjects
	 */
	private function objects(): OpenRegisterObjects {
		return new OpenRegisterObjects(appManager: $this->appManager, settingsService: $this->settingsService);
	}//end objects()

	/**
	 * The configured values of the given settings, by key, or null when one of them is empty.
	 *
	 * @param array<int, string> $keys The setting keys, as `getConfigValue()` takes them.
	 *
	 * @return array<string, string>|null The values, or null when a setting is not configured.
	 */
	private function requiredSettings(array $keys): ?array {
		$values = [];
		foreach ($keys as $key) {
			$value = $this->settingsService->getConfigValue($key);
			if ($value === '') {
				return null;
			}

			$values[$key] = $value;
		}

		return $values;
	}//end requiredSettings()

	/**
	 * One read of a schema; a failed read is logged at the given level and answers null.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param string               $register      The register.
	 * @param string               $schema        The schema.
	 * @param array<string, mixed> $filters       The filters and paging of the read.
	 * @param string               $failure       What the log line says before the error message.
	 * @param string               $level         The logger method to report the failure with.
	 *
	 * @return array<int, mixed>|null The objects, or null when the read failed.
	 */
	private function readOrLog(object $objectService, string $register, string $schema, array $filters, string $failure, string $level): ?array {
		try {
			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: $filters,
			);
		} catch (Throwable $e) {
			$this->logger->{$level}($failure . ': ' . $e->getMessage(), ['app' => AppIdentity::APP_ID]);
			return null;
		}
	}//end readOrLog()
}//end trait
