<?php

/**
 * Dossiq DecisionDocumentRepository.
 *
 * The OpenRegister persistence boundary for beschikking objects: resolving
 * the configured register/schema pair, reading one beschikking by id,
 * writing one back, and the "load or fail" variant every lifecycle
 * transition starts with.
 *
 * Split out of BeschikkingService so that service keeps only the lifecycle
 * orchestration. Reads are tolerant — an unavailable or unconfigured
 * OpenRegister yields null so a caller can answer 404 — while writes are
 * strict, because silently dropping a beschikking would break the state
 * machine's immutable log.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Reads and writes beschikking objects via OpenRegister.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class DecisionDocumentRepository {

	use SearchesObjects;

	/**
	 * The most beschikkingen one case is read with: a first one and its corrections.
	 *
	 * @var integer
	 */
	private const CASE_LIMIT = 100;
	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings/config service.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Load a single beschikking by id. [T06]
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function find(string $decisionId): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		[$register, $schema] = $this->resolveRegisterSchema();
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			$decision = $this->toArray(value: $objectService->find($decisionId, new ObjectFindOptions(register: $register, schema: $schema)));
			// OpenRegister answers null for an unknown id; an empty row is no beschikking (a made-up id is 404, not a save).
			if ($decision === []) {
				return null;
			}

			return $decision;
		} catch (\Throwable $e) {
			$this->logger->error(
				'BeschikkingService: find failed',
				['exception' => $e->getMessage(), 'decisionId' => $decisionId],
			);
			return null;
		}
	}//end find()

	/**
	 * The beschikkingen of one case, as the caller may read them.
	 *
	 * A case holds a handful (a first beschikking and its corrections), so one
	 * page of 100 is all of them.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, array<string, mixed>> The stored beschikkingen; empty when storage is unconfigured.
	 *
	 * @throws \Throwable When the read itself fails; the caller answers it, so a failure is never read as a case without beschikkingen.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function findByCase(string $caseId): array {
		$store = $this->settingsService->getObjectService();
		$where = $this->resolveRegisterSchema();
		if ($store === null || $caseId === '' || in_array('', $where, true) === true) {
			return [];
		}

		// No catch: "this case has no beschikkingen" and "they could not be
		// read" are different answers, and the card must not show the first
		// for the second.
		$onTheCase = ['caseId' => $caseId, '_limit' => self::CASE_LIMIT];

		return $this->searchObjectsAsArrays(objectService: $store, register: $where[0], schema: $where[1], filters: $onTheCase);
	}//end findByCase()

	/**
	 * Load a beschikking or throw.
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException 'not_found' when absent.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function requireBeschikking(string $decisionId): array {
		$decision = $this->find(decisionId: $decisionId);
		if ($decision === null) {
			throw new RuntimeException('not_found');
		}

		// Preserve the id for downstream save() calls.
		if (isset($decision['id']) === false) {
			$decision['id'] = $decisionId;
		}

		return $decision;
	}//end requireBeschikking()

	/**
	 * Persist a beschikking via ObjectService.
	 *
	 * @param array<string, mixed> $decision The beschikking payload.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When storage is unavailable or unconfigured, or 'immutable' when the
	 *                          register refuses a content edit on a signed beschikking or a second
	 *                          successor pointer (REQ-BES-008, REQ-BES-012).
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function save(array $decision): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('storage_unavailable');
		}

		[$register, $schema] = $this->resolveRegisterSchema();
		if ($register === '' || $schema === '') {
			throw new RuntimeException('beschikking_schema_not_configured');
		}

		try {
			$saved = $objectService->saveObject(
				object: $decision,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			// The freeze is declared on the register (decision-lifecycle-on-the-register);
			// its refusal reaches callers in the words they already answer with 409.
			if ((new FrozenDecisionRefusal())->isFreeze(refusal: $e) === true) {
				throw new RuntimeException(DecisionMoves::IMMUTABLE_ERROR, 0, $e);
			}

			throw $e;
		}

		return $this->toArray(value: $saved);
	}//end save()

	/**
	 * Resolve the register id and beschikking schema id from config.
	 *
	 * @return array{0: string, 1: string}
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function resolveRegisterSchema(): array {
		return [
			$this->settingsService->getConfigValue(key: 'register'),
			$this->settingsService->getConfigValue(key: 'beschikking_schema'),
		];
	}//end resolveRegisterSchema()

	/**
	 * Normalise an ObjectService return value to an array.
	 *
	 * @param mixed $value The entity, array, or JsonSerializable.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray(mixed $value): array {
		return (new SerialisedResult())->arrayOf(value: $value);
	}//end toArray()
}//end class
