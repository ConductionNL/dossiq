<?php

/**
 * Finds a company by its KvK number, in the register and then in the live registry.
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

use OCA\Dossiq\Kernel\Contracts\CompanyNumberLookupInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\IL10N;
use Throwable;
use Override;

/**
 * The exact KvK lookup of the party picker:
 *
 * - a company already in the register answers from the register;
 * - otherwise the company registry OpenRegister connects (its KvK lookup) is
 *   asked, and a company it knows is taken over into the register, so the
 *   picker can choose it and the registry subscription keeps it current;
 * - with no registry connected the answer says so, instead of an empty list.
 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */
class CompanyNumberLookup implements CompanyNumberLookupInterface {

	use SearchesObjects;

	/**
	 * OpenRegister's KvK lookup, which routes to the configured registry source.
	 */
	public const KVK_LOOKUP = 'OCA\\OpenRegister\\Service\\Integration\\Providers\\KvkLookupInterface';

	/**
	 * The schema companies are kept in.
	 */
	private const SCHEMA = 'kvkCompany';

	/**
	 * Constructor.
	 *
	 * @param SettingsService             $settingsService The register, the object service and OpenRegister's classes.
	 * @param IL10N                       $l10n            The notice's words.
	 * @param RegistryPropertySource|null $propertySource  integriq's `kvk` source, asked when OpenRegister's lookup is not connected.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IL10N $l10n,
		private readonly ?RegistryPropertySource $propertySource = null,
	) {
	}//end __construct()

	/**
	 * The companies with this KvK number, and a notice when the registry could not be asked.
	 *
	 * @param string $kvkNumber The KvK number typed.
	 *
	 * @return array{results: array<int, array<string, mixed>>, notice?: string}
	 *
	 * @throws Throwable When the register cannot be read.
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	#[Override]
	public function find(string $kvkNumber): array {
		$kvkNumber = trim($kvkNumber);
		if (preg_match('/^[0-9]{8}$/', $kvkNumber) !== 1) {
			return ['results' => []];
		}

		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return ['results' => []];
		}

		$known = $this->knownCompanies(where: ['objectService' => $objectService, 'register' => $register], kvkNumber: $kvkNumber);
		if ($known !== []) {
			return ['results' => $known];
		}

		return $this->fromRegistry(objectService: $objectService, register: $register, kvkNumber: $kvkNumber);
	}//end find()

	/**
	 * The companies the register already holds under this KvK number.
	 *
	 * @param array{objectService: object, register: string} $where     OpenRegister's object service, and the register.
	 * @param string                                         $kvkNumber The KvK number.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Throwable When the register cannot be read.
	 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private function knownCompanies(array $where, string $kvkNumber): array {
		return $this->searchObjectsAsArrays(
			...$where,
			schema: self::SCHEMA,
			filters: ['kvkNumber' => $kvkNumber, '_limit' => 5]
		);
	}//end knownCompanies()

	/**
	 * Ask the connected registry, and take a company it knows over into the register.
	 *
	 * @param object $objectService The object service.
	 * @param string $register      The register.
	 * @param string $kvkNumber     The KvK number.
	 *
	 * @return array{results: array<int, array<string, mixed>>, notice?: string}
	 *
	 * @throws Throwable When the register refuses the company.
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private function fromRegistry(object $objectService, string $register, string $kvkNumber): array {
		$answer = $this->registryAnswer(kvkNumber: $kvkNumber);
		if ($answer === null) {
			return ['results' => [], 'notice' => $this->notConnected()];
		}

		$row = self::rowFor(answer: $answer, kvkNumber: $kvkNumber);
		if ($row === null) {
			return ['results' => [], 'notice' => $this->l10n->t('The company registry knows no company with this KvK number.')];
		}

		$taken = $this->takeOver(objectService: $objectService, register: $register, company: self::companyOf(row: $row));
		if ($taken === null) {
			return ['results' => [], 'notice' => $this->l10n->t('The company was found in the registry but could not be added. Try again later.')];
		}

		return ['results' => [$taken]];
	}//end fromRegistry()

	/**
	 * The registry's answer for a KvK number: OpenRegister's lookup when it is
	 * connected, else integriq's `kvk` property source, else null.
	 *
	 * Both answer KvK Zoeken rows (`kvkNummer`, `naam`, `adres`, `type`), so the
	 * row is read the same way whichever answered.
	 *
	 * @param string $kvkNumber The KvK number.
	 *
	 * @return array<string, mixed>|null The answer with its `results`, or null when no registry answers.
	 *
	 * @spec openspec/specs/initiator-selection/spec.md
	 */
	private function registryAnswer(string $kvkNumber): ?array {
		$lookup = $this->settingsService->getOpenRegisterClass(class: self::KVK_LOOKUP);
		if ($lookup !== null && method_exists($lookup, 'lookupByKvkNumber') === true) {
			$answer = (array)$lookup->lookupByKvkNumber($kvkNumber);
			if (($answer['unavailable'] ?? false) !== true) {
				return $answer;
			}
		}

		$record = $this->propertySource?->record(provider: 'kvk', identifier: $kvkNumber);
		if ($record === null) {
			return null;
		}

		return ['results' => [$record]];
	}//end registryAnswer()

	/**
	 * Store a company from the registry; the app keeps it, so row rights stand down.
	 *
	 * @param object               $objectService The object service.
	 * @param string               $register      The register.
	 * @param array<string, mixed> $company       The company.
	 *
	 * @return array<string, mixed>|null The stored company, or null when it cannot be read back as one.
	 *
	 * @throws Throwable When the register refuses the company; the controller answers that.
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private function takeOver(object $objectService, string $register, array $company): ?array {
		return $this->saveObjectAsArrayUnscoped(
			objectService: $objectService,
			write: new ObjectWrite(register: $register, schema: self::SCHEMA, object: $company)
		);
	}//end takeOver()

	/**
	 * The words for "no registry is connected".
	 *
	 * @return string
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private function notConnected(): string {
		return $this->l10n->t('No company registry is connected, so only companies already known here are found.');
	}//end notConnected()

	/**
	 * The registry's row for this number: the head office when there is one, else the first.
	 *
	 * @param array<string, mixed> $answer    The lookup's answer, `{ results, total }`.
	 * @param string               $kvkNumber The number asked for.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	public static function rowFor(array $answer, string $kvkNumber): ?array {
		$found = null;
		foreach ((array)($answer['results'] ?? []) as $row) {
			if (is_array($row) === false || (string)($row['kvkNummer'] ?? '') !== $kvkNumber) {
				continue;
			}

			if (($row['type'] ?? '') === 'hoofdvestiging') {
				return $row;
			}

			$found ??= $row;
		}

		return $found;
	}//end rowFor()

	/**
	 * A registry row (KvK Zoeken naming) as a company of the register.
	 *
	 * @param array<string, mixed> $row The registry's row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	public static function companyOf(array $row): array {
		$kvkNumber = (string)$row['kvkNummer'];
		$tradeName = trim((string)($row['naam'] ?? ''));
		if ($tradeName === '') {
			$tradeName = $kvkNumber;
		}

		$company = ['kvkNumber' => $kvkNumber, 'tradeName' => $tradeName];
		if (is_string($row['rechtsvorm'] ?? null) === true && $row['rechtsvorm'] !== '') {
			$company['legalForm'] = $row['rechtsvorm'];
		}

		$address = self::addressOf(row: $row);
		if ($address !== []) {
			$company['address'] = $address;
		}

		return $company;
	}//end companyOf()

	/**
	 * The visiting address of a registry row, in the register's naming.
	 *
	 * @param array<string, mixed> $row The registry's row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	private static function addressOf(array $row): array {
		$source = ($row['adres']['binnenlandsAdres'] ?? null);
		if (is_array($source) === false) {
			return [];
		}

		$address = [];
		foreach (['straatnaam' => 'streetName', 'postcode' => 'postcode', 'plaats' => 'place'] as $from => $to) {
			if (is_string($source[$from] ?? null) === true && $source[$from] !== '') {
				$address[$to] = $source[$from];
			}
		}

		if (is_numeric($source['huisnummer'] ?? null) === true) {
			$address['houseNumber'] = (int)$source['huisnummer'];
		}

		return $address;
	}//end addressOf()
}//end class
