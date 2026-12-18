<?php

/**
 * A ZGW update that echoes a derived, readOnly field unchanged.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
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
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md#requirement-an-update-may-echo-a-derived-field-unchanged-req-zbr-024
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

/**
 * Lets a ZGW update carry a derived field the store declares readOnly, as long as
 * it carries the value the store holds.
 *
 * A ZGW client that PUTs a zaak sends back what it read, uiterlijkeEinddatumAfdoening
 * included. dossiq derives `deadline` (the statutory term's end) and OpenRegister refuses
 * any write that changes it. An echo of the stored date, in any date spelling, is written
 * as the stored value so the store sees no change; any other value reaches the store as
 * sent and is refused there. Client input is never dropped.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md#requirement-an-update-may-echo-a-derived-field-unchanged-req-zbr-024
 */
class ZgwReadOnlyEcho {

	/**
	 * The derived, readOnly English fields per ZGW resource.
	 *
	 * @var array<string, list<string>>
	 */
	private const FIELDS = [
		'zaak' => ['deadline'],
	];

	/**
	 * The data to save with each unchanged echo of a derived field set to the stored value.
	 *
	 * @param array      $data          The English data the update stores.
	 * @param array|null $existing      The stored object, serialised.
	 * @param array      $mappingConfig The ZGW mapping (`zgwResource`, optional `readOnlyEcho`).
	 *
	 * @return array The data to save
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md#requirement-an-update-may-echo-a-derived-field-unchanged-req-zbr-024
	 */
	public function applyTo(array $data, ?array $existing, array $mappingConfig): array {
		if ($existing === null) {
			return $data;
		}

		$fields = ($mappingConfig['readOnlyEcho'] ?? self::FIELDS[(string)($mappingConfig['zgwResource'] ?? '')] ?? []);
		foreach ($fields as $field) {
			if (array_key_exists($field, $data) === false || array_key_exists($field, $existing) === false) {
				continue;
			}

			if (self::sameDate(sent: $data[$field], stored: $existing[$field]) === true) {
				$data[$field] = $existing[$field];
			}
		}

		return $data;
	}//end applyTo()

	/**
	 * Whether two values name the same calendar date (or are the same value).
	 *
	 * @param mixed $sent   The value the client sent, mapped.
	 * @param mixed $stored The stored value.
	 *
	 * @return bool True when they are the same
	 */
	private static function sameDate(mixed $sent, mixed $stored): bool {
		if ($sent === $stored) {
			return true;
		}

		if (is_string($sent) === false || is_string($stored) === false) {
			return false;
		}

		$sentDay   = self::day(value: $sent);
		$storedDay = self::day(value: $stored);

		return $sentDay !== null && $sentDay === $storedDay;
	}//end sameDate()

	/**
	 * The Y-m-d day a date or date-time string names, or null when it names none.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null The day
	 */
	private static function day(string $value): ?string {
		if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:$|[T ])/', trim($value), $match) !== 1) {
			return null;
		}

		return $match[1];
	}//end day()
}//end class
