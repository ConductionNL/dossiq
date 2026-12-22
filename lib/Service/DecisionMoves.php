<?php

/**
 * Dossiq Decision Moves.
 *
 * Asks the register whether a beschikking may move, and writes the immutable
 * stateMachineLog record of every move dossiq makes. The lifecycle itself
 *
 *   ontwerp -> akkoord-mandaat -> ondertekend -> verzonden
 *           -> ontvangen-bevestiging -> gearchiveerd
 *
 * with a single permitted back-edge (akkoord-mandaat -> ontwerp) is declared
 * on the register (`x-openregister-lifecycle` on the beschikking schema) and
 * OpenRegister answers and enforces it; this class holds no table of its own
 * (decision-lifecycle-on-the-register; formerly StateMachineService). From `ondertekend` onward the beschikking content is
 * immutable and cannot be deleted, declared there too and refused by
 * OpenRegister. What is left here is the transition log and the question
 * "is this beschikking signed yet" (isImmutable) a correction asks.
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
use OCA\Dossiq\Exception\InvalidTransitionException;
use OCA\Dossiq\Kernel\Contracts\DecisionMovesInterface;
use OCA\Dossiq\Service\Support\DeclaredLifecycleMoves;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Asks the register about a beschikking's moves and logs the moves immutably.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
 */
class DecisionMoves implements DecisionMovesInterface {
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
	#[Override]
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
	 * Refuse a move the declared lifecycle does not allow, naming the states that are allowed.
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $nextStatus The target status.
	 *
	 * @return void
	 *
	 * @throws InvalidTransitionException When the declared lifecycle does not permit the move.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function requireMove(string $decisionId, string $nextStatus): void {
		if ($this->allowsMove(decisionId: $decisionId, nextStatus: $nextStatus) === false) {
			throw new InvalidTransitionException(allowedNext: $this->allowedNext(decisionId: $decisionId));
		}
	}//end requireMove()

	/**
	 * The statuses the beschikking may move to now, as its declared lifecycle lists them.
	 *
	 * Asked only to word a refusal; empty when OpenRegister cannot list them.
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function allowedNext(string $decisionId): array {
		return $this->moves->allowedTargets(objectId: $decisionId);
	}//end allowedNext()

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
			$this->logger->error('DecisionMoves: failed to persist transition log', ['exception' => $e->getMessage(), 'decisionId' => $decisionId]);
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
			$this->logger->warning('DecisionMoves: storage unavailable, transition not logged');
			return null;
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$logSchema = $this->settingsService->getConfigValue(key: 'state_machine_log_schema');
		if ($register === '' || $logSchema === '') {
			$this->logger->warning('DecisionMoves: log schema not configured');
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
