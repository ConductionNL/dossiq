<?php

/**
 * Dossiq Advice Repository.
 *
 * Every OpenRegister read and write against the `adviceRequestRecord` schema.
 * Split out of AdviceService so that service keeps only the workflow
 * orchestration: resolving the ObjectService, resolving the
 * register/schema config pair, guarding both against an unconfigured
 * instance, normalising whatever shape OpenRegister returns into a plain
 * array, and turning an infrastructure failure into a static,
 * detail-free RuntimeException — that whole seam is repeated in every
 * advice query and now lives here and nowhere else.
 *
 * The read methods deliberately degrade to an empty result rather than
 * throwing: they back the deadline cron and the case-detail tab, neither
 * of which should fail hard on an unconfigured instance. The write
 * method throws, because a silently-dropped transition would be
 * invisible.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/advice-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Reads and writes adviceRequestRecord records through OpenRegister.
 *
 * @spec openspec/specs/advice-management/spec.md
 */
class AdviceRepository {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings/config + ObjectService bridge.
	 * @param LoggerInterface $logger The logger.
	 * @param AdviceTaskStore|null $taskStore The advice_store gateway (advice-onto-task).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?AdviceTaskStore $taskStore = null,
	) {
	}//end __construct()

	/**
	 * Load a single advice request by id, past the caller's read rules.
	 *
	 * Every caller is guarded or a system path: a transition and a reminder
	 * go through AdviceAuthorizationGuard (the adviseur, the case handler or
	 * an admin), the expiry and the timer reminder run without a user. The
	 * adviseur named on a request is often not in the row's organisation or
	 * read rules, so a scoped read refused them their own request.
	 *
	 * @param string $adviceId The advice UUID.
	 *
	 * @return array<string, mixed>|null Advice data, or null when unavailable/not found.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	public function find(string $adviceId): ?array {
		// The task is the store under `task` (advice-onto-task 4.10a); a request it does not hold is read from its row.
		return $this->taskStore?->adviceRequest(adviceId: $adviceId) ?? $this->findRow(adviceId: $adviceId);
	}//end find()

	/**
	 * The advice request read from its row, or null.
	 *
	 * @param string $adviceId The advice UUID.
	 *
	 * @return array<string, mixed>|null The normalized request, or null.
	 */
	private function findRow(string $adviceId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$target        = $this->adviceTarget();
		if ($objectService === null || $target === null) {
			return null;
		}

		try {
			$advice = $this->findObjectAsArrayUnscoped(objectService: $objectService, register: $target[0], schema: $target[1], id: $adviceId);
		} catch (Throwable $e) {
			$this->loadFailed(failure: $e);
			return null;
		}

		return $this->normalizedOrNull(advice: $advice);
	}//end findRow()

	/**
	 * The loaded advice request, normalised; null when it is not there.
	 *
	 * A row that is not there is null, never an empty array: every caller
	 * reads null as "no such request" and refuses, and an empty array
	 * passed the admin through the guard (a reminder for a made-up id
	 * answered "reminded").
	 *
	 * @param array<string, mixed>|null $advice The loaded row.
	 *
	 * @return array<string, mixed>|null
	 */
	private function normalizedOrNull(?array $advice): ?array {
		if ($advice === null) {
			return null;
		}

		return $this->normalize(result: $advice);
	}//end normalizedOrNull()

	/**
	 * The register and the advice request schema; null when either is not configured.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function adviceTarget(): ?array {
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('advice_request_record_schema');
		if (empty($register) === true || empty($schema) === true) {
			return null;
		}

		return [$register, $schema];
	}//end adviceTarget()

	/**
	 * Log an advice request that could not be loaded.
	 *
	 * @param Throwable $failure What the load threw.
	 *
	 * @return void
	 */
	private function loadFailed(Throwable $failure): void {
		$this->logger->error(
			'Dossiq: failed to load advice: ' . $failure->getMessage(),
			['app' => AppIdentity::APP_ID]
		);
	}//end loadFailed()

	/**
	 * Get all advice requests linked to a case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, array<string, mixed>> Advice records for the case.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	public function findForCase(string $caseId): array {
		try {
			return (new ConfiguredSchemaRows(settingsService: $this->settingsService))->search(
				schemaKey: 'advice_request_record_schema',
				filters: ['case' => $caseId, '_limit' => 200],
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to fetch advice for case: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			return [];
		}
	}//end findForCase()

	/**
	 * Load all open advice requests across the system (for the deadline job).
	 *
	 * @return array<int, array<string, mixed>> Open advice records.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	public function findOpen(): array {
		try {
			return (new ConfiguredSchemaRows(settingsService: $this->settingsService))->search(
				schemaKey: 'advice_request_record_schema',
				filters: ['status' => 'requested', '_limit' => 500],
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to load open advice: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			return [];
		}
	}//end findOpen()

	/**
	 * Persist a patch onto an existing advice request.
	 *
	 * @param array<string, mixed> $update The fields to write.
	 * @param string $adviceId The advice UUID.
	 *
	 * @return array<string, mixed> The normalized saved record.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable, not configured, or the write fails.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function save(array $update, string $adviceId): array {
		$onTask = $this->taskStore?->adviceRequest(adviceId: $adviceId);
		if ($onTask !== null) {
			return $this->followOnTask(request: $onTask, update: $update);
		}

		return $this->saveRow(update: $update, adviceId: $adviceId);
	}//end save()

	/**
	 * Persist a patch onto the advice request's row and follow it onto its task.
	 *
	 * @param array<string, mixed> $update   The fields to write.
	 * @param string               $adviceId The advice UUID.
	 *
	 * @return array<string, mixed> The normalized saved record.
	 *
	 * @throws RuntimeException When the store is unavailable or the write fails.
	 */
	private function saveRow(array $update, string $adviceId): array {
		[$objectService, $register, $schema] = $this->adviceStore();

		// Read and saved whole past the caller's rules: the guard already let
		// the caller in, and OpenRegister's patchObject() looks its target up
		// under the caller's read rules whatever the flags.
		try {
			$advice = $this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: $adviceId, changes: $update);
		} catch (Throwable $e) {
			$this->logTransitionFailed(error: $e);
			throw new RuntimeException('Could not update advice request');
		}

		$saved = $this->normalize(result: $advice);

		// Dual-run: the transition follows onto the advice task, when advice_store says so.
		$this->taskStore?->followAdviceRequest(rowId: (string)$adviceId, update: $update, row: $saved);

		return $saved;
	}//end saveRow()

	/**
	 * Carry a transition onto the task a request lives on; the task is its only write (advice-onto-task 4.10a).
	 *
	 * @param array<string, mixed> $request The request, read from its task.
	 * @param array<string, mixed> $update  The fields the transition writes.
	 *
	 * @return array<string, mixed> The request with the update applied.
	 *
	 * @throws RuntimeException When the task engine refuses the transition.
	 */
	private function followOnTask(array $request, array $update): array {
		if ($this->taskStore->followAdviceRequest(rowId: (string)$request['id'], update: $update, row: $request) === false) {
			$this->logTransitionFailed(error: new RuntimeException('The advice task refused the transition'));
			throw new RuntimeException('Could not update advice request');
		}

		return array_merge($request, $update);
	}//end followOnTask()

	/**
	 * The object service, register and advice schema advice requests are written to.
	 *
	 * @return array{0: object, 1: string, 2: string} The advice store.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or the schema is not configured.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	private function adviceStore(): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('advice_request_record_schema');

		if (empty($register) === true || empty($schema) === true) {
			throw new RuntimeException('Advice schema is not configured');
		}

		return [$objectService, $register, $schema];
	}//end adviceStore()

	/**
	 * Log an advice write that failed.
	 *
	 * @param Throwable $error Why it failed.
	 *
	 * @return void
	 */
	private function logTransitionFailed(Throwable $error): void {
		$this->logger->error(
			'Dossiq: failed to transition advice status: ' . $error->getMessage(),
			['app' => AppIdentity::APP_ID]
		);
	}//end logTransitionFailed()

	/**
	 * Convert an object/array result to an associative array.
	 *
	 * @param mixed $result The OpenRegister return value.
	 *
	 * @return array<string, mixed> Normalized advice record.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	public function normalize(mixed $result): array {
		return ($this->objectToArrayOrNull(value: $result) ?? []);
	}//end normalize()
}//end class
