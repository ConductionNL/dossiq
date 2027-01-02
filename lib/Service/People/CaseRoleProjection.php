<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Kernel\Contracts\CaseRoleProjectionInterface;
use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\DelegatesToDossierRegister;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A person linked to a case, projected onto the case's `role` records.
 *
 * The link is the fact a handler creates; the `role` record is what the
 * resolver, the mandate matrix and the Parties widget read, so this keeps
 * one record per link and touches no record it did not write. A link in
 * the generic initiator role also names the requester on the case.
 *
 * @spec openspec/specs/people-on-the-case/spec.md
 */
class CaseRoleProjection implements CaseRoleProjectionInterface {

	use SearchesObjects;
	use DelegatesToDossierRegister {
		context as private requireRegister;
	}

	/**
	 * The generic role that makes a link the case's initiator.
	 */
	public const INITIATOR = 'initiator';

	/**
	 * The register and the configured schemas, read and refused the one shared way.
	 *
	 * @var DossierRegisterInterface
	 */
	private readonly DossierRegisterInterface $dossierRegister;

	/**
	 * @param SettingsService $settingsService OpenRegister access and the configured register and schemas.
	 * @param PersonLinkReader $people Reads a link's name and address.
	 * @param LoggerInterface $logger Says what a link could not become.
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly PersonLinkReader $people,
		private readonly LoggerInterface $logger,
	) {
		$this->dossierRegister = DossierRegisters::over(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Keep the role record of one link: create it, or bring it up to date.
	 *
	 * @param array<string, mixed> $link The link as OpenRegister stores it.
	 *
	 * @return string The role record's uuid, '' when the link produced none.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-001-a-person-linked-to-a-case-shall-become-a-role-record-on-that-case
	 */
	#[Override]
	public function project(array $link): string {
		$seat = $this->seatOf(link: $link);
		$case = $this->caseOf(seat: $seat);
		if ($seat === null || $case === null) {
			// No case or no person named, or not a case: people live on every
			// kind of object, and only a case has role records.
			return '';
		}

		$roleType = $this->linkedRoleType(seat: $seat);
		if ($roleType === null) {
			return '';
		}

		$uuid = $this->saveRole(record: $this->roleRecord(link: $link, seat: $seat));
		$this->nameInitiator(case: $case, link: $link, roleType: $roleType);

		return $uuid;
	}//end project()

	/**
	 * The case, the person and the role type a link names, or null when it names no case or no person.
	 *
	 * @param array<string, mixed> $link The link as OpenRegister stores it.
	 *
	 * @return PersonRoleOnCase|null The seat.
	 */
	private function seatOf(array $link): ?PersonRoleOnCase {
		$caseId = trim((string)($link['objectUuid'] ?? ''));
		$personUid = trim((string)($link['contactUid'] ?? ''));
		if ($caseId === '' || $personUid === '') {
			return null;
		}

		return new PersonRoleOnCase(caseId: $caseId, personUid: $personUid, roleTypeId: trim((string)($link['role'] ?? '')));
	}//end seatOf()

	/**
	 * The case a seat is on, or null when there is no seat or the object is not a case.
	 *
	 * @param PersonRoleOnCase|null $seat The seat.
	 *
	 * @return array<string, mixed>|null The case row.
	 */
	private function caseOf(?PersonRoleOnCase $seat): ?array {
		if ($seat === null) {
			return null;
		}

		return $this->findRow(schemaKey: 'case_schema', id: $seat->caseId);
	}//end caseOf()

	/**
	 * The role type a link names, or null (logged) when this instance has no such role type.
	 *
	 * @param PersonRoleOnCase $seat The case, the person and the role type the link names.
	 *
	 * @return array<string, mixed>|null The role type.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-001-a-person-linked-to-a-case-shall-become-a-role-record-on-that-case
	 */
	private function linkedRoleType(PersonRoleOnCase $seat): ?array {
		$roleType = $this->findRow(schemaKey: 'role_type_schema', id: $seat->roleTypeId);
		if ($roleType === null) {
			$this->logger->info(
				'Dossiq people: a link names no role type of this instance, so no role record was written',
				['case' => $seat->caseId, 'person' => $seat->personUid, 'role' => $seat->roleTypeId]
			);
			return null;
		}

		return $roleType;
	}//end linkedRoleType()

	/**
	 * The role record for a link: the stored one, brought up to date, or a new one.
	 *
	 * @param array<string, mixed> $link The link as OpenRegister stores it.
	 * @param PersonRoleOnCase     $seat The case, the person and the role type.
	 *
	 * @return array<string, mixed> The record to save.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-001-a-person-linked-to-a-case-shall-become-a-role-record-on-that-case
	 */
	private function roleRecord(array $link, PersonRoleOnCase $seat): array {
		$record = $this->existingRole(seat: $seat);
		$record['case'] = $seat->caseId;
		$record['roleType'] = $seat->roleTypeId;
		$record['participant'] = $seat->personUid;
		$record['name'] = $this->people->nameOf(link: $link);
		$record['description'] = trim((string)($link['note'] ?? ''));

		return $record;
	}//end roleRecord()

	/**
	 * Remove the role record of a link that is gone.
	 *
	 * @param array<string, mixed> $link The link as it was.
	 *
	 * @return bool True when a record was removed.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-001-a-person-linked-to-a-case-shall-become-a-role-record-on-that-case
	 */
	#[Override]
	public function retire(array $link): bool {
		$seat = $this->seatOf(link: $link);
		if ($seat === null) {
			return false;
		}

		$uuid = trim((string)($this->existingRole(seat: $seat)['id'] ?? ''));
		$case = $this->findRow(schemaKey: 'case_schema', id: $seat->caseId);
		if ($case !== null) {
			$this->clearInitiator(case: $case, personUid: $seat->personUid);
		}

		if ($uuid === '') {
			return false;
		}

		$this->deleteRole(uuid: $uuid);

		return true;
	}//end retire()

	/**
	 * Delete one role record.
	 *
	 * @param string $uuid The role record's uuid.
	 *
	 * @return void
	 */
	private function deleteRole(string $uuid): void {
		[$objectService, $register] = $this->requireRegister();
		$objectService->deleteObject(
			new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $register, schema: $this->schema(key: 'role_schema')))
		);
	}//end deleteRole()

	/**
	 * The role record this projection already wrote for a link, or a fresh one.
	 *
	 * @param PersonRoleOnCase $seat The case uuid, the person's uid and the role type uuid.
	 *
	 * @return array<string, mixed> The record, [] when there is none yet.
	 */
	private function existingRole(PersonRoleOnCase $seat): array {
		$filters = $this->roleFilters(seat: $seat);

		try {
			[$objectService, $register] = $this->requireRegister();
			$rows = $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $this->schema(key: 'role_schema'),
				filters: $filters,
			);
		} catch (Throwable) {
			return [];
		}

		return $this->firstWithId(rows: $rows);
	}//end existingRole()

	/**
	 * The filters that find a person's role on a case, of one role type when named.
	 *
	 * @param PersonRoleOnCase $seat The case, the person and the role type, or ''.
	 *
	 * @return array<string, mixed>
	 */
	private function roleFilters(PersonRoleOnCase $seat): array {
		$filters = ['case' => $seat->caseId, 'participant' => $seat->personUid, '_limit' => 50];
		if ($seat->roleTypeId !== '') {
			$filters['roleType'] = $seat->roleTypeId;
		}

		return $filters;
	}//end roleFilters()

	/**
	 * The first row that carries an id, flattened, or [] when none does.
	 *
	 * @param array<int, array<string, mixed>> $rows The role rows.
	 *
	 * @return array<string, mixed>
	 */
	private function firstWithId(array $rows): array {
		foreach ($rows as $row) {
			$self = (array)($row['@self'] ?? []);
			$id = trim((string)($row['id'] ?? ($self['id'] ?? '')));
			if ($id !== '') {
				$row['id'] = $id;
				unset($row['@self']);
				return $row;
			}
		}

		return [];
	}//end firstWithId()

	/**
	 * Store a role record, new or existing.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return string The uuid, '' when it could not be read back.
	 */
	private function saveRole(array $record): string {
		[$objectService, $register] = $this->requireRegister();
		$uuid = trim((string)($record['id'] ?? ''));
		unset($record['id']);

		return $this->uuidOf(
			saved: $objectService->saveObject(object: $record, options: $this->roleSaveOptions(register: $register, uuid: $uuid))
		);
	}//end saveRole()

	/**
	 * Where a role record is saved: a new row, or the row with that uuid.
	 *
	 * @param string $register The register id.
	 * @param string $uuid     The role record's uuid, '' for a new one.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function roleSaveOptions(string $register, string $uuid): ObjectSaveOptions {
		$target = new ObjectFindTarget(register: $register, schema: $this->schema(key: 'role_schema'));
		if ($uuid === '') {
			return new ObjectSaveOptions(target: $target);
		}

		return new ObjectSaveOptions(target: $target, uuid: $uuid);
	}//end roleSaveOptions()

	/**
	 * Name the case's initiator from a link in the generic initiator role.
	 *
	 * `requester` and `initiatorType` are left alone on purpose: a user or a
	 * contact is not a row in the requester register, and writing a uid where
	 * a uuid belongs would break the column that reads it.
	 *
	 * @param array<string, mixed> $case The case row.
	 * @param array<string, mixed> $link The link.
	 * @param array<string, mixed> $roleType The role type the link names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-003-an-initiator-link-shall-name-the-requester-on-the-case
	 */
	private function nameInitiator(array $case, array $link, array $roleType): void {
		if (trim((string)($roleType['genericRole'] ?? '')) !== self::INITIATOR) {
			return;
		}

		$case['initiatorDisplayName'] = $this->people->nameOf(link: $link);
		$case['initiatorSourceId'] = trim((string)($link['contactUid'] ?? ''));
		$this->saveCase(case: $case);
	}//end nameInitiator()

	/**
	 * Clear the initiator name when the link that set it is gone.
	 *
	 * @param array<string, mixed> $case The case row.
	 * @param string $personUid The person whose link went.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-003-an-initiator-link-shall-name-the-requester-on-the-case
	 */
	private function clearInitiator(array $case, string $personUid): void {
		if (trim((string)($case['initiatorSourceId'] ?? '')) !== $personUid) {
			return;
		}

		$case['initiatorDisplayName'] = '';
		$case['initiatorSourceId'] = '';
		$this->saveCase(case: $case);
	}//end clearInitiator()

	/**
	 * Store the case row back.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return void
	 */
	private function saveCase(array $case): void {
		$uuid = trim((string)($case['id'] ?? ''));
		if ($uuid === '') {
			return;
		}

		unset($case['id'], $case['@self']);
		[$objectService, $register] = $this->requireRegister();
		$objectService->saveObject(
			object: $case,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $this->schema(key: 'case_schema')),
				uuid: $uuid
			)
		);
	}//end saveCase()

	/**
	 * One object of a configured schema by uuid, or null.
	 *
	 * @param string $schemaKey The configuration key of the schema.
	 * @param string $id The uuid.
	 *
	 * @return array<string, mixed>|null The row with `id`.
	 */
	private function findRow(string $schemaKey, string $id): ?array {
		if ($id === '') {
			return null;
		}

		try {
			[$objectService, $register] = $this->requireRegister();
			$row = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $this->schema(key: $schemaKey), id: $id);
		} catch (Throwable) {
			return null;
		}

		return $this->withId(row: $row, id: $id);
	}//end findRow()

	/**
	 * A found row with its `id` set, or null when nothing was found.
	 *
	 * @param array<string, mixed>|null $row The row as read.
	 * @param string                    $id  The uuid it was read by.
	 *
	 * @return array<string, mixed>|null The row with `id`.
	 */
	private function withId(?array $row, string $id): ?array {
		if ($row === null || $row === []) {
			return null;
		}

		$self = (array)($row['@self'] ?? []);
		$row['id'] = trim((string)($row['id'] ?? ($self['id'] ?? $id)));

		return $row;
	}//end withId()

	/**
	 * A saved object's uuid.
	 *
	 * @param mixed $saved What saveObject returned.
	 *
	 * @return string The uuid.
	 */
	private function uuidOf(mixed $saved): string {
		if (is_object($saved) === true && is_callable([$saved, 'getUuid']) === true) {
			return (string)call_user_func([$saved, 'getUuid']);
		}

		$row = (array)$saved;
		$self = (array)($row['@self'] ?? []);

		return trim((string)($row['id'] ?? ($row['uuid'] ?? ($self['id'] ?? ''))));
	}//end uuidOf()
}//end class
