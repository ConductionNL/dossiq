<?php

/**
 * The tender fields whose change after publication is material
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Publication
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
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Publication;

use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\ReadsRegisterRows;

/**
 * Reads the active rows of the materialChangeRule register (REQ-PPP-004):
 * what counts as a material change is data, not code.
 *
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */
class MaterialChangeRules {
	use ReadsRegisterRows;

	/**
	 * The schema of the rules.
	 *
	 * @var string
	 */
	public const SCHEMA = 'materialChangeRule';

	/**
	 * How many rows one read takes (read by ReadsRegisterRows).
	 *
	 * @var int
	 */
	public const LIMIT = 100;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settings      The settings, which hand out the ObjectService.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a stored row as an array.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
	) {
	}//end __construct()

	/**
	 * The active rules, each as the tender field it watches and the label it is named by.
	 *
	 * A rule without a field is skipped; the first rule for a field wins.
	 *
	 * @return array<string, string> Field name => label.
	 *
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
	 */
	public function activeFields(): array {
		$fields = [];
		foreach ($this->registerRows(id: self::SCHEMA, filters: ['schema' => self::SCHEMA]) as $row) {
			$rule  = $this->rowNormaliser->normalise(row: $row)['data'];
			$field = trim((string)($rule['field'] ?? ''));
			if ($field === '' || ($rule['active'] ?? true) === false || isset($fields[$field]) === true) {
				continue;
			}

			$label = trim((string)($rule['label'] ?? ''));
			if ($label === '') {
				$label = $field;
			}

			$fields[$field] = $label;
		}

		return $fields;
	}//end activeFields()
}//end class
