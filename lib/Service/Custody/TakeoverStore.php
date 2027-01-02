<?php

/**
 * Dossiq takeover store.
 *
 * Reading and writing the takeover records and the cases they are about: the
 * register and schema they live in, the rows a filter answers, the uuid a row
 * carries under either of its two keys, and the refusal each failure earns.
 *
 * Split out of {@see CaseTakeoverRequest}, which was over its complexity
 * ceiling. What is left there is the rules a takeover follows; what moved here
 * is where the records are kept.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Custody
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Custody;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Where takeover records and the cases they are about are kept.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class TakeoverStore {

	use ReadsDossierRows;
	use SearchesObjects;

	/**
	 * The register and the configured schemas, read and refused the one shared way.
	 *
	 * @var DossierRegisterInterface
	 */
	private readonly DossierRegisterInterface $dossierRegister;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param LoggerInterface $logger          Records what could not be read or written.
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->dossierRegister = DossierRegisters::over(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Read takeover rows under a filter.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function rows(array $filters): array {
		return $this->readRows(filters: $filters, pastReadRules: false);
	}//end rows()

	/**
	 * Read the takeover rows of one case, past the caller's read rules.
	 *
	 * Only for a caller the case access guard already let in: the takeover
	 * schema declares no authorization, so a case holder would otherwise not
	 * see a request a colleague asked.
	 *
	 * @param string $caseId The case, trimmed and not empty.
	 * @param int    $limit  The page size.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function rowsOfCase(string $caseId, int $limit): array {
		return $this->readRows(filters: ['caseId' => $caseId, '_limit' => $limit], pastReadRules: true);
	}//end rowsOfCase()

	/**
	 * Read one takeover request by its uuid, past the caller's read rules.
	 *
	 * Only for a caller the case access guard already let in; the caller
	 * checks that the request belongs to that case.
	 *
	 * @param string $takeoverId The request's uuid.
	 *
	 * @return array<string, mixed>|null The request, or null when there is none.
	 *
	 * @throws Throwable When the store cannot be read.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function findOnGuardedCase(string $takeoverId): ?array {
		[$objectService, $register] = $this->context();

		return $this->findObjectAsArrayUnscoped(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: 'case_takeover_schema'),
			id: $takeoverId,
		);
	}//end findOnGuardedCase()

	/**
	 * The one search both row reads share.
	 *
	 * @param array<string, mixed> $filters       The filters.
	 * @param bool                 $pastReadRules Whether to read past the caller's RBAC and organisation.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function readRows(array $filters, bool $pastReadRules): array {
		try {
			[$objectService, $register] = $this->context();
			$schema = $this->schema(key: 'case_takeover_schema');

			if ($pastReadRules === true) {
				return $this->searchObjectsAsArraysUnscoped(
					objectService: $objectService,
					register: $register,
					schema: $schema,
					filters: $filters,
				);
			}

			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: $filters,
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq takeover: the requests could not be read',
				['exception' => $e->getMessage()],
			);

			return [];
		}
	}//end readRows()

	/**
	 * Store a request, new or existing.
	 *
	 * @param array<string, mixed> $record The request.
	 * @param string|null          $uuid   The uuid to update, or null to create.
	 *
	 * @return array<string, mixed> The stored request.
	 *
	 * @throws RefusedException When it could not be stored.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function write(array $record, ?string $uuid): array {
		unset($record['@self'], $record['id'], $record['uuid']);

		try {
			$saved = $this->store(record: $record, uuid: $uuid);
		} catch (Throwable $e) {
			throw $this->unrecorded(previous: $e);
		}

		if ($saved === null) {
			throw $this->unrecorded(previous: null);
		}

		return $saved;
	}//end write()

	/**
	 * Store the holder's answer to a request read on a guarded case, past the caller's write rules.
	 *
	 * The caseTakeover schema declares no authorization, so a non-admin holder could read
	 * the request (findOnGuardedCase) but not save the answer: the refusal or
	 * acceptance failed as 503 takeover-unwritable. Only for a request the
	 * case access guard and requireOnCase() already tied to the caller's case.
	 *
	 * @param array<string, mixed> $record The answered request.
	 *
	 * @return array<string, mixed> The stored request.
	 *
	 * @throws RefusedException When it could not be stored.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function writeAnswer(array $record): array {
		$uuid = $this->uuidOf(row: $record);
		unset($record['@self'], $record['id'], $record['uuid']);

		try {
			[$objectService, $register] = $this->context();
			$saved = $this->saveObjectAsArrayUnscoped(
				objectService: $objectService,
				write: new ObjectWrite(register: $register, schema: $this->schema(key: 'case_takeover_schema'), object: $record, uuid: $uuid)
			);
		} catch (Throwable $e) {
			throw $this->unrecorded(previous: $e);
		}

		if ($saved === null) {
			throw $this->unrecorded(previous: null);
		}

		return $saved;
	}//end writeAnswer()

	/**
	 * Save the request in the register.
	 *
	 * @param array<string, mixed> $record The request, without its metadata.
	 * @param string|null          $uuid   The uuid to update, or null to create.
	 *
	 * @return array<string, mixed>|null The stored row, or null when it could not be read back.
	 *
	 * @throws Throwable When the register is not available or refuses the write.
	 */
	private function store(array $record, ?string $uuid): ?array {
		[$objectService, $register] = $this->context();

		return $this->saveObjectAsArray(
			objectService: $objectService,
			write: new ObjectWrite(register: $register, schema: $this->schema(key: 'case_takeover_schema'), object: $record, uuid: $uuid)
		);
	}//end store()

	/**
	 * The refusal when the request could not be recorded.
	 *
	 * @param Throwable|null $previous The cause, if any.
	 *
	 * @return RefusedException The refusal.
	 */
	private function unrecorded(?Throwable $previous): RefusedException {
		return new RefusedException(
			rule: CaseTakeoverRequest::UNWRITABLE,
			sentence: 'The request could not be recorded, so nobody was asked.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end unrecorded()

	/**
	 * The stored case, or a refusal.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws RefusedException When it cannot be read.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requireCase(string $caseId): array {
		return $this->dossierRegister->requireCase(
			caseId: trim($caseId),
			rule: CaseTakeoverRequest::CASE_UNREADABLE,
			sentence: 'We could not read that case, so nothing was asked.',
		);
	}//end requireCase()

	/**
	 * Apply changes to the stored case.
	 *
	 * @param array<string, mixed> $case    The case as it was read.
	 * @param array<string, mixed> $changes The fields to write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function writeCase(array $case, array $changes): void {
		$caseId = $this->uuidOf(row: $case);
		if ($caseId === '' || $changes === []) {
			return;
		}

		$payload = array_merge($case, $changes);
		unset($payload['@self'], $payload['id'], $payload['uuid']);

		try {
			$this->dossierRegister->saveCase(caseId: $caseId, payload: $payload);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq takeover: the case seat could not be written',
				['caseId' => $caseId, 'exception' => $e->getMessage()],
			);
		}
	}//end writeCase()
}//end class
