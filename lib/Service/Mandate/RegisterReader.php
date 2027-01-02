<?php

/**
 * Reads and writes the rows of the app's configured schemas in one register.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use RuntimeException;

/**
 * The register's rows by schema config key; an unconfigured schema has none.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
final class RegisterReader {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings      Names the schemas.
	 * @param object          $objectService The object service.
	 * @param string          $register      The register.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly object $objectService,
		private readonly string $register,
	) {
	}//end __construct()

	/**
	 * The rows of a configured schema; a failed read throws, an unconfigured schema has none.
	 *
	 * @param string               $configKey The schema's config key.
	 * @param array<string, mixed> $filters   The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function rows(string $configKey, array $filters): array {
		$schema = (string)$this->settings->getConfigValue($configKey);
		if ($schema === '') {
			return [];
		}

		return $this->searchObjectsAsArrays(objectService: $this->objectService, register: $this->register, schema: $schema, filters: $filters);
	}//end rows()

	/**
	 * Save one row of a configured schema.
	 *
	 * @param string               $configKey The schema's config key.
	 * @param array<string, mixed> $row       The row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the schema is not configured.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function save(string $configKey, array $row): void {
		$schema = (string)$this->settings->getConfigValue($configKey);
		if ($schema === '') {
			throw new RuntimeException('No schema is configured for ' . $configKey);
		}

		$this->saveObjectAsArray(
			objectService: $this->objectService,
			write: new ObjectWrite(register: $this->register, schema: $schema, object: $row)
		);
	}//end save()
}//end class
