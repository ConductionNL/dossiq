<?php

/**
 * The flow document a planned follow-up is written as, and read back from.
 *
 * Pure: it takes strings and dates and answers arrays, touches no store and
 * resolves no service. That is deliberate, and it is what makes the rules that
 * matter testable without an instance — the schedule trigger carries an
 * explicit `runAs`, the cron fields say when the follow-up comes round, and the
 * series says when it stops coming round.
 *
 * 🔴 FIVE CRON FIELDS CANNOT SAY "ONCE". Minute, hour, day and month name one
 * minute of one day of one month, and that minute comes round again next year.
 * A follow-up with no recurrence keeps its promise through
 * {@see \OCA\Dossiq\BackgroundJob\PlannedFollowUpSweepJob}, which switches the
 * flow off once it has fired. Nothing here pretends otherwise.
 *
 * 🔴 A DAY-OF-MONTH ABOVE 28 SKIPS MONTHS, SILENTLY. `0 6 31 * *` names the
 * 31st, and February, April, June, September and November do not have one, so a
 * monthly series anchored on the 31st would quietly miss five occurrences a
 * year. So when the anchor day does not exist in every month the series can
 * fire in, the day field becomes `L` — the last day of the month, which
 * `dragonmantank/cron-expression` (the parser OpenRegister's scheduler uses)
 * reads — and 31 August plus one month is 30 September rather than 1 October.
 * {@see self::nextOccurrence()} answers the same dates the cron fires on, so
 * the Related tab and the scheduler never disagree.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Flow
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
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Flow;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;

/**
 * Builds and reads the flow behind one planned follow-up case, or one series.
 *
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
class PlannedFollowUpDocument {

	/**
	 * The `applicationSlug` every planned follow-up flow carries.
	 *
	 * It is the marker that separates the flows this app WRITES from the flows
	 * it SHIPS (which carry none), and `FlowMapper::findAllFlows()` filters on
	 * it server-side. Recognising a planned flow by its NAME instead would
	 * break the moment somebody renamed one in the flow editor.
	 *
	 * @var string
	 */
	public const PLANNED_SLUG = 'dossiq-planned-follow-up';

	/**
	 * The `handoffSource` prefix every case a series creates carries.
	 *
	 * Followed by the series flow's uuid, so the cases one series has opened
	 * are one query rather than a join nobody can write.
	 *
	 * @var string
	 */
	public const SERIES_SOURCE = 'planned-series:';

	/**
	 * A follow-up that happens once. Today's behaviour.
	 *
	 * Named here as well as on the calendar because callers reach for it
	 * through this class, which is the one they already hold.
	 *
	 * @var string
	 */
	public const RECURRENCE_NONE = PlannedSeriesCalendar::RECURRENCE_NONE;

	/**
	 * The recurrences a follow-up may carry, and how many months apart they are.
	 *
	 * @var array<string, int>
	 */
	public const RECURRENCE_MONTHS = PlannedSeriesCalendar::RECURRENCE_MONTHS;

	/**
	 * The hour a planned follow-up is created on its date.
	 *
	 * @var integer
	 */
	private const HOUR = 6;

	/**
	 * Constructor.
	 *
	 * The calendar carries a default so this class stays newable without a
	 * container, which is what keeps its rules testable without an instance
	 * of anything else.
	 *
	 * @param PlannedSeriesCalendar $calendar    Answers which days a recurrence fires on.
	 * @param ITimeFactory|null     $timeFactory The clock that says what today is; the system clock when null.
	 * @param PlannedCaseTypeCheck  $caseTypeCheck Refuses a planned case type that names none.
	 */
	public function __construct(
		private readonly PlannedSeriesCalendar $calendar = new PlannedSeriesCalendar(),
		private readonly ?ITimeFactory $timeFactory = null,
		private readonly PlannedCaseTypeCheck $caseTypeCheck = new PlannedCaseTypeCheck(),
	) {
	}//end __construct()

	/**
	 * The flow document for one planned follow-up, repeating or not.
	 *
	 * @param array<string, mixed> $followUp caseId (the case it follows up), caseTypeId and title (of the planned
	 *                                       case), due (DateTimeImmutable, the first occurrence), uid (whom the run
	 *                                       acts as) and, optionally, recurrence (one of
	 *                                       {@see self::RECURRENCE_MONTHS}), until (`Y-m-d` or '') and count (0 for
	 *                                       no count).
	 *
	 * @return array<string, mixed> The flow document.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function build(array $followUp): array {
		return $this->flowDocument(followUp: $this->followUpOf(fields: $followUp));
	}//end build()

	/**
	 * The planned follow-up the fields describe.
	 *
	 * @param array<string, mixed> $fields caseId, caseTypeId, due, title, uid; recurrence, until and count optional.
	 *
	 * @return PlannedFollowUp The planned follow-up.
	 */
	private function followUpOf(array $fields): PlannedFollowUp {
		$followUp = new PlannedFollowUp();
		$followUp->caseId = (string) $fields['caseId'];
		$followUp->caseTypeId = (string) $fields['caseTypeId'];
		$followUp->due = $fields['due'];
		$followUp->title = (string) $fields['title'];
		$followUp->uid = (string) $fields['uid'];
		$followUp->recurrence = (string) ($fields['recurrence'] ?? self::RECURRENCE_NONE);
		$followUp->until = (string) ($fields['until'] ?? '');
		$followUp->count = (int) ($fields['count'] ?? 0);

		return $followUp;
	}//end followUpOf()

	/**
	 * The scheduled flow that creates the planned case.
	 *
	 * @param PlannedFollowUp $followUp The planned follow-up.
	 *
	 * @return array<string, mixed> The flow document.
	 */
	private function flowDocument(PlannedFollowUp $followUp): array {
		$cron = $this->cronFor(due: $followUp->due, recurrence: $followUp->recurrence);

		return [
			'name' => 'Planned follow-up: ' . $followUp->title,
			'description' => $this->describe(followUp: $followUp),
			'app' => AppIdentity::APP_ID,
			'applicationSlug' => self::PLANNED_SLUG,
			'trigger' => 'schedule',
			'cron' => $cron,
			'executionMode' => 'async',
			'enabled' => false,
			'nodes' => $this->flowNodes(followUp: $followUp, cron: $cron),
			'edges' => [
				['id' => 'e-create', 'from' => 'when', 'to' => 'create'],
				['id' => 'e-done', 'from' => 'create', 'to' => 'done'],
			],
			'limits' => ['maxTransitions' => 10],
		];
	}//end flowDocument()

	/**
	 * The schedule trigger, the node that creates the case with its series, and the end.
	 *
	 * @param PlannedFollowUp $followUp The planned follow-up.
	 * @param string          $cron     When the trigger fires.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function flowNodes(PlannedFollowUp $followUp, string $cron): array {
		return [
			[
				'id' => 'when',
				'type' => 'openregister.trigger-schedule',
				'config' => ['cron' => $cron, 'runAs' => $followUp->uid],
			],
			[
				'id' => 'create',
				'type' => 'dossiq.createSubCase',
				'config' => [
					'caseType' => $followUp->caseTypeId,
					'title' => $followUp->title,
					'relatedCases' => [$followUp->caseId],
					'series' => [
						'recurrence' => $followUp->recurrence,
						'anchor' => $followUp->due->format('Y-m-d'),
						'until' => $followUp->until,
						'count' => $followUp->count,
					],
				],
			],
			['id' => 'done', 'type' => 'openregister.end', 'config' => []],
		];
	}//end flowNodes()

	/**
	 * Stamp the series flow's own id onto the cases it will create.
	 *
	 * Called once, between the first save and the publish, because the uuid a
	 * series is known by does not exist until the row does — and a published
	 * flow's graph is immutable, so after the publish there is no second
	 * chance.
	 *
	 * @param array<string, mixed> $document The document as built.
	 * @param string $flowId The stored flow's uuid.
	 *
	 * @return array<int, mixed> The nodes, with `handoffSource` on the create node.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function withSeriesSource(array $document, string $flowId): array {
		$nodes = (array)($document['nodes'] ?? []);
		foreach ($nodes as $index => $node) {
			if (is_array($node) === false || ($node['type'] ?? '') !== 'dossiq.createSubCase') {
				continue;
			}

			$config = (array)($node['config'] ?? []);
			$config['handoffSource'] = self::SERIES_SOURCE . $flowId;
			$nodes[$index]['config'] = $config;
		}

		return $nodes;
	}//end withSeriesSource()

	/**
	 * Validate and parse the requested date.
	 *
	 * Parsed WITHOUT `DateTimeImmutable::createFromFormat()`: a static call is
	 * a phpmd `StaticAccess` finding, and the shape check it would do is done
	 * here in full anyway.
	 *
	 * @param string $date The date as `Y-m-d`.
	 *
	 * @return DateTimeImmutable The parsed date.
	 *
	 * @throws RuntimeException `invalid_date` when it is absent or unparseable.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function dueDate(string $date): DateTimeImmutable {
		$trimmed = trim($date);
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $parts) !== 1) {
			throw new RuntimeException('invalid_date');
		}

		if (checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false) {
			throw new RuntimeException('invalid_date');
		}

		return new DateTimeImmutable($trimmed);
	}//end dueDate()

	/**
	 * Parse the date a new follow-up is due on, refusing one before today.
	 *
	 * A follow-up is planned for a later date; one dated in the past would be
	 * stored and its scheduled flow could never fire.
	 *
	 * @param string $date The date as `Y-m-d`.
	 *
	 * @return DateTimeImmutable The date, at midnight.
	 *
	 * @throws RuntimeException `invalid_date` when malformed, `date_in_past` when before today.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function upcomingDueDate(string $date): DateTimeImmutable {
		$due = $this->dueDate(date: $date);
		if ($due->format('Y-m-d') < $this->today()) {
			throw new RuntimeException('date_in_past');
		}

		return $due;
	}//end upcomingDueDate()

	/**
	 * Refuse a planned case type that is empty or names no case type.
	 *
	 * The scheduled flow creates a case of this type when it fires; without
	 * one it was stored all the same and could only fail on the day.
	 *
	 * @param string $caseTypeId The planned case's type.
	 *
	 * @return void
	 *
	 * @throws RuntimeException `invalid_case_type`.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function knownCaseType(string $caseTypeId): void {
		$this->caseTypeCheck->check(caseTypeId: $caseTypeId);
	}//end knownCaseType()

	/**
	 * Today's date as `Y-m-d`, from the injected clock when there is one.
	 *
	 * @return string Today's date.
	 */
	private function today(): string {
		if ($this->timeFactory !== null) {
			return $this->timeFactory->now()->format('Y-m-d');
		}

		return (new DateTimeImmutable('today'))->format('Y-m-d');
	}//end today()

	/**
	 * Validate a requested recurrence.
	 *
	 * An unknown token is REFUSED rather than treated as `none`. A series
	 * somebody asked for and did not get is the failure this change exists to
	 * end, and falling back would reintroduce it one typo at a time.
	 *
	 * @param string $recurrence The requested token, or the empty string.
	 *
	 * @return string The recurrence, `none` when nothing was asked for.
	 *
	 * @throws RuntimeException `invalid_recurrence` when the token is not one of ours.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function recurrenceOf(string $recurrence): string {
		return $this->calendar->recurrenceOf(recurrence: $recurrence);
	}//end recurrenceOf()

	/**
	 * Validate the end a series was given.
	 *
	 * A series may end on a date, after a number of occurrences, or neither —
	 * an annual permit check that runs until somebody stops it is a real thing
	 * to ask for. Both at once is refused: two ends is two answers to "when
	 * does this stop", and the one that wins would be an implementation detail
	 * nobody can see from the form.
	 *
	 * @param string $recurrence The recurrence the end belongs to.
	 * @param string $until The end date as `Y-m-d`, or the empty string.
	 * @param integer $count The number of occurrences, or 0.
	 *
	 * @return array{until: string, count: int} The end condition.
	 *
	 * @throws RuntimeException `invalid_end` when both or neither shape is well formed.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function endOf(string $recurrence, string $until, int $count): array {
		$date = trim($until);
		if ($recurrence === self::RECURRENCE_NONE) {
			// A single follow-up ends when it has happened. Anything else asked
			// for is dropped rather than refused: the form does not offer it.
			return ['until' => '', 'count' => 0];
		}

		return $this->boundedEnd(date: $date, count: $count);
	}//end endOf()

	/**
	 * The end of a recurring series: a date or a count, never both.
	 *
	 * @param string  $date  The end date as `Y-m-d`, trimmed, or the empty string.
	 * @param integer $count The number of occurrences, or 0.
	 *
	 * @return array{until: string, count: int} The end to store.
	 *
	 * @throws RuntimeException When both are given, the date does not parse, or the count is negative.
	 */
	private function boundedEnd(string $date, int $count): array {
		if ($date !== '' && $count > 0) {
			throw new RuntimeException('invalid_end');
		}

		if ($date !== '') {
			// Parsed for its shape; the value stored is the string, because
			// every comparison this class makes is a `Y-m-d` string compare.
			$this->dueDate(date: $date);

			return ['until' => $date, 'count' => 0];
		}

		if ($count < 0) {
			throw new RuntimeException('invalid_end');
		}

		return ['until' => '', 'count' => $count];
	}//end boundedEnd()

	/**
	 * What one planned flow says it will create, read off its own graph.
	 *
	 * The graph is the record: a name can be edited, the node config is what
	 * actually runs. The date comes from the series anchor, or from the
	 * schedule node's cron for a flow written before series existed, rather
	 * than from the description for the same reason.
	 *
	 * @param array<int, mixed> $nodes The flow's nodes.
	 * @param DateTimeImmutable|null $from The moment "next" is measured from, defaulting to now.
	 *
	 * @return array{
	 *     case: string,
	 *     caseType: string,
	 *     title: string,
	 *     date: string,
	 *     recurrence: string,
	 *     until: string,
	 *     count: int
	 * }|null The marker, or null when the graph is not one of ours.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function markerOf(array $nodes, ?DateTimeImmutable $from = null): ?array {
		['create' => $create, 'cron' => $cron] = $this->readNodes(nodes: $nodes);
		if ($create === null) {
			return null;
		}

		$related = (array)($create['relatedCases'] ?? []);
		$caseId = trim((string)($related[0] ?? ''));
		if ($caseId === '') {
			return null;
		}

		$series = $this->seriesOf(nodes: $nodes);

		return [
			'case' => $caseId,
			'caseType' => (string)($create['caseType'] ?? ''),
			'title' => (string)($create['title'] ?? ''),
			'date' => $this->calendar->nextDate(series: $series, cron: $cron, from: $from),
			'recurrence' => $series['recurrence'],
			'until' => $series['until'],
			'count' => $series['count'],
		];
	}//end markerOf()

	/**
	 * The series a planned flow carries, filled in for a flow that predates them.
	 *
	 * @param array<int, mixed> $nodes The flow's nodes.
	 *
	 * @return array{recurrence: string, anchor: string, until: string, count: int} The series.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function seriesOf(array $nodes): array {
		['create' => $create] = $this->readNodes(nodes: $nodes);
		$stored = (array)(($create ?? [])['series'] ?? []);

		$recurrence = (string)($stored['recurrence'] ?? self::RECURRENCE_NONE);
		if (array_key_exists($recurrence, self::RECURRENCE_MONTHS) === false) {
			$recurrence = self::RECURRENCE_NONE;
		}

		return [
			'recurrence' => $recurrence,
			'anchor' => (string)($stored['anchor'] ?? ''),
			'until' => (string)($stored['until'] ?? ''),
			'count' => (int)($stored['count'] ?? 0),
		];
	}//end seriesOf()

	/**
	 * The next date after `$from` that this series fires on.
	 *
	 * 🔑 CALENDAR ARITHMETIC, NOT `+1 month`. PHP's relative month overflows:
	 * 31 August plus one month is 1 October, which is the bug the competitor
	 * corpus found in two products. Each occurrence is computed from the
	 * ANCHOR rather than from the previous occurrence, so a month that clamps
	 * cannot drag the rest of the series earlier with it, and a day that does
	 * not exist in the target month becomes that month's last day.
	 *
	 * @param string $recurrence The recurrence token.
	 * @param DateTimeImmutable $anchor The first occurrence.
	 * @param DateTimeImmutable $from The moment to look forward from, exclusive.
	 *
	 * @return DateTimeImmutable|null The next occurrence, or null when there is none.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function nextOccurrence(string $recurrence, DateTimeImmutable $anchor, DateTimeImmutable $from): ?DateTimeImmutable {
		return $this->calendar->nextOccurrence(recurrence: $recurrence, anchor: $anchor, from: $from);
	}//end nextOccurrence()

	/**
	 * Whether a series has nothing left to do and the flow may be switched off.
	 *
	 * A document with recurrence `none` is spent the moment it has fired, which
	 * is exactly the rule the sweep enforced before series existed. A series
	 * with neither an end date nor a count is never spent, and stops only when
	 * somebody stops it.
	 *
	 * @param array<string, mixed> $document The flow document, or a stored flow's `{nodes: [...]}`.
	 * @param integer $firedCount How many occurrences have been created.
	 * @param DateTimeImmutable $today The day the sweep is running on.
	 *
	 * @return boolean Whether the flow may be switched off.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function isSpent(array $document, int $firedCount, DateTimeImmutable $today): bool {
		$series = $this->seriesOf(nodes: (array)($document['nodes'] ?? []));
		if ($series['recurrence'] === self::RECURRENCE_NONE) {
			return $firedCount >= 1;
		}

		if ($series['count'] > 0) {
			return $firedCount >= $series['count'];
		}

		return $this->pastUntil(series: $series, today: $today);
	}//end isSpent()

	/**
	 * Whether a series that ends on a date has no occurrence left on or before it.
	 *
	 * @param array<string, mixed> $series The series: its recurrence, anchor and end date.
	 * @param DateTimeImmutable    $today  The day the sweep is running on.
	 *
	 * @return bool True when the series is spent.
	 */
	private function pastUntil(array $series, DateTimeImmutable $today): bool {
		if ($series['until'] === '') {
			return false;
		}

		if ($series['anchor'] === '') {
			// An anchorless series cannot be stepped, so the end date alone
			// decides. Reachable only for a hand-edited flow.
			return $today->format('Y-m-d') > $series['until'];
		}

		$next = $this->nextOccurrence(
			recurrence: $series['recurrence'],
			anchor: new DateTimeImmutable($series['anchor']),
			from: $today
		);

		return $next === null || $next->format('Y-m-d') > $series['until'];
	}//end pastUntil()

	/**
	 * The create-node config and the schedule cron, from one node list.
	 *
	 * @param array<int, mixed> $nodes The flow's nodes.
	 *
	 * @return array{create: array<string, mixed>|null, cron: string} What was found.
	 */
	private function readNodes(array $nodes): array {
		$create = null;
		$cron = '';
		foreach ($nodes as $node) {
			if (is_array($node) === false) {
				continue;
			}

			$type = (string)($node['type'] ?? '');
			$config = (array)($node['config'] ?? []);
			if ($type === 'dossiq.createSubCase') {
				$create = $config;
			}

			if ($type === 'openregister.trigger-schedule') {
				$cron = (string)($config['cron'] ?? '');
			}
		}

		return ['create' => $create, 'cron' => $cron];
	}//end readNodes()

	/**
	 * The cron expression for one date and one recurrence.
	 *
	 * Minute and hour are always pinned. The weekday field stays open, because
	 * pinning it too would AND two calendar constraints that disagree in most
	 * years and the flow would fire on neither.
	 *
	 * @param DateTimeImmutable $due The first occurrence.
	 * @param string $recurrence The recurrence token.
	 *
	 * @return string The five-field expression.
	 */
	private function cronFor(DateTimeImmutable $due, string $recurrence): string {
		if ($recurrence === self::RECURRENCE_NONE) {
			return sprintf('0 %d %d %d *', self::HOUR, (int)$due->format('j'), (int)$due->format('n'));
		}

		$day = (string)(int)$due->format('j');
		if ($this->calendar->usesLastDay(recurrence: $recurrence, anchor: $due) === true) {
			$day = 'L';
		}

		$months = '*';
		if ($recurrence !== 'monthly') {
			$months = implode(',', $this->calendar->monthsOf(recurrence: $recurrence, anchor: $due));
		}

		return sprintf('0 %d %s %s *', self::HOUR, $day, $months);
	}//end cronFor()

	/**
	 * The sentence a planned flow carries as its description.
	 *
	 * @param PlannedFollowUp $followUp The planned follow-up.
	 *
	 * @return string The description.
	 */
	private function describe(PlannedFollowUp $followUp): string {
		if ($followUp->recurrence === self::RECURRENCE_NONE) {
			return sprintf(
				'Creates a case of type %s on %s, related to case %s. Planned by %s.',
				$followUp->caseTypeId,
				$followUp->due->format('Y-m-d'),
				$followUp->caseId,
				$followUp->uid
			);
		}

		return sprintf(
			'Creates a case of type %s every %s from %s, related to case %s. Planned by %s.',
			$followUp->caseTypeId,
			$this->calendar->inWords(recurrence: $followUp->recurrence),
			$followUp->due->format('Y-m-d'),
			$followUp->caseId,
			$followUp->uid
		);
	}//end describe()

}//end class
