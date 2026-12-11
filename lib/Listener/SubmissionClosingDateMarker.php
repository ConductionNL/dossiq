<?php

/**
 * Dossiq submission closing date marker.
 *
 * Marks whether a submission came in on time for the case it is submitted
 * to. Generic: a record of a submission schema names the case it is for and
 * the moment it came in, the case carries the day submissions close, and a
 * submission received on that day still counts as on time. The table below
 * says, per submission schema, which field names the case, which case field
 * holds the closing day and which field holds the moment of receipt.
 *
 * A late submission is kept, never refused (board DqTender: "Een late
 * inschrijving wordt bewaard met de aantekening laat ingediend"; coordinator
 * decision 3 Dec 2026): it is written with `timeliness: late` and the day
 * submissions closed, and stays `received`, so it does not count in the
 * evaluation until the buyer admits it with a reason
 * ({@see LateSubmissionAdmissionGuard}) or declares it inadmissible.
 *
 * Only a create is marked: what came in on time stays on time. OpenRegister's
 * bulk save, import and flow writes fire no ObjectCreatingEvent and are not covered.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Marks a submission on time or late against its case's closing date.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */
class SubmissionClosingDateMarker implements IEventListener {

	/**
	 * The field a submission's timeliness is written to.
	 */
	public const TIMELINESS = 'timeliness';

	/**
	 * The field the closing day is written to beside it.
	 */
	public const CLOSED_ON = 'closedOn';

	/**
	 * A submission received on or before the closing day.
	 */
	public const ON_TIME = 'on-time';

	/**
	 * A submission received after the closing day.
	 */
	public const LATE = 'late';

	/**
	 * Per submission schema (by its config key): the field naming the case,
	 * the case field holding the closing day, and the field holding the
	 * moment the submission came in.
	 *
	 * @var array<string, array{case: string, closesOn: string, receivedAt: string}>
	 */
	public const SUBMISSIONS = [
		'bid_schema' => ['case' => 'tender', 'closesOn' => 'sluiting', 'receivedAt' => 'submittedAt'],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface    $settingsService Schema slug bridge.
	 * @param CaseObjectReaderInterface   $cases           Reads the case a submission names.
	 * @param CaseDateNormaliserInterface $dates           Reads a stored date and today in the administrator's time zone.
	 * @param LoggerInterface             $logger          Structured logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseObjectReaderInterface $cases,
		private readonly CaseDateNormaliserInterface $dates,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mark the submission on time or late, with the day submissions closed.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false) {
			return;
		}

		try {
			$submission = $event->getObject()->jsonSerialize();
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: submission closing date check could not read the payload: ' . $e->getMessage());
			return;
		}

		$fields = $this->fieldsFor(submission: $submission);
		if ($fields === null) {
			return;
		}

		$closingDay = $this->closingDayOf(caseId: (new ReferenceId())->idOf(value: ($submission[$fields['case']] ?? null)), field: $fields['closesOn']);
		if ($closingDay === null) {
			return;
		}

		$receivedDay = ($this->dates->toCalendarDateOrNull(value: ($submission[$fields['receivedAt']] ?? null)) ?? $this->dates->todayAsCalendarDate());
		$timeliness  = self::ON_TIME;
		if (strcmp($receivedDay, $closingDay) > 0) {
			$timeliness = self::LATE;
		}

		$entity = $event->getObject();
		$entity->setObject(array_merge($entity->getObject(), [self::TIMELINESS => $timeliness, self::CLOSED_ON => $closingDay]));
	}//end handle()

	/**
	 * The submission fields of the schema this record belongs to, or null when it is no submission.
	 *
	 * @param array<string, mixed> $submission The record being created (incl. `@self`).
	 *
	 * @return array{case: string, closesOn: string, receivedAt: string}|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function fieldsFor(array $submission): ?array {
		foreach (self::SUBMISSIONS as $configKey => $fields) {
			if ((new SchemaMembership())->belongsTo(object: $submission, expected: $this->settingsService->getConfigValue($configKey)) === true) {
				return $fields;
			}
		}

		return null;
	}//end fieldsFor()

	/**
	 * The closing day of the case, or null when there is no case or it sets no closing day.
	 *
	 * @param string $caseId The case the submission names.
	 * @param string $field  The case field holding the closing day.
	 *
	 * @return string|null The `Y-m-d` day.
	 */
	private function closingDayOf(string $caseId, string $field): ?string {
		if ($caseId === '') {
			return null;
		}

		$case = $this->cases->fetchCaseById(caseUuid: $caseId);
		if ($case === null) {
			return null;
		}

		return $this->dates->toCalendarDateOrNull(value: $this->valueOf(case: $case, field: $field));
	}//end closingDayOf()

	/**
	 * The field's value on the case, or in its answered properties.
	 *
	 * @param array<string, mixed> $case  The case.
	 * @param string               $field The field name.
	 *
	 * @return mixed The value, or null.
	 */
	private function valueOf(array $case, string $field): mixed {
		if (isset($case[$field]) === true) {
			return $case[$field];
		}

		$entries = ($case['properties'] ?? null);
		if (is_array($entries) === false) {
			return null;
		}

		foreach ($entries as $entry) {
			if (is_array($entry) === true && (string)($entry['name'] ?? '') === $field) {
				return ($entry['value'] ?? null);
			}
		}

		return null;
	}//end valueOf()
}//end class
