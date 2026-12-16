<?php

/**
 * Dossiq repair step: stored grant decisions carry their lifecycle status.
 *
 * A grant decision used to keep its status in `status` (draft, granted,
 * withdrawn) and a signature in `signedBy`. On the decision-document core
 * it is in `currentStatus`, and a draft that was signed is `signed`. This
 * step writes `currentStatus` on every stored grant decision that has none,
 * once. The older `status` stays as it is: the subsidy register reads it.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Grant\DecisionStatusMoves;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Writes `currentStatus` on stored grant decisions that have none. Idempotent, non-fatal.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */
class MoveDecisionStatusOntoCurrentStatus implements IRepairStep {

	use SearchesObjects;

	/**
	 * The app config key that records a complete run (ADR-106).
	 */
	public const CONFIG_KEY = 'grant_decision_current_status_moved';

	/**
	 * The version a complete run writes under CONFIG_KEY.
	 */
	public const VERSION = '1';

	/**
	 * The config key of the schema the grant decisions live in.
	 */
	private const SCHEMA_KEY = 'subsidie_beschikking_schema';

	/**
	 * Rows read per page.
	 */
	private const PAGE = 200;

	/**
	 * A ceiling on pages, so a store that ignores `_offset` cannot loop forever.
	 */
	private const MAX_PAGES = 500;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param IAppConfig               $appConfig       Holds the persisted completion key.
	 * @param LoggerInterface          $logger          Logger.
	 * @param DecisionStatusMoves      $statuses        Reads the status a stored grant decision is in.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly DecisionStatusMoves $statuses,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	#[Override]
	public function getName(): string {
		return 'Give stored grant decisions their lifecycle status (currentStatus)';
	}//end getName()

	/**
	 * Move the statuses once. Never throws; a run with a failed write stays unmarked and runs again.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '') === self::VERSION) {
			return;
		}

		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue(self::SCHEMA_KEY);
		if ($objectService === null || $register === '' || $schema === '') {
			$output->info('OpenRegister or the grant decision schema is unavailable, skipping the grant decision status move.');
			return;
		}

		$tally = (array)$this->runAsSystemIfAvailable(
			objectService: $objectService,
			operation: fn (): array => $this->moveAll(store: [$objectService, $register, $schema])
		);

		$output->info(
			'Grant decision status move: ' . (int)($tally['written'] ?? 0) . ' moved, '
			. (int)($tally['unchanged'] ?? 0) . ' already moved, ' . (int)($tally['failed'] ?? 0) . ' failed.'
		);
		if ((int)($tally['failed'] ?? 0) === 0 && ($tally['readable'] ?? false) === true) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, self::VERSION);
		}
	}//end run()

	/**
	 * The change one stored grant decision needs, or [] when it already carries its status.
	 *
	 * @param array<string, mixed> $decision The stored grant decision.
	 *
	 * @return array<string, string> `currentStatus`, or nothing.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function changesFor(array $decision): array {
		if (trim((string)($decision['currentStatus'] ?? '')) !== '') {
			return [];
		}

		return ['currentStatus' => $this->statuses->storedStatusOf(decision: $decision)];
	}//end changesFor()

	/**
	 * Walk every grant decision and write the ones without a lifecycle status.
	 *
	 * @param array{0: object, 1: string, 2: string} $store ObjectService, register, schema.
	 *
	 * @return array{written: int, unchanged: int, failed: int, readable: bool} The tally.
	 */
	private function moveAll(array $store): array {
		$tally = ['written' => 0, 'unchanged' => 0, 'failed' => 0, 'readable' => true];

		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$rows = $this->readPage(store: $store, page: $page);
			if ($rows === null) {
				$tally['readable'] = false;
				break;
			}

			foreach ($rows as $decision) {
				$tally[$this->moveOne(store: $store, decision: $decision)]++;
			}

			if (count($rows) < self::PAGE) {
				break;
			}
		}

		return $tally;
	}//end moveAll()

	/**
	 * Read one page of grant decisions, or null when the read fails.
	 *
	 * @param array{0: object, 1: string, 2: string} $store ObjectService, register, schema.
	 * @param int                                    $page  The zero-based page.
	 *
	 * @return array<int, array<string, mixed>>|null The decisions, or null when unreadable.
	 */
	private function readPage(array $store, int $page): ?array {
		[$objectService, $register, $schema] = $store;
		try {
			return $this->searchObjectsAsArraysUnscoped(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['_limit' => self::PAGE, '_offset' => ($page * self::PAGE)]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the grant decision status move could not read the decisions',
				['app' => AppIdentity::APP_ID, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end readPage()

	/**
	 * Write one grant decision when it has no lifecycle status, and say which tally it belongs to.
	 *
	 * @param array{0: object, 1: string, 2: string} $store    ObjectService, register, schema.
	 * @param array<string, mixed>                   $decision The stored decision.
	 *
	 * @return string One of written|unchanged|failed.
	 *
	 * @psalm-return 'written'|'unchanged'|'failed'
	 */
	private function moveOne(array $store, array $decision): string {
		[$objectService, $register, $schema] = $store;
		$changes = $this->changesFor(decision: $decision);
		$id = (string)($decision['id'] ?? ($decision['uuid'] ?? (($decision['@self'] ?? [])['id'] ?? '')));
		if ($changes === []) {
			return 'unchanged';
		}

		if ($id === '') {
			return 'failed';
		}

		try {
			$this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id, changes: $changes);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the grant decision status move could not write a decision',
				['app' => AppIdentity::APP_ID, 'decisionId' => $id, 'error' => $e->getMessage()]
			);
			return 'failed';
		}

		return 'written';
	}//end moveOne()
}//end class
