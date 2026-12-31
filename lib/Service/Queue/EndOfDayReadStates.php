<?php

/**
 * Dossiq end of day read states
 *
 * Whether the reader opened a queue item today, by OpenRegister's per-reader
 * read state of the case or task the item is about.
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
 * @spec openspec/specs/end-of-day-manifest/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the reader's read state of the end-of-day candidates.
 *
 * "Opened today" is OpenRegister's per-reader read state, never the object's
 * own updated time, which would list a colleague's afternoon as the reader's.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md
 */
class EndOfDayReadStates {

	private const READ_STATE = 'OCA\\OpenRegister\\Service\\Interaction\\ReadStateService';

	/**
	 * The read states by object uuid: a task is no register object, so its
	 * read state is asked for by its engine uuid.
	 */
	private const READ_STATES = 'OCA\\OpenRegister\\Db\\ObjectReadStateMapper';

	/**
	 * A case id that is its uuid, so its read state can be asked for without the case.
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settings The app's OpenRegister configuration.
	 * @param EngineTaskGateway $tasks    The task engine, where tasks live.
	 * @param LoggerInterface   $logger   The log.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly EngineTaskGateway $tasks,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether OpenRegister's read state says the reader opened this item today.
	 *
	 * @param array<string, mixed> $item The queue item.
	 * @param ReaderDay            $day  The reader, and today in their zone.
	 *
	 * @return bool True when the reader opened it today.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	public function openedToday(array $item, ReaderDay $day): bool {
		try {
			$state = $this->readStateOf(item: $item, userId: $day->userId);
		} catch (Throwable $e) {
			// The read state is the register's to answer; an item it cannot
			// answer for has not been opened, as far as anyone can tell.
			$this->logger->debug('Dossiq: no read state for an end-of-day candidate: ' . $e->getMessage());
			return false;
		}

		$seen = '';
		if (is_object($state) === true && method_exists($state, 'jsonSerialize') === true) {
			$seen = (string)($state->jsonSerialize()['lastSeenAt'] ?? '');
		}

		return $day->includes(moment: $seen);
	}//end openedToday()

	/**
	 * The reader's read state of a queue item, or null: a case named by its
	 * uuid by that uuid, another case through its register object, a task's
	 * through the task engine by the task's uuid.
	 *
	 * @param array<string, mixed> $item   The queue item.
	 * @param string               $userId The reader.
	 *
	 * @return object|null The read state.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function readStateOf(array $item, string $userId): ?object {
		$subjectId = (string)$item['subjectId'];
		if ($item['subjectType'] === 'case' && preg_match(self::UUID, $subjectId) === 1) {
			// The case came from the reader's own queue, which the register
			// already searched with the reader's rights, and the read state
			// is the reader's own row by the case's uuid: rendering the whole
			// case only to learn that uuid cost ~3 ms per row.
			return $this->readStateByUuid(userId: $userId, uuid: $subjectId);
		}

		if ($item['subjectType'] === 'task') {
			return $this->taskReadState(taskId: $subjectId, userId: $userId);
		}

		return $this->caseObjectReadState(caseId: $subjectId, userId: $userId);
	}//end readStateOf()

	/**
	 * The reader's own read state row of an object, by the object's uuid.
	 *
	 * @param string $userId The reader.
	 * @param string $uuid   The object's uuid.
	 *
	 * @return object|null The read state.
	 */
	private function readStateByUuid(string $userId, string $uuid): ?object {
		$states = $this->settings->getOpenRegisterClass(class: self::READ_STATES);

		return $states?->findOne(userId: $userId, objectUuid: $uuid);
	}//end readStateByUuid()

	/**
	 * The reader's read state of a task, found through the task engine by the task's uuid.
	 *
	 * @param string $taskId The task id.
	 * @param string $userId The reader.
	 *
	 * @return object|null The read state.
	 */
	private function taskReadState(string $taskId, string $userId): ?object {
		$task = $this->tasks->find(taskId: $taskId);
		if ($task === null) {
			return null;
		}

		return $this->readStateByUuid(userId: $userId, uuid: (string)$task['id']);
	}//end taskReadState()

	/**
	 * The reader's read state of a case named otherwise than by its uuid, through its register object.
	 *
	 * @param string $caseId The case id.
	 * @param string $userId The reader.
	 *
	 * @return object|null The read state.
	 */
	private function caseObjectReadState(string $caseId, string $userId): ?object {
		$objectService = $this->settings->getObjectService();
		$readState = $this->settings->getOpenRegisterClass(class: self::READ_STATE);
		if ($objectService === null || $readState === null) {
			return null;
		}

		$object = $objectService->find($caseId, new ObjectFindOptions(
			register: trim((string)$this->settings->getConfigValue('register', 'dossiq')),
			schema: trim((string)$this->settings->getConfigValue('case_schema', 'case'))
		));
		return $readState->readStateFor(object: $object, userId: $userId);
	}//end caseObjectReadState()

}//end class
