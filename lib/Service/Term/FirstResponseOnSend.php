<?php

/**
 * The first message a worker sends to the requester is the case's first response.
 *
 * Decision of 30 Nov 2026 (REQ-TCF-01, option a): the first response is the
 * first message a worker sends to the requester about the case. The automatic
 * acknowledgement of receipt (Awb 4:3a) does not count: it goes out through
 * the requester-notice channel, never through a worker's case mail, so it
 * never reaches this class. The outcome is written once, and only for a case
 * type that declares a `firstResponse` term.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\FirstResponseOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCA\Dossiq\Service\WorkingDayCalculator;

/**
 * Records the first response when a worker's case mail to the requester leaves.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
 */
class FirstResponseOnSend {

	/**
	 * The requester's addresses on a case.
	 *
	 * @var CaseContactDirectory
	 */
	private readonly CaseContactDirectory $contacts;

	/**
	 * Constructor.
	 *
	 * @param FirstResponseOutcomeInterface      $outcomes    Writes the outcome on the case.
	 * @param TermResolutionInterface            $terms       Resolves the case type's first-response term.
	 * @param WorkingDayCalculator               $workingDays Counts the term's working days.
	 * @param CaseTypeSlugResolverInterface|null $slugs       Reads a case type uuid as the slug terms are keyed by.
	 */
	public function __construct(
		private readonly FirstResponseOutcomeInterface $outcomes,
		private readonly TermResolutionInterface $terms,
		private readonly WorkingDayCalculator $workingDays,
		private readonly ?CaseTypeSlugResolverInterface $slugs = null,
	) {
		$this->contacts = new CaseContactDirectory();
	}//end __construct()

	/**
	 * Record the first response of a case when this mail is it.
	 *
	 * Nothing is recorded when the case already has a first response, when
	 * the mail is not addressed to the requester, when the case type declares
	 * no first-response term, or when the case has no start date to count
	 * from. The outcome store logs a write it could not make and never
	 * throws, so a sent mail is never undone by its first response.
	 *
	 * @param string               $caseId    The case.
	 * @param array<string, mixed> $caseData  The case as the sender read it.
	 * @param string               $recipient The address the mail went to.
	 * @param DateTimeImmutable|null $sent    When it went out; now when not given.
	 *
	 * @return array{status: string, overrunDays: int}|null What was recorded, or null.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	public function recordIfFirst(string $caseId, array $caseData, string $recipient, ?DateTimeImmutable $sent = null): ?array {
		if ($this->isFirstToTheRequester(caseData: $caseData, recipient: $recipient) === false) {
			return null;
		}

		$term = $this->termOf(caseData: $caseData);
		$start = $this->startOf(caseData: $caseData);
		if ($term === null || $start === null) {
			return null;
		}

		return $this->recordDue(caseId: $caseId, due: $this->dueFrom(start: $start, term: $term), term: $term, sent: $sent);
	}//end recordIfFirst()

	/**
	 * Record the first response against its due moment.
	 *
	 * @param string                                 $caseId The case.
	 * @param DateTimeImmutable                      $due    When the first response was due.
	 * @param array{days: int, countingMode: string} $term   The first-response term.
	 * @param DateTimeImmutable|null                 $sent   When it went out; now when not given.
	 *
	 * @return array{status: string, overrunDays: int}|null What was recorded, or null.
	 */
	private function recordDue(string $caseId, DateTimeImmutable $due, array $term, ?DateTimeImmutable $sent): ?array {
		return $this->outcomes->record(
			caseId: $caseId,
			due: $due,
			sent: ($sent ?? new DateTimeImmutable()),
			countingMode: $term['countingMode'],
		);
	}//end recordDue()

	/**
	 * Whether the case has no first response yet and the mail went to the requester.
	 *
	 * @param array<string, mixed> $caseData  The case.
	 * @param string               $recipient The address the mail went to.
	 *
	 * @return bool
	 */
	private function isFirstToTheRequester(array $caseData, string $recipient): bool {
		return trim((string)($caseData['firstResponseAt'] ?? '')) === ''
			&& $this->isToTheRequester(caseData: $caseData, recipient: $recipient) === true;
	}//end isFirstToTheRequester()

	/**
	 * Whether the mail went to one of the requester's addresses on the case.
	 *
	 * @param array<string, mixed> $caseData  The case.
	 * @param string               $recipient The address the mail went to.
	 *
	 * @return bool True when it did.
	 */
	private function isToTheRequester(array $caseData, string $recipient): bool {
		$recipient = strtolower(trim($recipient));
		foreach ($this->contacts->applicantAddresses(caseData: $caseData) as $address) {
			if (strtolower(trim((string)$address)) === $recipient) {
				return true;
			}
		}

		return false;
	}//end isToTheRequester()

	/**
	 * The case type's first-response term: its days and counting mode.
	 *
	 * @param array<string, mixed> $caseData The case, which also carries the organisation, service and priority.
	 *
	 * @return array{days: int, countingMode: string}|null The term, or null when none is declared.
	 */
	private function termOf(array $caseData): ?array {
		$caseType = $this->caseTypeSlugOf(caseData: $caseData);
		if ($caseType === null) {
			return null;
		}

		$resolved = $this->terms->resolve(caseType: $caseType, context: $caseData, kind: TermKind::FIRST_RESPONSE);
		$days = (int)($resolved['definition']['standardDurationDays'] ?? 0);
		if ($days <= 0) {
			return null;
		}

		return ['days' => $days, 'countingMode' => self::countingModeOf(definition: (array)($resolved['definition'] ?? []))];
	}//end termOf()

	/**
	 * The case's case type as a slug, or null when the case names none.
	 *
	 * @param array<string, mixed> $caseData The case.
	 *
	 * @return string|null
	 */
	private function caseTypeSlugOf(array $caseData): ?string {
		$caseType = trim((string)($caseData['caseType'] ?? ''));
		if ($caseType === '') {
			return null;
		}

		if ($this->slugs === null) {
			return $caseType;
		}

		return $this->slugs->toSlug(reference: $caseType);
	}//end caseTypeSlugOf()

	/**
	 * The counting mode a term definition declares: working days, else calendar days.
	 *
	 * @param array<string, mixed> $definition The term definition.
	 *
	 * @return string
	 */
	private static function countingModeOf(array $definition): string {
		if ((string)($definition['countingMode'] ?? '') === WorkingDayRoll::MODE_WORKING_DAYS) {
			return WorkingDayRoll::MODE_WORKING_DAYS;
		}

		return WorkingDayRoll::MODE_CALENDAR_DAYS;
	}//end countingModeOf()

	/**
	 * The moment the term counts from: the case's start date.
	 *
	 * @param array<string, mixed> $caseData The case.
	 *
	 * @return DateTimeImmutable|null The start, or null when the case has none that reads as a date.
	 */
	private function startOf(array $caseData): ?DateTimeImmutable {
		$value = trim((string)($caseData['startDate'] ?? ''));
		if ($value === '') {
			return null;
		}

		$start = date_create_immutable($value);
		if ($start === false) {
			return null;
		}

		return $start;
	}//end startOf()

	/**
	 * The end of the last day of the term: a response sent any time that day is on time.
	 *
	 * @param DateTimeImmutable                      $start The start of the case.
	 * @param array{days: int, countingMode: string} $term  The term.
	 *
	 * @return DateTimeImmutable The due moment.
	 */
	private function dueFrom(DateTimeImmutable $start, array $term): DateTimeImmutable {
		$due = $start->modify('+' . $term['days'] . ' days');
		if ($term['countingMode'] === WorkingDayRoll::MODE_WORKING_DAYS) {
			$due = $this->workingDays->addWorkingDays(start: $start, days: $term['days']);
		}

		return $due->setTime(23, 59, 59);
	}//end dueFrom()
}//end class
