<?php

/**
 * Dossiq requester projection.
 *
 * A case names its requester by one uuid, `requester`, pointing at a
 * `brpPerson`, a `kvkCompany` or an `unregisteredOrganisation` row. The case
 * list, its filter and the case page read three projected fields instead:
 * `initiatorType`, `initiatorSourceId` (the BSN or the KvK number; empty for
 * an organisation without a registry entry) and `initiatorDisplayName`.
 * This class makes those three from the row the uuid names, in the shape the
 * picker writes them (src/services/initiatorSearch.js personResult and
 * companyResult), so a projection made on save reads the same as one a picker
 * made.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\People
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
 * @spec openspec/specs/initiator-display/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Kernel\Contracts\RequesterProjectionInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\TrustedRevealRead;
use Throwable;
use Override;

/**
 * The three projected requester fields of a requester uuid.
 *
 * @spec openspec/specs/initiator-display/spec.md
 */
class RequesterProjection implements RequesterProjectionInterface {

	use SearchesObjects;

	/**
	 * The register sets a requester row lives in, with the type it projects as.
	 *
	 * @var array<string, string>
	 */
	public const SETS = [
		'brpPerson' => 'person',
		'kvkCompany' => 'company',
		'unregisteredOrganisation' => 'organisation',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService The register and the object service.
	 * @param TrustedRevealRead $trusted         Runs the read that shows the BSN.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TrustedRevealRead $trusted = new TrustedRevealRead(),
	) {
	}//end __construct()

	/**
	 * The projection of a requester uuid, or [] when no register set holds it.
	 *
	 * @param string $uuid The requester uuid.
	 *
	 * @return array{initiatorType?: string, initiatorSourceId?: string, initiatorDisplayName?: string}
	 *
	 * @spec openspec/specs/initiator-display/spec.md
	 */
	#[Override]
	public function forRequester(string $uuid): array {
		$source = $this->requesterSource(uuid: $uuid);
		if ($source === null) {
			return [];
		}

		$match = $this->firstMatch(source: $source, uuid: $uuid);
		if ($match === null) {
			return [];
		}

		return $this->shape(type: $match[0], row: $match[1]);
	}//end forRequester()

	/**
	 * The first set holding the requester, as its type and row; a set that cannot be read is skipped.
	 *
	 * @param array{0: object, 1: mixed}  $source The object service and register.
	 * @param string                      $uuid   The requester uuid.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null Null when no set holds it.
	 *
	 * @spec openspec/specs/initiator-display/spec.md
	 */
	private function firstMatch(array $source, string $uuid): ?array {
		[$objectService, $register] = $source;
		foreach (self::SETS as $schema => $type) {
			try {
				$rows = $this->revealedRows(objectService: $objectService, register: $register, schema: $schema, uuid: $uuid);
			} catch (Throwable) {
				continue;
			}

			if (is_array($rows[0] ?? null) === true) {
				return [$type, $rows[0]];
			}
		}

		return null;
	}//end firstMatch()

	/**
	 * The object service and register, when both are in hand and the uuid is not blank.
	 *
	 * @param string $uuid The requester uuid.
	 *
	 * @return array{0: object, 1: mixed}|null Null when one is missing.
	 */
	private function requesterSource(string $uuid): array|null {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if (trim($uuid) === '' || $objectService === null || $register === '') {
			return null;
		}

		return [$objectService, $register];
	}//end requesterSource()

	/**
	 * The rows of one register set holding the requester, with the BSN revealed.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param mixed  $register      The register.
	 * @param string $schema        The schema of the set.
	 * @param string $uuid          The requester uuid.
	 *
	 * @return mixed The rows.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function revealedRows(object $objectService, mixed $register, string $schema, string $uuid): mixed {
		// The projection stores the requester's BSN, which OpenRegister shows only on request.
		return $this->trusted->run(
			fn () => $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['_ids' => [$uuid], '_limit' => 1],
			)
		);
	}//end revealedRows()

	/**
	 * The projection of one register row.
	 *
	 * @param string               $type `person`, `company` or `organisation`.
	 * @param array<string, mixed> $row  The row.
	 *
	 * @return array{initiatorType: string, initiatorSourceId: string, initiatorDisplayName: string}
	 */
	private function shape(string $type, array $row): array {
		// An organisation has no registry number to show: it projects as a company without a source id.
		return match ($type) {
			'organisation' => ['initiatorType' => 'company', 'initiatorSourceId' => '', 'initiatorDisplayName' => (string)($row['name'] ?? '')],
			'company' => [
				'initiatorType' => 'company',
				'initiatorSourceId' => (string)($row['kvkNumber'] ?? ''),
				'initiatorDisplayName' => (string)($row['tradeName'] ?? ''),
			],
			default => $this->personShape(row: $row),
		};
	}//end shape()

	/**
	 * The projection of a person row: the display name, else the parts of the name.
	 *
	 * @param array<string, mixed> $row The person row.
	 *
	 * @return array{initiatorType: string, initiatorSourceId: string, initiatorDisplayName: string}
	 */
	private function personShape(array $row): array {
		$display = trim((string)($row['displayName'] ?? ''));
		if ($display === '') {
			$display = $this->nameOf(row: $row);
		}

		return [
			'initiatorType' => 'person',
			'initiatorSourceId' => (string)($row['citizenServiceNumber'] ?? ''),
			'initiatorDisplayName' => $display,
		];
	}//end personShape()

	/**
	 * A person's name from its given names, prefix and surname.
	 *
	 * @param array<string, mixed> $row The person row.
	 *
	 * @return string The name, '' when the row has no structured name.
	 */
	private function nameOf(array $row): string {
		if (is_array($row['name'] ?? null) === false) {
			return '';
		}

		$parts = [$row['name']['givenNames'] ?? '', $row['name']['namePrefix'] ?? '', $row['name']['surname'] ?? ''];
		return implode(' ', array_filter(array_map(static fn (mixed $part): string => trim((string)$part), $parts)));
	}//end nameOf()
}//end class
