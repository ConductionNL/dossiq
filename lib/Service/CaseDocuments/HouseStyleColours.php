<?php

/**
 * The colour replacements of a starting document's house style.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

/**
 * Map a file's declared colours to the house style's primary colour and its lighter and darker steps.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 */
final class HouseStyleColours {

	/**
	 * Colour roles, as the share of white (positive) or black (negative) mixed into the primary colour.
	 */
	private const ROLES = [
		'primary' => 0.0,
		'primary-hover' => -0.2,
		'primary-light' => 0.9,
	];

	/**
	 * The colour replacements, from the file's hex value to the role's colour.
	 *
	 * @param array<string, mixed>                               $style The declaration.
	 * @param array{name: string, primary: string, logo: string} $house The house style.
	 *
	 * @return array<string, string> Upper-case six-digit hex, from => to.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
	 */
	public function replacements(array $style, array $house): array {
		if ($house['primary'] === '') {
			return [];
		}

		$colours = [];
		foreach ((array)($style['colours'] ?? []) as $from => $role) {
			$from = strtoupper(ltrim((string)$from, '#'));
			if (preg_match('/^[0-9A-F]{6}$/', $from) !== 1 || isset(self::ROLES[$role]) === false) {
				continue;
			}

			$colours[$from] = $this->mix(hex: $house['primary'], share: self::ROLES[$role]);
		}

		return $colours;
	}//end replacements()

	/**
	 * A colour mixed with white (positive share) or black (negative share).
	 *
	 * @param string $hex   Six hex digits.
	 * @param float  $share The share of white or black, -1 to 1.
	 *
	 * @return string Six upper-case hex digits.
	 */
	private function mix(string $hex, float $share): string {
		$target = 0;
		if ($share > 0) {
			$target = 255;
		}

		$weight = abs($share);
		$out = '';
		foreach (str_split($hex, 2) as $channel) {
			$value = hexdec($channel);
			$out .= sprintf('%02X', (int)round(((float)$value * (1.0 - $weight)) + ((float)$target * $weight)));
		}

		return $out;
	}//end mix()
}//end class
