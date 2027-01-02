<?php

/**
 * Asks the connected person registry (BRP) for a BSN and takes the person over into the register.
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
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\IL10N;
use Throwable;

/**
 * The second step of "zoek op BSN": when the register knows nobody with the
 * number, OpenRegister's BRP lookup (routed to the configured registry source)
 * is asked. A person it knows is taken over into the register, so the picker
 * can choose them and the registry subscription keeps them current. With no
 * registry connected the answer says so. The caller has already passed the
 * citizen lookup guard, which records the lookup.
 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */
class PersonRegistryLookup {

	use SearchesObjects;

	/**
	 * OpenRegister's BRP lookup.
	 */
	public const BRP_LOOKUP = 'OCA\\OpenRegister\\Service\\Integration\\Providers\\BrpPersonProviderInterface';

	/**
	 * Constructor.
	 *
	 * @param SettingsService             $settingsService The register, the object service and OpenRegister's classes.
	 * @param IL10N                       $l10n            The notice's words.
	 * @param RegistryPropertySource|null $propertySource  integriq's `brp` source, asked when OpenRegister's lookup is not connected.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IL10N $l10n,
		private readonly ?RegistryPropertySource $propertySource = null,
	) {
	}//end __construct()

	/**
	 * The person the registry knows under this BSN, taken over; or a notice.
	 *
	 * @param string $bsn A well-formed BSN.
	 *
	 * @return array{results: array<int, array<string, mixed>>, notice?: string}
	 *
	 * @throws Throwable When the register refuses the person.
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	public function find(string $bsn): array {
		$answer = $this->registryAnswer(bsn: $bsn);
		if ($answer === null) {
			return ['results' => [], 'notice' => $this->notConnected()];
		}

		$row = ($answer['results'][0] ?? null);
		if (is_array($row) === false) {
			return ['results' => [], 'notice' => $this->l10n->t('The person registry knows nobody with this BSN.')];
		}

		$taken = $this->takeOver(person: self::personOf(row: $row, bsn: $bsn));
		if ($taken === null) {
			return ['results' => [], 'notice' => $this->l10n->t('The person was found in the registry but could not be added. Try again later.')];
		}

		return ['results' => [$taken]];
	}//end find()

	/**
	 * The registry's answer for a BSN: OpenRegister's lookup when it is
	 * connected, else integriq's `brp` property source, else null.
	 *
	 * Both answer Haal Centraal persons (`naam`, `geboorte`, `verblijfplaats`),
	 * so personOf() reads the row whichever answered.
	 *
	 * @param string $bsn The BSN, already checked by the caller.
	 *
	 * @return array<string, mixed>|null The answer with its `results`, or null when no registry answers.
	 *
	 * @spec openspec/specs/initiator-selection/spec.md
	 */
	private function registryAnswer(string $bsn): ?array {
		$lookup = $this->settingsService->getOpenRegisterClass(class: self::BRP_LOOKUP);
		if ($lookup !== null && method_exists($lookup, 'lookupByBsn') === true) {
			$answer = (array)$lookup->lookupByBsn($bsn);
			if (($answer['unavailable'] ?? false) !== true) {
				return $answer;
			}
		}

		$record = $this->propertySource?->record(provider: 'brp', identifier: $bsn);
		if ($record === null) {
			return null;
		}

		return ['results' => [$record]];
	}//end registryAnswer()

	/**
	 * The words for "no registry is connected".
	 *
	 * @return string
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private function notConnected(): string {
		return $this->l10n->t('No person registry is connected, so only people already known here are found.');
	}//end notConnected()

	/**
	 * Store the person; the app keeps them, so row rights stand down.
	 *
	 * @param array<string, mixed> $person The person.
	 *
	 * @return array<string, mixed>|null The stored person, or null when it cannot be read back as one.
	 *
	 * @throws Throwable When the register refuses the person; the controller answers that.
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private function takeOver(array $person): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return null;
		}

		return $this->saveObjectAsArrayUnscoped(
			objectService: $objectService,
			write: new ObjectWrite(register: $register, schema: 'brpPerson', object: $person)
		);
	}//end takeOver()

	/**
	 * A HaalCentraal person as a person of the register.
	 *
	 * @param array<string, mixed> $row The registry's person.
	 * @param string               $bsn The BSN asked for.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	public static function personOf(array $row, string $bsn): array {
		$name   = self::nameOf(row: $row);
		$person = [
			'citizenServiceNumber' => $bsn,
			'name' => $name,
			'displayName' => self::displayNameOf(name: $name, bsn: $bsn),
		];

		return array_merge($person, self::detailsOf(row: $row));
	}//end personOf()

	/**
	 * The name parts of a HaalCentraal person, in the register's naming.
	 *
	 * @param array<string, mixed> $row The registry's person.
	 *
	 * @return array{givenNames: string, namePrefix: string, surname: string}
	 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function nameOf(array $row): array {
		return [
			'givenNames' => self::text(value: $row['naam']['voornamen'] ?? null),
			'namePrefix' => self::text(value: $row['naam']['voorvoegsel'] ?? null),
			'surname' => self::text(value: $row['naam']['geslachtsnaam'] ?? null),
		];
	}//end nameOf()

	/**
	 * The name parts joined, or the BSN when the registry gave no name.
	 *
	 * @param array<string, string> $name The name parts.
	 * @param string                $bsn  The BSN asked for.
	 *
	 * @return string
	 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function displayNameOf(array $name, string $bsn): string {
		$displayName = trim(implode(' ', array_filter($name, static fn (string $part): bool => $part !== '')));
		if ($displayName === '') {
			return $bsn;
		}

		return $displayName;
	}//end displayNameOf()

	/**
	 * The birth date, residence and secrecy flag of a HaalCentraal person, each only when the registry has it.
	 *
	 * @param array<string, mixed> $row The registry's person.
	 *
	 * @return array<string, mixed>
	 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function detailsOf(array $row): array {
		$details = [];
		$birth   = self::text(value: $row['geboorte']['datum']['datum'] ?? null);
		if ($birth !== '') {
			$details['birth'] = ['date' => $birth];
		}

		$residence = self::residenceOf(row: $row);
		if ($residence !== []) {
			$details['residence'] = $residence;
		}

		if (($row['geheimhoudingPersoonsgegevens'] ?? false) === true) {
			$details['indicatieGeheim'] = true;
		}

		return $details;
	}//end detailsOf()

	/**
	 * The residence of a HaalCentraal person, in the register's naming.
	 *
	 * @param array<string, mixed> $row The registry's person.
	 *
	 * @return array<string, mixed>
	 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function residenceOf(array $row): array {
		$address = ($row['verblijfplaats']['verblijfadres'] ?? null);
		if (is_array($address) === false) {
			return [];
		}

		$residence = [];
		$street    = self::text(value: $address['officieleStraatnaam'] ?? ($address['korteStraatnaam'] ?? null));
		if ($street !== '') {
			$residence['street'] = $street;
		}

		if (is_numeric($address['huisnummer'] ?? null) === true) {
			$residence['houseNumber'] = (int)$address['huisnummer'];
		}

		return array_merge($residence, self::placeOf(address: $address));
	}//end residenceOf()

	/**
	 * The postcode and city of an address, each only when present.
	 *
	 * @param array<string, mixed> $address The registry's address.
	 *
	 * @return array<string, string>
	 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function placeOf(array $address): array {
		$place = [];
		foreach (['postcode' => 'postcode', 'woonplaats' => 'city'] as $from => $to) {
			$value = self::text(value: $address[$from] ?? null);
			if ($value !== '') {
				$place[$to] = $value;
			}
		}

		return $place;
	}//end placeOf()

	/**
	 * A scalar as trimmed text, empty when absent.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()
}//end class
