<?php

/**
 * Dossiq Beschikking State Machine Service.
 *
 * Enforces the formal beschikking state-machine and produces immutable
 * stateMachineLog records for every transition. The machine is:
 *
 *   ontwerp -> akkoord-mandaat -> ondertekend -> verzonden
 *           -> ontvangen-bevestiging -> gearchiveerd
 *
 * with a single permitted back-edge (akkoord-mandaat -> ontwerp). The edges
 * are declared on the register (`x-openregister-lifecycle` on the beschikking
 * schema) and OpenRegister answers and enforces them; this class asks, it holds
 * no table of its own. From `ondertekend` onward the beschikking content is
 * immutable, declared there too and still guarded here until
 * decision-lifecycle-on-the-register phase 3.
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
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\StateMachineServiceInterface;
use OCA\Dossiq\Service\Support\DeclaredLifecycleMoves;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Guards beschikking state transitions and logs them immutably.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
 */
class StateMachineService implements StateMachineServiceInterface {
	/**
	 * Statuses from which the beschikking content is immutable.
	 *
	 * @var array<int, string>
	 */
	public const IMMUTABLE_STATUSES = [
		'signed',
		'sent',
		'received-confirmation',
		'archived',
	];

	/**
	 * The exception message a refused mutation carries.
	 *
	 * `BeschikkingController` maps it to HTTP 409.
	 *
	 * @var string
	 */
	public const IMMUTABLE_ERROR = 'immutable';

	/**
	 * Constructor.
	 *
	 * @param SettingsService         $settingsService The settings/config service.
	 * @param LoggerInterface         $logger          The logger.
	 * @param DeclaredLifecycleMoves  $moves           The register's answer to which moves a beschikking may make.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly DeclaredLifecycleMoves $moves,
	) {
	}//end __construct()

	/**
	 * Whether the given status locks the beschikking content.
	 *
	 * @param string $status The current status.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
	 */
	public function isImmutable(string $status): bool {
		return in_array($status, self::IMMUTABLE_STATUSES, true);
	}//end isImmutable()

	/**
	 * Whether the beschikking may move to the status now.
	 *
	 * The edges are the ones the beschikking schema declares in
	 * `x-openregister-lifecycle`; OpenRegister answers from them and the save
	 * enforces them again. Callers ask before a side effect they cannot take
	 * back (a signing request, the letter going out).
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $nextStatus The target status.
	 *
	 * @return bool True when the declared lifecycle permits the move.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function allowsMove(string $decisionId, string $nextStatus): bool {
		return $this->moves->allows(objectId: $decisionId, to: $nextStatus);
	}//end allowsMove()

	/**
	 * Persist an immutable stateMachineLog record for a transition.
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $from The source status.
	 * @param string $to The target status.
	 * @param array<string, mixed> $metadata Actor/trigger/evidence metadata.
	 *
	 * @return array<string, mixed> The persisted log record (or an empty array when storage is unavailable).
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
	 */
	public function logTransition(string $decisionId, string $from, string $to, array $metadata = []): array {
		$target = $this->logTarget();
		if ($target === null) {
			return [];
		}

		[$objectService, $register, $logSchema] = $target;
		$record = $this->transitionRecord(transition: ['decisionId' => $decisionId, 'from' => $from, 'to' => $to], metadata: $metadata);

		try {
			$saved = $objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $logSchema))
			);
			return $this->toArray(value: $saved);
		} catch (\Throwable $e) {
			$this->logger->error('StateMachineService: failed to persist transition log', ['exception' => $e->getMessage(), 'decisionId' => $decisionId]);
			return [];
		}
	}//end logTransition()

	/**
	 * Where the transition log is stored, or null (with a warning) when it cannot be.
	 *
	 * @return array{0: object, 1: string, 2: string}|null The object service, register and log schema.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
	 */
	private function logTarget(): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$this->logger->warning('StateMachineService: storage unavailable, transition not logged');
			return null;
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$logSchema = $this->settingsService->getConfigValue(key: 'state_machine_log_schema');
		if ($register === '' || $logSchema === '') {
			$this->logger->warning('StateMachineService: log schema not configured');
			return null;
		}

		return [$objectService, $register, $logSchema];
	}//end logTarget()

	/**
	 * The stateMachineLog record of a transition.
	 *
	 * @param array{decisionId: string, from: string, to: string} $transition The beschikking UUID, the source status
	 *                                                                       and the target status.
	 * @param array<string, mixed>                                $metadata   Actor/trigger/evidence metadata.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
	 */
	private function transitionRecord(array $transition, array $metadata): array {
		return [
			'decisionId' => $transition['decisionId'],
			'overgang' => [
				'van' => $transition['from'],
				'to' => $transition['to'],
				'moment' => (new DateTimeImmutable())->format('c'),
				'actor' => (string)($metadata['actor'] ?? 'systeem'),
				'actorType' => (string)($metadata['actorType'] ?? 'systeem'),
				'trigger' => (string)($metadata['trigger'] ?? 'automatic'),
				'evidenceMaterial' => ($metadata['evidenceMaterial'] ?? null),
			],
		];
	}//end transitionRecord()

	/**
	 * Refuse a content edit on a beschikking that has been signed.
	 *
	 * The STORED status decides. A payload that claims `draft` over a row that
	 * is `sent` must be refused, and it is, because `$changed` is only ever
	 * consulted for which fields the caller means to touch.
	 *
	 * Process events stay allowed at every status: `dispatch`, the bezwaar
	 * link and `archive` are not content, and a beschikking that could not
	 * record its own delivery would be unusable.
	 *
	 * @param array<string, mixed> $stored The beschikking as it is in the store.
	 * @param array<string, mixed> $changed The fields the caller intends to change, keyed by name.
	 *
	 * @return void
	 *
	 * @throws RuntimeException 'immutable' when the stored status is frozen and a content field is touched,
	 *                          or a write-once field already holds a different value.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function assertMutable(array $stored, array $changed): void {
		foreach (self::WRITE_ONCE_FIELDS as $field) {
			$was = (string)($stored[$field] ?? '');
			if ($was !== '' && array_key_exists($field, $changed) === true && (string)$changed[$field] !== $was) {
				throw new RuntimeException(self::IMMUTABLE_ERROR);
			}
		}

		if ($this->isImmutable(status: (string)($stored['currentStatus'] ?? '')) === false) {
			return;
		}

		foreach (array_keys($changed) as $field) {
			if (in_array($field, self::CONTENT_FIELDS, true) === true) {
				throw new RuntimeException(self::IMMUTABLE_ERROR);
			}
		}
	}//end assertMutable()

	/**
	 * Refuse a delete on a beschikking that has been signed.
	 *
	 * A signed beschikking is evidence. Correcting it is a successor
	 * (REQ-BES-012); removing it is never an answer.
	 *
	 * @param array<string, mixed> $stored The beschikking as it is in the store.
	 *
	 * @return void
	 *
	 * @throws RuntimeException 'immutable' when the stored status is frozen.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function assertDeletable(array $stored): void {
		if ($this->isImmutable(status: (string)($stored['currentStatus'] ?? '')) === true) {
			throw new RuntimeException(self::IMMUTABLE_ERROR);
		}
	}//end assertDeletable()

	/**
	 * Normalise an ObjectService return value to an array.
	 *
	 * @param mixed $value The entity, array, or JsonSerializable returned by OpenRegister.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray(mixed $value): array {
		return (new SerialisedResult())->arrayOf(value: $value);
	}//end toArray()
}//end class
