<?php

/**
 * Dossiq Doorverbinding Service.
 *
 * Warm-transfer orchestration: captures an immutable context-snapshot at
 * transfer time, records the doorverbinding, and lets the receiving specialist
 * accept or reject. Handover notes are append-only; the original context
 * snapshot is never mutated, preserving the full context trail.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\DoorverbindingServiceInterface;
use OCA\Dossiq\Service\Support\CastArray;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Orchestrates warm doorverbindingen with immutable context-overdracht.
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
 */
class DoorverbindingService implements DoorverbindingServiceInterface {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/*
	 * NO createContextSnapshot() HERE.
	 *
	 * It JSON-encoded a context snapshot for a warm transfer and had no
	 * caller — not even `initiateWarmTransfer()` below, which builds and
	 * persists the doorverbinding record itself. The snapshot the class
	 * docblock describes is produced on the live path; this was a second,
	 * unreached builder for it.
	 */

	/**
	 * Initiate a warm transfer and persist the doorverbinding record.
	 *
	 * @param array<string, mixed> $data The transfer fields.
	 *
	 * @return array<string, mixed> The created doorverbinding record.
	 *
	 * @throws RuntimeException When the schema is unconfigured or the write fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
	 */
	#[Override]
	public function initiateWarmTransfer(array $data): array {
		$interactionId = trim((string)($data['interactionId'] ?? ''));
		$fromEmployeeId = trim((string)($data['fromEmployeeId'] ?? ''));
		if ($interactionId === '' || $fromEmployeeId === '') {
			throw new RuntimeException('contactmomentId and vanMedewerkerId are required');
		}

		$target = $this->resolve();

		$record = $this->transferRecord(data: $data, interactionId: $interactionId, fromEmployeeId: $fromEmployeeId);

		$created = $this->saveTransferRecord(target: $target, record: $record);

		return $this->toArray(result: $created);
	}//end initiateWarmTransfer()

	/**
	 * The doorverbinding record a warm transfer starts with.
	 *
	 * @param array<string, mixed> $data           The transfer fields.
	 * @param string               $interactionId  The trimmed contactmoment id.
	 * @param string               $fromEmployeeId The trimmed transferring employee id.
	 *
	 * @return array<string, mixed> The record to save.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
	 */
	private function transferRecord(array $data, string $interactionId, string $fromEmployeeId): array {
		return [
			'interactionId' => $interactionId,
			'fromEmployeeId' => $fromEmployeeId,
			'toEmployeeId' => ($data['toEmployeeId'] ?? null),
			'toQueue' => ($data['toQueue'] ?? null),
			'transferReason' => (string)($data['transferReason'] ?? ''),
			'contextTransfer' => (string)($data['contextTransfer'] ?? ''),
			'contextSnapshot' => (string)($data['contextSnapshot'] ?? '{}'),
			'geaccepteerd' => null,
			'warmTransferStarted' => date('c'),
		];
	}//end transferRecord()

	/**
	 * Save a new doorverbinding record, turning any failure into one RuntimeException.
	 *
	 * @param array{0: object, 1: string, 2: string} $target The ObjectService, register and schema.
	 * @param array<string, mixed>                   $record The record to save.
	 *
	 * @return mixed The created object.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
	 */
	private function saveTransferRecord(array $target, array $record): mixed {
		[$objectService, $register, $schema] = $target;

		try {
			return $objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to initiate doorverbinding: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
			throw new RuntimeException('Could not initiate doorverbinding');
		}
	}//end saveTransferRecord()

	/**
	 * Mark a doorverbinding as accepted by the receiving specialist.
	 *
	 * @param string $doorverbindingId The doorverbinding UUID.
	 * @param string $callerUid The UID of the medewerker answering this transfer.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When already answered, caller is not the assigned recipient, or the update fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
	 */
	#[Override]
	public function acceptTransfer(string $doorverbindingId, string $callerUid = ''): array {
		return $this->answer(
			doorverbindingId: $doorverbindingId,
			callerUid: $callerUid,
			answer: ['geaccepteerd' => true, 'acceptanceTime' => date('c')]
		);
	}//end acceptTransfer()

	/**
	 * Mark a doorverbinding as rejected with a reason.
	 *
	 * @param string $doorverbindingId The doorverbinding UUID.
	 * @param string $reason The rejection reason.
	 * @param string $callerUid The UID of the medewerker answering this transfer.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When already answered, caller is not the assigned recipient, reason missing, or update fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
	 */
	#[Override]
	public function rejectTransfer(string $doorverbindingId, string $reason, string $callerUid = ''): array {
		$reason = trim($reason);
		if ($reason === '') {
			throw new RuntimeException('Rejection reason is required');
		}

		return $this->answer(
			doorverbindingId: $doorverbindingId,
			callerUid: $callerUid,
			answer: ['geaccepteerd' => false, 'rejectedReason' => $reason]
		);
	}//end rejectTransfer()

	/**
	 * Save an answer to a transfer the caller may answer, with the snapshot it carried.
	 *
	 * @param string               $doorverbindingId The doorverbinding UUID.
	 * @param string               $callerUid        The UID of the medewerker answering, or ''.
	 * @param array<string, mixed> $answer           The answer fields, without the snapshot.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When not found, already answered, the caller is not the recipient, or the update fails.
	 */
	private function answer(string $doorverbindingId, string $callerUid, array $answer): array {
		[$asAddressee, $current] = $this->assertAnswerable(doorverbindingId: $doorverbindingId, callerUid: $callerUid);
		$answer['contextSnapshot'] = self::snapshotOf(record: $current);

		return $this->saveAnswer(doorverbindingId: $doorverbindingId, answer: $answer, asAddressee: $asAddressee);
	}//end answer()

	/**
	 * Persist an answer, past the caller's RBAC when they were read as the addressee.
	 *
	 * @param string               $doorverbindingId The doorverbinding UUID.
	 * @param array<string, mixed> $answer           The answer fields to store.
	 * @param bool                 $asAddressee      Whether assertAnswerable() read the transfer as its addressee.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When the update fails.
	 */
	private function saveAnswer(string $doorverbindingId, array $answer, bool $asAddressee): array {
		if ($asAddressee === true) {
			return $this->updateAsAddressee(doorverbindingId: $doorverbindingId, patch: $answer);
		}

		return $this->update(doorverbindingId: $doorverbindingId, patch: $answer);
	}//end saveAnswer()

	/**
	 * Refuse when the doorverbinding is already answered or the caller is not its recipient.
	 *
	 * A transfer is created by the agent and OpenRegister lets only its owner
	 * read it, so the named specialist could never answer it. When the caller's
	 * own read finds nothing, the transfer is read past the caller's RBAC (within
	 * the organisation) and admitted only when `toEmployeeId` names the caller;
	 * for anyone else it stays not found (coordinator decision, 9 Dec 2026).
	 *
	 * @param string $doorverbindingId The doorverbinding UUID.
	 * @param string $callerUid        The UID of the medewerker answering, or ''.
	 *
	 * @return array{0: bool, 1: array<string, mixed>} Whether the transfer was read as its addressee
	 *                                                (past the caller's RBAC), and the transfer as read.
	 *
	 * @throws RuntimeException When not found, already answered or the caller is not the assigned recipient.
	 */
	private function assertAnswerable(string $doorverbindingId, string $callerUid): array {
		$asAddressee = false;
		try {
			$current = $this->load(doorverbindingId: $doorverbindingId);
		} catch (RuntimeException $notReadable) {
			$current = $this->loadAsAddressee(doorverbindingId: $doorverbindingId, callerUid: $callerUid, notFound: $notReadable);
			$asAddressee = true;
		}

		// The schema field is `geaccepteerd`; rows written before that fix may carry `accepted`.
		if (($current['geaccepteerd'] ?? ($current['accepted'] ?? null)) !== null) {
			throw new RuntimeException('Doorverbinding already answered');
		}

		$assignedTo = ($current['toEmployeeId'] ?? null);
		if ($assignedTo !== null && $callerUid !== '' && $assignedTo !== $callerUid) {
			throw new RuntimeException('Not authorized to answer this doorverbinding');
		}

		return [$asAddressee, $current];
	}//end assertAnswerable()

	/**
	 * The transfer's context snapshot as the JSON string the schema stores.
	 *
	 * OpenRegister reads a JSON-looking string back as an array, and a patch that
	 * leaves the key out re-encodes it: an empty `{}` came back as `[]`. The answer
	 * therefore writes the snapshot it read, unchanged.
	 *
	 * @param array<string, mixed> $record The transfer as read.
	 *
	 * @return string The snapshot, `{}` when there is none.
	 */
	private static function snapshotOf(array $record): string {
		$snapshot = ($record['contextSnapshot'] ?? '{}');
		if (is_string($snapshot) === true) {
			return $snapshot;
		}

		if (is_array($snapshot) === false || $snapshot === []) {
			return '{}';
		}

		return (string)json_encode($snapshot, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}//end snapshotOf()

	/**
	 * A transfer the caller may not read, read past their RBAC when it names them as its addressee.
	 *
	 * @param string           $doorverbindingId The doorverbinding UUID.
	 * @param string           $callerUid        The UID of the medewerker answering, or ''.
	 * @param RuntimeException $notFound         The refusal of the caller's own read, rethrown for anyone else.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @throws RuntimeException When the transfer does not exist or does not name the caller.
	 */
	private function loadAsAddressee(string $doorverbindingId, string $callerUid, RuntimeException $notFound): array {
		if ($callerUid === '') {
			throw $notFound;
		}

		[$objectService, $register, $schema] = $this->resolve();
		try {
			$record = $this->toArray(
				result: $objectService->find($doorverbindingId, new ObjectFindOptions(register: $register, schema: $schema), _rbac: false)
			);
		} catch (Throwable $e) {
			throw $notFound;
		}

		if ((string)($record['toEmployeeId'] ?? '') !== $callerUid) {
			// Do not disclose a transfer to anyone but its addressee.
			throw $notFound;
		}

		return $record;
	}//end loadAsAddressee()

	/**
	 * Append handover notes to a doorverbinding without overwriting prior notes.
	 *
	 * @param string $doorverbindingId The doorverbinding UUID.
	 * @param string $notes The notes to append.
	 * @param string $specialistUid The appending specialist UID.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When the update fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T08
	 */
	public function appendContextNotes(string $doorverbindingId, string $notes, string $specialistUid): array {
		$current = $this->load(doorverbindingId: $doorverbindingId);
		$existing = (string)($current['contextTransfer'] ?? '');

		$entry = '[' . date('c') . ' ' . $specialistUid . '] ' . trim($notes);
		$merged = $entry;
		if ($existing !== '') {
			$merged = $existing . "\n" . $entry;
		}

		return $this->update(doorverbindingId: $doorverbindingId, patch: ['contextTransfer' => $merged]);
	}//end appendContextNotes()

	/**
	 * Load a doorverbinding record by id.
	 *
	 * @param string $doorverbindingId The doorverbinding UUID.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @throws RuntimeException When not found or unconfigured.
	 */
	private function load(string $doorverbindingId): array {
		[$objectService, $register, $schema] = $this->resolve();

		try {
			$record = $this->toArray(result: $objectService->find($doorverbindingId, new ObjectFindOptions(register: $register, schema: $schema)));
		} catch (Throwable $e) {
			throw new RuntimeException('Doorverbinding not found');
		}

		if ($record === []) {
			throw new RuntimeException('Doorverbinding not found');
		}

		return $record;
	}//end load()

	/**
	 * Persist a partial update to a doorverbinding.
	 *
	 * @param string               $doorverbindingId The doorverbinding UUID.
	 * @param array<string, mixed> $patch            The fields to update.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When the update fails.
	 */
	private function update(string $doorverbindingId, array $patch): array {
		[$objectService, $register, $schema] = $this->resolve();

		return $this->guardedWrite(
			write: fn (): mixed => $this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $doorverbindingId,
				changes: $patch
			)
		);
	}//end update()

	/**
	 * Persist the addressee's answer past their RBAC, after assertAnswerable() read the transfer as its addressee.
	 *
	 * @param string               $doorverbindingId The doorverbinding UUID.
	 * @param array<string, mixed> $patch            The fields to update.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When the update fails.
	 */
	private function updateAsAddressee(string $doorverbindingId, array $patch): array {
		[$objectService, $register, $schema] = $this->resolve();

		// OpenRegister's patchObject() looks its target up under the caller's
		// read rules whatever the flags, so the addressee's patch found nothing
		// ("Object not found in magic table"). Read and save past RBAC instead.
		return $this->guardedWrite(
			write: function () use ($objectService, $register, $schema, $doorverbindingId, $patch): mixed {
				$stored = $this->findObjectAsArrayUnscoped(objectService: $objectService, register: $register, schema: $schema, id: $doorverbindingId);
				if ($stored === null) {
					throw new RuntimeException('Doorverbinding not found');
				}

				unset($stored['@self'], $stored['id'], $stored['uuid']);
				return $this->saveObjectAsArrayUnscoped(
					objectService: $objectService,
					write: new ObjectWrite(register: $register, schema: $schema, object: array_merge($stored, $patch), uuid: $doorverbindingId)
				);
			}
		);
	}//end updateAsAddressee()

	/**
	 * Run a doorverbinding write; a failure is logged and reported as one generic error.
	 *
	 * @param callable $write Performs the write and returns what OpenRegister stored.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws RuntimeException When the write fails.
	 */
	private function guardedWrite(callable $write): array {
		try {
			$updated = $write();
		} catch (Throwable $e) {
			$this->logUpdateFailure(error: $e);
			throw new RuntimeException('Could not update doorverbinding');
		}

		return $this->toArray(result: $updated);
	}//end guardedWrite()

	/**
	 * Log a failed doorverbinding write.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return void
	 */
	private function logUpdateFailure(Throwable $error): void {
		$this->logger->error(
			'Dossiq: failed to update doorverbinding: ' . $error->getMessage(),
			['app' => AppIdentity::APP_ID],
		);
	}//end logUpdateFailure()

	/**
	 * Resolve the ObjectService, register and schema for doorverbinding.
	 *
	 * @return array{0: object, 1: string, 2: string}
	 *
	 * @throws RuntimeException When OpenRegister or schema is unavailable.
	 */
	private function resolve(): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('doorverbinding_schema');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('Doorverbinding schema is not configured');
		}

		return [$objectService, $register, $schema];
	}//end resolve()

	/**
	 * Normalise an ObjectService result into a plain array.
	 *
	 * @param mixed $result The ObjectService result.
	 *
	 * @return array<string, mixed> The normalised record.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray($result): array {
		return (new CastArray())->toArray(value: $result);
	}//end toArray()
}//end class
