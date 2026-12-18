<?php

/**
 * Dossiq AI audit log.
 *
 * The Algoritmeregister oversight trail: every AI suggestion, every human
 * accept/reject/modify, and every conversational assistant exchange is written
 * as an `ai_audit_entry_schema` object in OpenRegister, and read back — newest
 * first — for the oversight page and the CSV export.
 *
 * Split out of {@see \OCA\Dossiq\Service\AiService} so the write and the read
 * resolve the same register/schema config in one class, and so a misconfigured
 * or unavailable audit sink degrades in exactly one place (warning + empty
 * result, never a throw that would 500 the oversight surface).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Ai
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
 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Ai;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\AiAuditLogInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Reads and writes the AI oversight audit trail.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
 */
class AiAuditLog implements AiAuditLogInterface {

	use SearchesObjects;

	/**
	 * Maximum audit-listing page size.
	 */
	private const MAX_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration service.
	 * @param ContainerInterface $container The DI container.
	 * @param LoggerInterface $logger The logger interface.
	 * @param IAppManager|null $appManager Tells whether OpenRegister, which holds the log, is installed.
	 *
	 * @return void
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private ?IAppManager $appManager = null,
	) {
	}//end __construct()

	/**
	 * Record an AI audit trail entry in OpenRegister.
	 *
	 * @param array $entry The audit entry data.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
	 */
	public function record(array $entry): void {
		try {
			$storage = $this->storage();
			if ($storage === null) {
				return;
			}

			$this->container->get('OCA\OpenRegister\Service\ObjectService')->saveObject(
				object: $entry,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $storage['register'], schema: $storage['schema']))
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'Failed to record AI audit entry',
				['error' => $e->getMessage()]
			);
		}//end try
	}//end record()

	/**
	 * List recorded AI audit entries from OpenRegister, newest first.
	 *
	 * Degrades gracefully (empty result, warning logged, no throw) when AI audit
	 * storage is not configured or the OpenRegister lookup fails, so a
	 * misconfigured instance never 500s the oversight surface.
	 *
	 * @param array<string, mixed> $filters Optional filters: 'caseId', 'type'.
	 * @param int $limit Page size (clamped to 1-200, default 50).
	 * @param int $offset Paging offset (clamped to >= 0).
	 *
	 * @return array{entries: array<int, array<string, mixed>>, total: int|null, limit: int, offset: int}
	 *
	 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
	 */
	#[Override]
	public function list(array $filters = [], int $limit = self::DEFAULT_LIMIT, int $offset = 0): array {
		$limit = $this->clampLimit(limit: $limit);
		$offset = max(0, $offset);

		$window = new AuditPageWindow(limit: $limit, offset: $offset);
		$empty = $this->page(entries: [], window: $window);

		try {
			$storage = $this->storage();
			if ($storage === null || $this->appManager?->isInstalled('openregister') === false) {
				return $empty;
			}

			return $this->pageFrom(storage: $storage, query: ['filters' => $filters, 'window' => $window]);
		} catch (\Exception $e) {
			$this->logger->error('Failed to list AI audit entries', ['error' => $e->getMessage()]);
			return $empty;
		}//end try
	}//end list()

	/**
	 * Read one page of audit entries from the storage, as the list answer.
	 *
	 * @param array{register: string, schema: string}                     $storage The storage config.
	 * @param array{filters: array<string, mixed>, window: AuditPageWindow} $query   Optional filters ('caseId', 'type'),
	 *                                                                             and page size and paging offset,
	 *                                                                             already clamped.
	 *
	 * @return array{entries: array<int, array<string, mixed>>, total: int|null, limit: int, offset: int}
	 *
	 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
	 */
	private function pageFrom(array $storage, array $query): array {
		['filters' => $filters, 'window' => $window] = $query;
		$entries = $this->searchObjectsAsArrays(
			objectService: $this->container->get('OCA\OpenRegister\Service\ObjectService'),
			register: $storage['register'],
			schema: $storage['schema'],
			filters: $this->query(filters: $filters, window: $window)
		);

		return $this->page(entries: $entries, window: $window);
	}//end pageFrom()

	/**
	 * One page of the list answer.
	 *
	 * @param array<int, array<string, mixed>> $entries The entries.
	 * @param AuditPageWindow                  $window  Page size and paging offset.
	 *
	 * @return array{entries: array<int, array<string, mixed>>, total: int|null, limit: int, offset: int}
	 *
	 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
	 */
	private function page(array $entries, AuditPageWindow $window): array {
		return [
			'entries' => $entries,
			// The array-normalising search bridge (searchObjectsAsArrays)
			// does not expose a cheap row count for slug-resolved
			// register/schema — a real total would require a second,
			// uncapped fetch. Left null rather than faked; callers page
			// by whether a full page of `limit` rows came back.
			'total' => null,
			'limit' => $window->limit,
			'offset' => $window->offset,
		];
	}//end page()

	/**
	 * Resolve the register + `ai_audit_entry_schema` the audit trail lives in.
	 *
	 * @return array{register: string, schema: string}|null The storage config,
	 *                                                      or null when not configured.
	 */
	private function storage(): ?array {
		$registerId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ai_audit_entry_schema', '');

		if ($registerId === '' || $schemaId === '') {
			$this->logger->warning('AI audit: register or schema ID not configured');
			return null;
		}

		return ['register' => $registerId, 'schema' => $schemaId];
	}//end storage()

	/**
	 * Build the OpenRegister query for an audit listing.
	 *
	 * @param array<string, mixed> $filters Optional filters: 'caseId', 'type'.
	 * @param AuditPageWindow      $window  The clamped page size and offset.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function query(array $filters, AuditPageWindow $window): array {
		$query = [
			'_limit' => $window->limit,
			'_offset' => $window->offset,
			// Newest first — the schema's business timestamp, not OR's
			// system @self.created, is the ordering key the oversight
			// page needs (matches when the AI call actually happened).
			'_order' => ['timestamp' => 'DESC'],
		];

		foreach (['caseId', 'type'] as $key) {
			$value = ($filters[$key] ?? null);
			if (empty($value) === false) {
				$query[$key] = $value;
			}
		}

		return $query;
	}//end query()

	/**
	 * Clamp a requested audit-listing page size to a safe range.
	 *
	 * @param int $limit The requested limit.
	 *
	 * @return int The clamped limit (1-200, default 50 for non-positive input).
	 */
	private function clampLimit(int $limit): int {
		if ($limit <= 0) {
			return self::DEFAULT_LIMIT;
		}

		return min($limit, self::MAX_LIMIT);
	}//end clampLimit()
}//end class
