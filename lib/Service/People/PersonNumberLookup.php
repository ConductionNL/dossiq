<?php

/**
 * Finds a person by BSN, exactly, for a caller allowed to look citizens up.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\People
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Kernel\Contracts\PersonNumberLookupInterface;
use OCA\Dossiq\Service\Kcc\GuardedCitizenLookup;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\TrustedRevealRead;
use OCP\IUser;
use Throwable;
use Override;

/**
 * The "zoek op BSN" of the party picker (coordinator decision 24 Oct). A BSN
 * is shown only on request in OpenRegister and takes no part in free text, so
 * finding a person by it is its own lookup:
 *
 * - the guard runs first (`GuardedCitizenLookup`, the KCC rule); a refusal is
 *   recorded and nothing is read;
 * - only a well-formed BSN (nine digits, 11-proef) is looked up;
 * - the person is read under the caller's rights, the filter run trusted
 *   because OpenRegister refuses filtering on an explicit-reveal value;
 * - every answered lookup is recorded, found or not;
 * - the answer names the person, never their number.
 *
 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
 */
class PersonNumberLookup implements PersonNumberLookupInterface {

	use SearchesObjects;

	/**
	 * The fields of a person the picker shows.
	 */
	private const SHOWN = ['id', 'displayName', 'name', 'birth', 'residence', 'indicatieGeheim', '@self'];

	/**
	 * Constructor.
	 *
	 * @param GuardedCitizenLookup $lookups         Who may look a citizen up, and the record.
	 * @param SettingsService      $settingsService The register and the object service.
	 * @param TrustedRevealRead    $trusted         Runs the filter on the BSN.
	 * @param PersonRegistryLookup|null $registry   Asks the connected person registry when the register knows nobody.
	 */
	public function __construct(
		private readonly GuardedCitizenLookup $lookups,
		private readonly SettingsService $settingsService,
		private readonly TrustedRevealRead $trusted,
		private readonly ?PersonRegistryLookup $registry = null,
	) {
	}//end __construct()

	/**
	 * The people with this BSN, or null when the caller may not look citizens up.
	 *
	 * @param IUser  $user The caller.
	 * @param string $bsn  The BSN typed.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @throws Throwable When the register cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
	 */
	#[Override]
	public function find(IUser $user, string $bsn): ?array {
		$bsn = trim($bsn);
		if ($this->lookups->isAllowed(user: $user) === false) {
			$this->lookups->recordRefusal(uid: $user->getUID(), burgerId: $bsn);
			return null;
		}

		if (self::isBsn(value: $bsn) === false) {
			return [];
		}

		$people = $this->people(bsn: $bsn);
		$this->lookups->recordAnswer(user: $user, burgerId: $bsn);

		return array_map(static fn (array $person): array => self::answer(person: $person), $people);
	}//end find()

	/**
	 * The people with this BSN, asking the connected registry when the register
	 * knows nobody; null when the caller may not look citizens up.
	 *
	 * @param IUser  $user The caller.
	 * @param string $bsn  The BSN typed.
	 *
	 * @return array{results: array<int, array<string, mixed>>, notice?: string}|null
	 *
	 * @throws Throwable When the register cannot be read.
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	#[Override]
	public function findWithRegistry(IUser $user, string $bsn): ?array {
		$people = $this->find(user: $user, bsn: $bsn);
		if ($people === null) {
			return null;
		}

		if ($people !== [] || $this->registry === null || self::isBsn(value: trim($bsn)) === false) {
			return ['results' => $people];
		}

		$answer = $this->registry->find(bsn: trim($bsn));
		$answer['results'] = array_map(static fn (array $person): array => self::answer(person: $person), $answer['results']);

		return $answer;
	}//end findWithRegistry()

	/**
	 * Whether a value is a BSN: nine digits that pass the 11-proef.
	 *
	 * @param string $value The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
	 */
	public static function isBsn(string $value): bool {
		if (preg_match('/^[0-9]{9}$/', $value) !== 1) {
			return false;
		}

		$sum = 0;
		for ($i = 0; $i < 8; $i++) {
			$sum += (9 - $i) * (int)$value[$i];
		}

		$sum -= (int)$value[8];

		return $sum % 11 === 0;
	}//end isBsn()

	/**
	 * What the answer holds of one person: the shown fields, without the object's
	 * slug, which for the seeded BRP persons carries the BSN ("brp-999990627";
	 * live 28 Nov 2026), so the answer names the person, never the number.
	 *
	 * @param array<string, mixed> $person The person as read.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
	 */
	private static function answer(array $person): array {
		$shown = array_intersect_key($person, array_flip(self::SHOWN));
		if (isset($shown['@self']) === true && is_array($shown['@self']) === true) {
			unset($shown['@self']['slug']);
		}

		return $shown;
	}//end answer()

	/**
	 * The people with this BSN the caller may read.
	 *
	 * Two steps. The BSN filter runs trusted with row and property rights stood
	 * down, because OpenRegister refuses a filter on a property the caller may
	 * not read (the BSN is readable for dossiq-sensitive only) and a KCC employee
	 * is not in that group; it yields only object ids. Each person is then read
	 * by id under the caller's own rights, so the answer holds what the caller
	 * may see and never the number (live 28 Nov 2026: the one-step trusted
	 * search answered nobody for Daan Verbeek).
	 *
	 * @param string $bsn The BSN.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Throwable When the register cannot be read; the caller answers that, not "nobody".
	 *
	 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
	 */
	private function people(string $bsn): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return [];
		}

		$people = [];
		foreach ($this->matchingIds(objectService: $objectService, register: $register, bsn: $bsn) as $id) {
			$person = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: 'brpPerson', id: $id);
			if ($person !== null) {
				$people[] = $person;
			}
		}

		return $people;
	}//end people()

	/**
	 * The ids of the persons with this BSN, found with row and property rights stood down.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $register      The register.
	 * @param string $bsn           The BSN.
	 *
	 * @return array<int, string>
	 *
	 * @throws Throwable When the register cannot be read.
	 *
 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
	 */
	private function matchingIds(object $objectService, string $register, string $bsn): array {
		$matches = (array)$this->trusted->run(
			fn (): array => $this->searchObjectsAsArraysUnscoped(
				objectService: $objectService,
				register: $register,
				schema: 'brpPerson',
				filters: ['citizenServiceNumber' => $bsn, '_limit' => 5]
			)
		);

		$ids = array_map(static fn (mixed $match): string => (string)($match['id'] ?? ''), $matches);

		return array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));
	}//end matchingIds()
}//end class
