<?php

/**
 * Dossiq end of day
 *
 * The lists of the "Close out your day" page, worked out on the server so they
 * survive a reload: what the reader opened today and has no note on yet, the
 * notes the reader recorded today, and what comes first tomorrow.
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

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\EndOfDayServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Works out the reader's day from the queue, OpenRegister's read state and the notes.
 *
 * "Opened today" is OpenRegister's per-reader read state, never the object's
 * own updated time, which would list a colleague's afternoon as the reader's.
 * "Recorded today" is the reader's own notes of today on those items, so the
 * list is there again after a reload.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md
 */
class EndOfDayService implements EndOfDayServiceInterface {

	private const NOTES = 'OCA\\OpenRegister\\Files\\Service\\NoteService';

	/**
	 * The timeline: it knows which notes are the text of a written entry.
	 */
	private const TIMELINE = 'OCA\\OpenRegister\\Notifications\\Service\\Timeline\\TimelineWriteService';

	/**
	 * How many items "First thing tomorrow" lists.
	 */
	private const TOMORROW_LIMIT = 2;

	/**
	 * The reader's read states, which say what was opened today.
	 *
	 * @var EndOfDayReadStates
	 */
	private readonly EndOfDayReadStates $readStates;

	/**
	 * Constructor.
	 *
	 * @param PersonalQueueService $queue    The reader's queue, the candidates.
	 * @param SettingsService      $settings The app's OpenRegister configuration.
	 * @param IL10N                $l10n     The labels on screen.
	 * @param LoggerInterface      $logger   The log.
	 * @param EngineTaskGateway    $tasks    The task engine, where tasks live.
	 * @param EndOfDayRowMeta      $rowMeta  The case a row names under its title.
	 */
	public function __construct(
		private readonly PersonalQueueService $queue,
		private readonly SettingsService $settings,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly EngineTaskGateway $tasks,
		private readonly EndOfDayRowMeta $rowMeta,
	) {
		$this->readStates = new EndOfDayReadStates(settings: $settings, tasks: $tasks, logger: $logger);
	}//end __construct()

	/**
	 * The reader's day.
	 *
	 * @param string                 $userId The reader.
	 * @param DateTimeImmutable|null $now    Now, in the reader's time zone; the server's now when absent.
	 *
	 * @return array<string, mixed> `open`, `recorded`, `tomorrow`, `figures`, the counts and what could not be read.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	#[Override]
	public function dayFor(string $userId, ?DateTimeImmutable $now=null): array {
		$now = ($now ?? new DateTimeImmutable());
		$queue = $this->queue->forPerson(userId: $userId, now: $now);
		$candidates = $this->casesAndTasks(items: $queue['items']);

		$day = new ReaderDay(userId: $userId, today: $now->format('Y-m-d'), zone: $now->getTimezone());
		[$open, $recorded, $untouched] = $this->partitionByToday(candidates: $candidates, day: $day);

		return $this->dayLists(open: $open, recorded: $recorded, tomorrow: $this->tomorrowFirst(rows: $untouched, now: $now)) + [
			'unavailable' => $queue['unavailable'],
			'unavailableText' => $this->unavailableText(unavailable: $queue['unavailable']),
		];
	}//end dayFor()

	/**
	 * The day's lists with their count and figures.
	 *
	 * @param array<int, array<string, mixed>> $open     The rows opened today.
	 * @param array<int, array<string, mixed>> $recorded The rows a note was recorded on today.
	 * @param array<int, array<string, mixed>> $tomorrow The rows to start with tomorrow.
	 *
	 * @return array<string, mixed> `open`, `recorded`, `tomorrow`, `opened` and `figures`.
	 */
	private function dayLists(array $open, array $recorded, array $tomorrow): array {
		return [
			'open' => $open,
			'recorded' => $recorded,
			'tomorrow' => $tomorrow,
			'opened' => (count($open) + count($recorded)),
			'figures' => $this->figures(open: $open, recorded: $recorded),
		];
	}//end dayLists()

	/**
	 * The queue items that are cases or tasks.
	 *
	 * @param array<int, array<string, mixed>> $items The queue items.
	 *
	 * @return array<int, array<string, mixed>> The cases and tasks, reindexed.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function casesAndTasks(array $items): array {
		return array_values(
			array_filter(
				$items,
				static fn (array $item): bool => in_array(($item['subjectType'] ?? ''), ['case', 'task'], true)
			)
		);
	}//end casesAndTasks()

	/**
	 * Split the candidates into opened today, recorded today and untouched rows.
	 *
	 * @param array<int, array<string, mixed>> $candidates The cases and tasks.
	 * @param ReaderDay                        $day        The reader and today, in the reader's time zone.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<int, array<string, mixed>>}
	 *         The open rows, the recorded rows (newest first) and the untouched rows.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function partitionByToday(array $candidates, ReaderDay $day): array {
		$untouched = [];
		$touched = [];
		foreach ($candidates as $item) {
			$note = $this->noteOfToday(item: $item, day: $day);
			if ($note !== null || $this->readStates->openedToday(item: $item, day: $day) === true) {
				$touched[] = [$item, $note];
				continue;
			}

			$untouched[] = $this->rowOf(item: $item);
		}

		[$open, $recorded] = $this->touchedRows(touched: $touched);
		usort($recorded, static fn (array $left, array $right): int => strcmp((string)$right['recordedAt'], (string)$left['recordedAt']));

		return [$open, $recorded, $untouched];
	}//end partitionByToday()

	/**
	 * The rows of the items the reader touched today: still open, or with today's note recorded.
	 *
	 * @param array<int, array{0: array<string, mixed>, 1: array<string, string>|null}> $touched Each item with today's note, or null.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} The open and the recorded rows.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function touchedRows(array $touched): array {
		$open = [];
		$recorded = [];
		// The rows that show a meta line read their cases and statuses together.
		$this->rowMeta->prime(items: array_column($touched, 0));
		foreach ($touched as [$item, $note]) {
			$row = $this->rowOf(item: $item);
			$facts = $this->rowMeta->factsOf(item: $item);
			if ($note !== null) {
				$recorded[] = $row + $note + ['recordedMeta' => $this->rowMeta->recordedLine(facts: $facts, time: $note['recordedTime'])];
				continue;
			}

			$open[] = $row + ['meta' => $this->rowMeta->openLine(facts: $facts)];
		}

		return [$open, $recorded];
	}//end touchedRows()

	/**
	 * The day's two figures: what was opened, and how many notes were recorded.
	 *
	 * @param array<int, array<string, mixed>> $open     The rows opened today.
	 * @param array<int, array<string, mixed>> $recorded The rows a note was recorded on today.
	 *
	 * @return array<int, array<string, mixed>> The figures.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function figures(array $open, array $recorded): array {
		$opened = (count($open) + count($recorded));
		$cases = count(array_filter([...$open, ...$recorded], static fn (array $row): bool => $row['subjectType'] === 'case'));
		$recordedCount = count($recorded);

		return [
			self::figure(
				label: $this->l10n->t('Opened'),
				reading: ['value' => $opened, 'note' => $this->l10n->t('%1$s cases, %2$s tasks', [$cases, ($opened - $cases)])]
			),
			self::figure(
				label: $this->l10n->t('Notes recorded'),
				reading: ['value' => $recordedCount, 'note' => $this->l10n->t('of the %s', [$opened])]
			),
		];
	}//end figures()

	/**
	 * One figure of the day.
	 *
	 * @param string                         $label   What it counts.
	 * @param array{value: int, note: string} $reading The count and the line under it.
	 *
	 * @return array{label: string, value: int, note: string} The figure.
	 */
	private static function figure(string $label, array $reading): array {
		return ['label' => $label, 'value' => $reading['value'], 'note' => $reading['note']];
	}//end figure()

	/**
	 * A queue item as a row of the page's lists: the fields the record lists
	 * template, the route the title opens and the notes endpoint it records on.
	 *
	 * @param array<string, mixed> $item The queue item.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function rowOf(array $item): array {
		$type = (string)$item['subjectType'];
		$id = (string)($item['subjectId'] ?? '');
		[$kind, $notesUrl] = $this->kindAndNotesUrl(type: $type, id: $id);

		return [
			'id' => (string)($item['id'] ?? ($type . ':' . $id)),
			'subjectId' => $id,
			'subjectType' => $type,
			'kindLabel' => $kind,
			'title' => (string)($item['title'] ?? ''),
			'dueAt' => ($item['dueAt'] ?? null),
		] + self::routeOf(route: ($item['route'] ?? []), id: $id) + ['notesUrl' => $notesUrl];
	}//end rowOf()

	/**
	 * The route a row's title opens: the route's name and the id it opens.
	 *
	 * @param mixed  $route The queue item's route.
	 * @param string $id    The subject id, the route id when the route names none.
	 *
	 * @return array{routeName: string, routeId: string} The route fields.
	 */
	private static function routeOf(mixed $route, string $id): array {
		return [
			'routeName' => (string)($route['name'] ?? ''),
			'routeId' => (string)($route['params']['id'] ?? $id),
		];
	}//end routeOf()

	/**
	 * The kind label of a row and the notes endpoint of its subject, a case or a task.
	 *
	 * @param string $type The subject type.
	 * @param string $id   The subject id.
	 *
	 * @return array{0: string, 1: string} The label and the notes url.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function kindAndNotesUrl(string $type, string $id): array {
		if ($type === 'task') {
			return [$this->l10n->t('Task'), '/apps/openregister/api/flow-tasks/' . rawurlencode($id) . '/notes'];
		}

		$notesUrl = '/apps/openregister/api/objects/' . rawurlencode($this->register()) . '/'
			. rawurlencode($this->caseSchema()) . '/' . rawurlencode($id) . '/notes';

		return [$this->l10n->t('Case'), $notesUrl];
	}//end kindAndNotesUrl()

	/**
	 * The reader's latest note of today on this item, as the fields the
	 * "Recorded today" list shows, or null.
	 *
	 * @param array<string, mixed> $item The queue item.
	 * @param ReaderDay            $day  The reader, and today in their zone.
	 *
	 * @return array{note: string, recordedAt: string, recordedTime: string}|null
	 */
	private function noteOfToday(array $item, ReaderDay $day): ?array {
		$notes = $this->settings->getOpenRegisterClass(class: self::NOTES);
		if ($notes === null) {
			return null;
		}

		$list = [];
		try {
			$list = $notes->getNotesForObject((string)$item['subjectId']);
		} catch (Throwable $e) {
			// The item then reads as not recorded and stays in the open list,
			// where the reader can record it again; it is not dropped.
			$this->logger->warning('Dossiq: the notes of end-of-day candidate ' . (string)$item['id'] . ' could not be read: ' . $e->getMessage());
		}

		$latest = $this->latestNoteOfToday(list: (array)$list, day: $day);

		return self::noteFields(latest: $latest, day: $day);
	}//end noteOfToday()

	/**
	 * A note as the fields the "Recorded today" list shows, or null when there is none.
	 *
	 * @param mixed     $latest The note, or null.
	 * @param ReaderDay $day    The reader, and today in their zone.
	 *
	 * @return array{note: string, recordedAt: string, recordedTime: string}|null
	 */
	private static function noteFields(mixed $latest, ReaderDay $day): ?array {
		if ($latest === null) {
			return null;
		}

		$time = (new DateTimeImmutable((string)$latest['createdAt']))->setTimezone($day->zone)->format('H:i');
		return ['note' => (string)($latest['message'] ?? ''), 'recordedAt' => (string)$latest['createdAt'], 'recordedTime' => $time];
	}//end noteFields()

	/**
	 * The reader's latest note of today among an item's notes, or null.
	 *
	 * @param array<int|string, mixed> $list The item's notes.
	 * @param ReaderDay                $day  The reader, and today in their zone.
	 *
	 * @return mixed The latest note, or null.
	 */
	private function latestNoteOfToday(array $list, ReaderDay $day): mixed {
		$latest = null;
		foreach ($list as $note) {
			$created = (string)($note['createdAt'] ?? '');
			if ($this->isOtherNote(note: $note, created: $created, day: $day) === true
				|| $this->isWrittenEntry(note: $note) === true
			) {
				continue;
			}

			if ($latest === null || strcmp($created, (string)$latest['createdAt']) > 0) {
				$latest = $note;
			}
		}

		return $latest;
	}//end latestNoteOfToday()

	/**
	 * Whether a note was written by someone else than the reader, or not today.
	 *
	 * @param mixed     $note    The note.
	 * @param string    $created When it was created.
	 * @param ReaderDay $day     The reader, and today in their zone.
	 *
	 * @return bool True when the note is not the reader's of today.
	 */
	private function isOtherNote(mixed $note, string $created, ReaderDay $day): bool {
		return (($note['actorId'] ?? '') !== $day->userId || $day->includes(moment: $created) === false);
	}//end isOtherNote()

	/**
	 * Whether a note is the text of an entry the app wrote, not a note the reader typed.
	 *
	 * A timeline entry (a term that started, a status move) is stored by
	 * OpenRegister as a note under the acting user, so on the notes list it
	 * looks like that user's own note of today: a case its creator opened
	 * today was filed under Recorded today by the "Deadline started when the
	 * case was created" entry alone (found live 30 Nov 2026). The note's
	 * timeline record tells the two apart: a typed note's record has no kind,
	 * a written entry's names the kind it was written as. When the timeline
	 * cannot be asked, the note counts as typed, as it did before.
	 *
	 * @param mixed $note The note.
	 *
	 * @return bool True when the note is a written timeline entry.
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	private function isWrittenEntry(mixed $note): bool {
		$noteId = (int)($note['id'] ?? 0);
		$timeline = $this->settings->getOpenRegisterClass(class: self::TIMELINE);
		if ($noteId <= 0 || $timeline === null || method_exists($timeline, 'entryForNote') === false) {
			return false;
		}

		try {
			$entry = $timeline->entryForNote($noteId);
			return $entry !== null && trim((string)($entry->getKind() ?? '')) !== '';
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the timeline record of note ' . $noteId . ' could not be read: ' . $e->getMessage());
			return false;
		}
	}//end isWrittenEntry()

	/**
	 * The items the reader did not open today whose term ends by tomorrow, soonest first.
	 *
	 * @param list<array<string, mixed>> $rows The untouched rows.
	 * @param DateTimeImmutable          $now  Now.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function tomorrowFirst(array $rows, DateTimeImmutable $now): array {
		$limit = $now->setTime(0, 0)->modify('+1 day')->format('Y-m-d');
		$due = array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => is_string($row['dueAt']) === true && $row['dueAt'] !== '' && substr($row['dueAt'], 0, 10) <= $limit
			)
		);
		usort($due, static fn (array $left, array $right): int => strcmp(substr((string)$left['dueAt'], 0, 10), substr((string)$right['dueAt'], 0, 10)));

		return array_slice($due, 0, self::TOMORROW_LIMIT);
	}//end tomorrowFirst()

	/**
	 * One sentence per queue source that could not be read, '' when all were.
	 *
	 * @param list<array<string, mixed>> $unavailable The sources.
	 *
	 * @return string
	 */
	private function unavailableText(array $unavailable): string {
		$sentences = [];
		foreach ($unavailable as $source) {
			$label = (string)($source['label'] ?? $source['source'] ?? '');
			$sentences[] = $this->l10n->t('%s could not be read, so this list is incomplete.', [$label]);
		}

		return implode(' ', $sentences);
	}//end unavailableText()

	/**
	 * @return string The register the cases live in.
	 */
	private function register(): string {
		return trim((string)$this->settings->getConfigValue('register', 'dossiq'));
	}//end register()

	/**
	 * @return string The case schema.
	 */
	private function caseSchema(): string {
		return trim((string)$this->settings->getConfigValue('case_schema', 'case'));
	}//end caseSchema()
}//end class
