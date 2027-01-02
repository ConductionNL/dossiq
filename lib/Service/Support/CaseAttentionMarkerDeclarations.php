<?php

/**
 * Dossiq: the panels a marker may point at and the markers every case type ships
 *
 * Both lists are data, read from `lib/Settings/case-attention-markers.json`, so
 * a panel or a shipped marker is added there and not in the service code.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use JsonException;
use RuntimeException;

/**
 * Reads the attention marker declarations that ship with the app.
 *
 * @spec openspec/specs/case-management/spec.md
 */
final class CaseAttentionMarkerDeclarations {

	private const FILE = __DIR__ . '/../../Settings/case-attention-markers.json';

	/**
	 * The panels of the case page a marker may point at.
	 *
	 * @return array<int, string> The panel ids.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public static function panels(): array {
		return self::read(key: 'panels');
	}//end panels()

	/**
	 * The markers every case type carries unless it declares its own.
	 *
	 * @return array<int, array<string, string>> The declarations.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public static function shippedMarkers(): array {
		return self::read(key: 'shippedMarkers');
	}//end shippedMarkers()

	/**
	 * One list of the declarations file.
	 *
	 * @param string $key The list.
	 *
	 * @return array<int, mixed> The list.
	 *
	 * @throws RuntimeException When the file is missing or is not the expected shape.
	 */
	private static function read(string $key): array {
		try {
			$decoded = json_decode((string)file_get_contents(self::FILE), true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $exception) {
			throw new RuntimeException('The attention marker declarations are not valid JSON.', 0, $exception);
		}

		if (is_array($decoded) === false || is_array($decoded[$key] ?? null) === false) {
			throw new RuntimeException("The attention marker declarations lack the list '{$key}'.");
		}

		return $decoded[$key];
	}//end read()
}//end class
