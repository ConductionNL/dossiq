<?php

/**
 * Dossiq custody names: the units and people of a custody row, as their display names
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Custody
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Custody;

use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Puts a `<key>Name` beside every unit and person a holding or a takeover request names, so the Custody card reads
 * "Woo en informatie" and "Marloes Bakker" where the rows store the group id and the uid. A unit or person Nextcloud
 * no longer knows keeps its id as its name; an empty value gets no name key.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
 */
class CustodyNames {

	/**
	 * The keys that hold a unit (a Nextcloud group id).
	 *
	 * @var string[]
	 */
	private const UNIT_KEYS = ['organisationUnit', 'unit'];

	/**
	 * The keys that hold a person (a Nextcloud uid).
	 *
	 * @var string[]
	 */
	private const PERSON_KEYS = ['handler', 'movedBy', 'requestedBy', 'holder', 'answeredBy'];

	/**
	 * Constructor.
	 *
	 * @param IUserManager  $userManager  Display names of people.
	 * @param IGroupManager $groupManager Display names of units.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The rows, each with the display names of the units and people it names.
	 *
	 * @param array<int, array<string, mixed>> $rows Holdings or takeover requests.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function withNames(array $rows): array {
		return array_map(fn (array $row): array => ($this->rowWithNames(row: $row) ?? $row), $rows);
	}//end withNames()

	/**
	 * One row with its names, or null for no row.
	 *
	 * @param array<string, mixed>|null $row A holding or a takeover request.
	 *
	 * @return array<string, mixed>|null The row.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function rowWithNames(?array $row): ?array {
		if ($row === null) {
			return null;
		}

		return $this->withPersonNames(row: $this->withUnitNames(row: $row));
	}//end rowWithNames()

	/**
	 * A row with the display name of each unit (group) it names, the id
	 * standing in for a group that no longer exists.
	 *
	 * @param array<string, mixed> $row A holding or a takeover request.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function withUnitNames(array $row): array {
		foreach (self::UNIT_KEYS as $key) {
			$gid = $this->idAt(row: $row, key: $key);
			if ($gid !== '') {
				$row[$key.'Name'] = ($this->groupManager->get($gid)?->getDisplayName() ?? $gid);
			}
		}

		return $row;
	}//end withUnitNames()

	/**
	 * A row with the display name of each person it names, the id standing
	 * in for a user without a display name.
	 *
	 * @param array<string, mixed> $row A holding or a takeover request.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function withPersonNames(array $row): array {
		foreach (self::PERSON_KEYS as $key) {
			$uid = $this->idAt(row: $row, key: $key);
			if ($uid !== '') {
				$row[$key.'Name'] = ($this->userManager->getDisplayName($uid) ?? $uid);
			}
		}

		return $row;
	}//end withPersonNames()

	/**
	 * The id a row holds under a key, trimmed, or '' when it holds none.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string               $key The key.
	 *
	 * @return string The id.
	 */
	private function idAt(array $row, string $key): string {
		$value = ($row[$key] ?? null);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end idAt()
}//end class
