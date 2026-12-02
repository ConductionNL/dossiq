<?php

/**
 * Dossiq Co-applicant Seat
 *
 * A resident who files a joint case on the portal names their co-applicant by
 * citizen service number. Portaliq never hands that number on: it provisions
 * (or finds) the co-applicant's own portal account and writes that account's
 * pseudonymous subject into the case's `coApplicantSubject` (portaliq
 * `namedResident`, REQ-RSP-017). This seats that subject on the received case
 * as a role row of the case type's co-applicant role type, the row the
 * portal's "Gedeelde zaken" collection joins over (REQ-PORTAL-031). The
 * co-applicant reaches the case only after signing in with their own DigiD,
 * because a provisioned account stays pending until that sign-in matches it.
 *
 * Written as the system: the resident who filed the case may not write role
 * rows, and the role types are configuration. Seating twice writes one row.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\People
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Seats the co-applicant a portal filing named as a co_initiator role row.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
 */
class CoApplicantSeat {
	use SearchesObjects;

	/**
	 * The case field portaliq writes the co-applicant's subject into.
	 */
	public const SUBJECT_FIELD = 'coApplicantSubject';

	/**
	 * The case field that holds the co-applicant's name as the applicant typed it.
	 */
	public const NAME_FIELD = 'coApplicantName';

	/**
	 * The generic role of the seat.
	 */
	public const GENERIC_ROLE = 'co_initiator';

	/**
	 * The row's name when the applicant typed none.
	 */
	public const DEFAULT_NAME = 'Mede-aanvrager';

	/**
	 * Enough rows to find one role type or one existing seat.
	 */
	private const LIMIT = 20;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The register, the schemas and the object service.
	 * @param LoggerInterface          $logger          Says why a seat was not written.
	 * @param ReferenceId              $ids             Reads the id out of a row or a reference.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ReferenceId $ids = new ReferenceId(),
	) {
	}//end __construct()

	/**
	 * Seat the co-applicant the received case names, and answer the role row's id.
	 *
	 * @param array<string, mixed> $case The received case, serialised.
	 *
	 * @return string The role row's id, '' when the case names nobody or no seat could be written.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
	 */
	public function seat(array $case): string {
		$subject    = trim((string)($case[self::SUBJECT_FIELD] ?? ''));
		$caseId     = $this->ids->idOf(value: $case);
		$caseTypeId = $this->ids->idOf(value: ($case['caseType'] ?? ''));
		$objects    = $this->settingsService->getObjectService();
		$register   = (string)$this->settingsService->getConfigValue('register');
		if ($subject === '' || $caseId === '' || $caseTypeId === '' || $objects === null || $register === '') {
			return '';
		}

		try {
			return (string)$this->runAsSystemIfAvailable(
				objectService: $objects,
				operation: fn (): string => $this->seatAsSystem(
					objects: $objects,
					register: $register,
					seat: ['case' => $caseId, 'caseType' => $caseTypeId, 'subject' => $subject, 'name' => $this->nameOf(case: $case)]
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the co-applicant a portal filing named could not be seated on the case',
				['case' => $caseId, 'exception' => $e->getMessage()]
			);
			return '';
		}
	}//end seat()

	/**
	 * The co-applicant role type a case of this case type would be seated on, '' when it has none.
	 *
	 * The case type's own role type of generic role `co_initiator`, else the
	 * instance-wide one, read as the system: the same choice {@see self::seat()}
	 * makes, so a guard that asks this answers what the seat will do.
	 *
	 * @param string $caseTypeId The case type.
	 *
	 * @return string The role type id.
	 *
	 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
	 */
	public function roleTypeOf(string $caseTypeId): string {
		$objects  = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		if (trim($caseTypeId) === '' || $objects === null || $register === '') {
			return '';
		}

		return (string)$this->runAsSystemIfAvailable(
			objectService: $objects,
			operation: fn (): string => $this->roleTypeFor(objects: $objects, register: $register, caseTypeId: $caseTypeId)
		);
	}//end roleTypeOf()

	/**
	 * The seat's role row id: the existing one, else a new row; '' without a co-applicant role type.
	 *
	 * @param object                                                         $objects  The object service.
	 * @param string                                                         $register The register.
	 * @param array{case: string, caseType: string, subject: string, name: string} $seat The seat.
	 *
	 * @return string
	 */
	private function seatAsSystem(object $objects, string $register, array $seat): string {
		$roleSchema = (string)$this->settingsService->getConfigValue('role_schema');
		$existing   = $this->searchObjectsAsArraysUnscoped(
			objectService: $objects,
			register: $register,
			schema: $roleSchema,
			filters: ['case' => $seat['case'], 'portalSubject' => $seat['subject'], '_limit' => self::LIMIT]
		);
		foreach ($existing as $row) {
			if (($row['case'] ?? null) === $seat['case'] && ($row['portalSubject'] ?? null) === $seat['subject']) {
				return $this->ids->idOf(value: $row);
			}
		}

		$roleType = $this->roleTypeFor(objects: $objects, register: $register, caseTypeId: $seat['caseType']);
		if ($roleType === '') {
			$this->logger->info(
				'Dossiq: the case type declares no co-applicant role type, so the named co-applicant is not seated',
				['case' => $seat['case'], 'caseType' => $seat['caseType']]
			);
			return '';
		}

		// Without a bypass the portal's anonymous evaluation scope outranks
		// runAsSystem(), and the role schema refuses an anonymous create.
		$saved = $this->objectToArrayOrNull(
			value: $objects->saveObject(
				object: [
					'name' => $seat['name'],
					'roleType' => $roleType,
					'case' => $seat['case'],
					'participant' => 'subject:' . $seat['subject'],
					'portalSubject' => $seat['subject'],
				],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $roleSchema)),
				_rbac: false
			)
		);

		return $this->ids->idOf(value: ($saved ?? []));
	}//end seatAsSystem()

	/**
	 * The case type's co-applicant role type, else an instance-wide one, else ''.
	 *
	 * @param object $objects    The object service.
	 * @param string $register   The register.
	 * @param string $caseTypeId The case type.
	 *
	 * @return string The role type id.
	 */
	private function roleTypeFor(object $objects, string $register, string $caseTypeId): string {
		$rows = $this->searchObjectsAsArraysUnscoped(
			objectService: $objects,
			register: $register,
			schema: (string)$this->settingsService->getConfigValue('role_type_schema'),
			filters: ['genericRole' => self::GENERIC_ROLE, '_limit' => self::LIMIT]
		);

		$instanceWide = '';
		foreach ($rows as $row) {
			if (($row['genericRole'] ?? null) !== self::GENERIC_ROLE) {
				continue;
			}

			$owner = $this->ids->idOf(value: ($row['caseType'] ?? ''));
			if ($owner === $caseTypeId) {
				return $this->ids->idOf(value: $row);
			}

			if ($owner === '' && $instanceWide === '') {
				$instanceWide = $this->ids->idOf(value: $row);
			}
		}

		return $instanceWide;
	}//end roleTypeFor()

	/**
	 * The co-applicant's name as typed, else the default.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string
	 */
	private function nameOf(array $case): string {
		$name = $case[self::NAME_FIELD] ?? '';
		if (is_string($name) === false || trim($name) === '') {
			return self::DEFAULT_NAME;
		}

		return mb_substr(trim($name), 0, 255);
	}//end nameOf()
}//end class
