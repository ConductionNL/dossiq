<?php

/**
 * Dossiq end of day: the meta line of a row
 *
 * Names the case a row is about: a case's number and status, the number and
 * title of the case a task is on, and on a recorded row the time of the note.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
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
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads what an end-of-day row's meta line names and writes the line.
 *
 * A case or status that no longer exists is left out of the line: the row
 * itself stays. A store that fails to answer is an error, not an empty line.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
 */
class EndOfDayRowMeta {
	use SearchesObjects;

	private const SEPARATOR = ' · ';

	/**
	 * An id that is a uuid, the only kind one search by `_ids` can answer.
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Objects read ahead for this request's rows, by schema and uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $read = [];

	/**
	 * The case each task row is on, by task id, read once per request.
	 *
	 * @var array<string, string>
	 */
	private array $taskCases = [];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The app's OpenRegister configuration.
	 * @param EngineTaskGateway $tasks  The task engine, which knows a task's case.
	 * @param IL10N           $l10n     The labels on screen.
	 * @param LoggerInterface $logger   The log.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly EngineTaskGateway $tasks,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * What the meta line of a queue item names.
	 *
	 * @param array<string, mixed> $item The queue item (`subjectType`, `subjectId`).
	 *
	 * @return array{task: bool, number: string, status: string, caseTitle: string}
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function factsOf(array $item): array {
		$task = (($item['subjectType'] ?? '') === 'task');
		$caseId = $this->caseIdOf(item: $item);

		$case = $this->objectData(id: $caseId, schema: $this->config(key: 'case_schema', default: 'case'));
		$status = '';
		if ($task === false) {
			$status = $this->statusNameOf(case: $case);
		}

		return [
			'task' => $task,
			'number' => trim((string)($case['identifier'] ?? '')),
			'status' => $status,
			'caseTitle' => trim((string)($case['title'] ?? '')),
		];
	}//end factsOf()

	/**
	 * The name of the status a case is in, '' when it names none.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The status name.
	 */
	private function statusNameOf(array $case): string {
		if (is_string($case['status'] ?? null) === false || $case['status'] === '') {
			return '';
		}

		$statusType = $this->objectData(id: $case['status'], schema: $this->config(key: 'status_type_schema', default: 'statusType'));
		return (new LanguageMapText())->textOf(value: ($statusType['name'] ?? null));
	}//end statusNameOf()

	/**
	 * Read the cases of these rows in one search and their status types in a
	 * second, so the row lines that follow do not read them one by one. What
	 * the searches do not answer is left to the per-row read; a store that
	 * cannot search leaves every row to it.
	 *
	 * @param array<int, array<string, mixed>> $items The queue items the rows are of.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function prime(array $items): void {
		$objectService = $this->searchingObjectService();
		if ($objectService === null) {
			return;
		}

		$caseSchema = $this->config(key: 'case_schema', default: 'case');
		$caseIds = array_map(fn (array $item): string => $this->caseIdOf(item: $item), $items);
		$cases = $this->readAhead(objectService: $objectService, schema: $caseSchema, ids: $caseIds);
		$statusIds = array_map(static fn (array $case): string => (string)($case['status'] ?? ''), $cases);

		$this->readAhead(
			objectService: $objectService,
			schema: $this->config(key: 'status_type_schema', default: 'statusType'),
			ids: $statusIds
		);
	}//end prime()

	/**
	 * OpenRegister's object service when it can search, or null.
	 *
	 * @return object|null The object service.
	 */
	private function searchingObjectService(): ?object {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null
			|| (method_exists($objectService, 'searchObjects') === false && method_exists($objectService, 'searchObjectsBySlug') === false)
		) {
			return null;
		}

		return $objectService;
	}//end searchingObjectService()

	/**
	 * The line under an open row: "2026-4836 · In behandeling", or for a task
	 * "bij 2026-4839 Kapvergunning essen Parkweg".
	 *
	 * @param array{task: bool, number: string, status: string, caseTitle: string} $facts The row's facts.
	 *
	 * @return string The line, '' when nothing could be read.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function openLine(array $facts): string {
		if ($facts['number'] === '') {
			return '';
		}

		if ($facts['task'] === true) {
			return trim($this->l10n->t('at %1$s %2$s', [$facts['number'], $facts['caseTitle']]));
		}

		return implode(self::SEPARATOR, array_filter([$facts['number'], $facts['status']], static fn (string $part): bool => $part !== ''));
	}//end openLine()

	/**
	 * The line under a recorded row: "2026-0110 · 15:40", or for a task
	 * "bij 2026-4836 · 11:15".
	 *
	 * @param array{task: bool, number: string, status: string, caseTitle: string} $facts The row's facts.
	 * @param string                                                                $time  The time of the note.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function recordedLine(array $facts, string $time): string {
		$case = $facts['number'];
		if ($case !== '' && $facts['task'] === true) {
			$case = $this->l10n->t('at %s', [$case]);
		}

		return implode(self::SEPARATOR, array_filter([$case, $time], static fn (string $part): bool => $part !== ''));
	}//end recordedLine()

	/**
	 * The case a row is about: a case row's own id, a task row's case.
	 *
	 * @param array<string, mixed> $item The queue item.
	 *
	 * @return string The case id, '' when unknown.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	private function caseIdOf(array $item): string {
		$id = (string)($item['subjectId'] ?? '');
		if (($item['subjectType'] ?? '') !== 'task') {
			return $id;
		}

		if (array_key_exists($id, $this->taskCases) === false) {
			$this->taskCases[$id] = $this->caseOfTask(taskId: $id);
		}

		return $this->taskCases[$id];
	}//end caseIdOf()

	/**
	 * Read the objects of one schema by their uuids in one search and keep
	 * them for objectData().
	 *
	 * @param object             $objectService OpenRegister's object service.
	 * @param string             $schema        The schema.
	 * @param array<int, string> $ids           The ids; non-uuids and ids already read are skipped.
	 *
	 * @return array<int, array<string, mixed>> The objects found.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	private function readAhead(object $objectService, string $schema, array $ids): array {
		$wanted = $this->unreadUuids(schema: $schema, ids: $ids);
		if ($wanted === []) {
			return [];
		}

		// A store that fails to answer is an error here as in the per-row read.
		$rows = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $this->config(key: 'register', default: 'dossiq'),
			schema: $schema,
			filters: ['_ids' => array_values($wanted), '_limit' => count($wanted)]
		);

		return $this->keepWanted(schema: $schema, answer: ['rows' => $rows, 'wanted' => $wanted]);
	}//end readAhead()

	/**
	 * Keep the rows a search answered that were asked for, for objectData().
	 *
	 * @param string                           $schema The schema.
	 * @param array{rows: array<int, array<string, mixed>>, wanted: array<string, string>} $answer The rows answered and the ids asked for.
	 *
	 * @return array<int, array<string, mixed>> The rows kept.
	 */
	private function keepWanted(string $schema, array $answer): array {
		['rows' => $rows, 'wanted' => $wanted] = $answer;
		$found = [];
		foreach ($rows as $row) {
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			if (isset($wanted[$id]) === true) {
				$this->read[$schema . '/' . $id] = $row;
				$found[] = $row;
			}
		}

		return $found;
	}//end keepWanted()

	/**
	 * The ids that are uuids and not read yet under this schema, keyed by themselves.
	 *
	 * @param string             $schema The schema.
	 * @param array<int, string> $ids    The ids.
	 *
	 * @return array<string, string> The ids to read.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	private function unreadUuids(string $schema, array $ids): array {
		$wanted = [];
		foreach ($ids as $id) {
			if (preg_match(self::UUID, $id) === 1 && isset($this->read[$schema . '/' . $id]) === false) {
				$wanted[$id] = $id;
			}
		}

		return $wanted;
	}//end unreadUuids()

	/**
	 * The uuid of the case a task is on, '' when the engine does not say.
	 *
	 * @param string $taskId The task.
	 *
	 * @return string
	 */
	private function caseOfTask(string $taskId): string {
		try {
			$task = $this->tasks->find(taskId: $taskId);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: the case of end-of-day task ' . $taskId . ' could not be read: ' . $e->getMessage());
			return '';
		}

		return trim((string)($task['objectUuid'] ?? ''));
	}//end caseOfTask()

	/**
	 * A register object's data, [] when it does not exist; read ahead by
	 * prime() when it was.
	 *
	 * @param string $id     The uuid.
	 * @param string $schema The schema.
	 *
	 * @return array<string, mixed>
	 */
	private function objectData(string $id, string $schema): array {
		if (isset($this->read[$schema . '/' . $id]) === true) {
			return $this->read[$schema . '/' . $id];
		}

		$objectService = $this->settings->getObjectService();
		if ($id === '' || $objectService === null) {
			return [];
		}

		return ($this->findObjectAsArray(
			objectService: $objectService,
			register: $this->config(key: 'register', default: 'dossiq'),
			schema: $schema,
			id: $id
		) ?? []);
	}//end objectData()

	/**
	 * A configured schema or register name.
	 *
	 * @param string $key     The config key.
	 * @param string $default The name when none is configured.
	 *
	 * @return string
	 */
	private function config(string $key, string $default): string {
		return trim((string)$this->settings->getConfigValue($key, $default));
	}//end config()
}//end class
