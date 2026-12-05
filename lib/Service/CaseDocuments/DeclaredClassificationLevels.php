<?php

/**
 * DeclaredClassificationLevels: the document classification levels, as the schema declares them.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use RuntimeException;

/**
 * The ordered levels of the informatieobject schema's classification block.
 *
 * The block (`register.d/99-document-clearance.json`) is what OpenRegister
 * enforces, so reading the order from it keeps dossiq's own comparisons (the
 * ZGW scope check, the clearance map, the intake scheme) on the same scale.
 *
 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md#3.4
 */
final class DeclaredClassificationLevels {

	/**
	 * The shipped declaration that carries the block.
	 *
	 * @var string
	 */
	private const DECLARATION = __DIR__ . '/../../Settings/register.d/99-document-clearance.json';

	/**
	 * The levels once read.
	 *
	 * @var array<int, string>|null
	 */
	private static ?array $levels = null;

	/**
	 * The levels, lowest (index 0) to highest.
	 *
	 * @return array<int, string>
	 *
	 * @throws RuntimeException When the shipped declaration cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md#3.4
	 */
	public function ordered(): array {
		if (self::$levels !== null) {
			return self::$levels;
		}

		$raw = file_get_contents(self::DECLARATION);
		$declaration = json_decode((string)$raw, true);
		$levels = ($declaration['components']['schemas']['informatieobject']['configuration'][DocumentClearanceProjector::ANNOTATION]['levels'] ?? null);
		if ($raw === false || is_array($levels) === false || $levels === []) {
			throw new RuntimeException('The informatieobject schema declares no classification levels');
		}

		self::$levels = array_values(array_map('strval', $levels));
		return self::$levels;
	}//end ordered()

	/**
	 * Whether a value is one of the levels.
	 *
	 * @param string $level The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md#3.4
	 */
	public function has(string $level): bool {
		return in_array($level, $this->ordered(), true);
	}//end has()
}//end class
