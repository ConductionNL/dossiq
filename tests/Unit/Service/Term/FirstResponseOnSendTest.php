<?php

/**
 * Unit tests for FirstResponseOnSend.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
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

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\FirstResponseOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Service\Term\FirstResponseOnSend;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\WorkingDayCalculator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The first worker mail to the requester records the first response, once.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
 */
#[CoversClass(\OCA\Dossiq\Service\Term\FirstResponseOnSend::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseContactDirectory::class)]
final class FirstResponseOnSendTest extends TestCase {

	/**
	 * A case of a type with a first-response term, started on Monday 7 September 2026.
	 *
	 * @var array<string, mixed>
	 */
	private const CASE = [
		'caseType' => 'case-type-uuid',
		'startDate' => '2026-09-07T09:00:00+02:00',
		'email' => 'aanvrager@example.nl',
		'organisation' => 'org-1',
	];

	/**
	 * The outcome store.
	 *
	 * @var FirstResponseOutcomeInterface&MockObject
	 */
	private FirstResponseOutcomeInterface&MockObject $outcomes;

	/**
	 * The term resolution.
	 *
	 * @var TermResolutionInterface&MockObject
	 */
	private TermResolutionInterface&MockObject $terms;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->outcomes = $this->createMock(originalClassName: FirstResponseOutcomeInterface::class);
		$this->terms = $this->createMock(originalClassName: TermResolutionInterface::class);
	}//end setUp()

	/**
	 * The subject, with working days that skip the weekend.
	 *
	 * @return FirstResponseOnSend The subject.
	 */
	private function subject(): FirstResponseOnSend {
		$workingDays = $this->createMock(originalClassName: WorkingDayCalculator::class);
		$workingDays->method('addWorkingDays')->willReturnCallback(
			static function (DateTimeImmutable $start, int $days): DateTimeImmutable {
				$date = $start;
				while ($days > 0) {
					$date = $date->modify(modifier: '+1 day');
					if ((int)$date->format(format: 'N') < 6) {
						$days--;
					}
				}

				return $date;
			}
		);
		$slugs = $this->createMock(originalClassName: CaseTypeSlugResolverInterface::class);
		$slugs->method('toSlug')->willReturnMap([['case-type-uuid', 'omgevingsvergunning']]);

		return new FirstResponseOnSend(
			outcomes: $this->outcomes,
			terms: $this->terms,
			workingDays: $workingDays,
			slugs: $slugs,
		);
	}//end subject()

	/**
	 * The case type declares a first-response term of three working days.
	 *
	 * @param string $mode The counting mode.
	 *
	 * @return void
	 */
	private function declaresThreeDays(string $mode = 'workingDays'): void {
		$this->terms->method('resolve')->willReturnCallback(
			function (string $caseType, array $context, string $kind) use ($mode): ?array {
				$this->assertSame(expected: 'omgevingsvergunning', actual: $caseType);
				$this->assertSame(expected: TermKind::FIRST_RESPONSE, actual: $kind);
				$this->assertSame(expected: 'org-1', actual: $context['organisation']);

				return ['definition' => ['standardDurationDays' => 3, 'countingMode' => $mode], 'resolvedFrom' => 'caseType', 'snapshot' => []];
			}
		);
	}//end declaresThreeDays()

	/**
	 * A mail on the sixth working day is recorded against the end of the third working day.
	 *
	 * @return void
	 */
	public function testAMailToTheRequesterRecordsTheFirstResponseAgainstTheTerm(): void {
		$this->declaresThreeDays();
		$sent = new DateTimeImmutable('2026-09-15T10:00:00+02:00');
		$this->outcomes->expects($this->once())->method('record')
			->willReturnCallback(
				function (string $caseId, DateTimeImmutable $due, DateTimeImmutable $at, string $countingMode) use ($sent): array {
					$this->assertSame(expected: 'case-1', actual: $caseId);
					$this->assertSame(expected: '2026-09-10T23:59:59+02:00', actual: $due->format(format: DATE_ATOM));
					$this->assertSame(expected: $sent, actual: $at);
					$this->assertSame(expected: 'workingDays', actual: $countingMode);

					return ['status' => 'missed', 'overrunDays' => 3];
				}
			);

		$recorded = $this->subject()->recordIfFirst(caseId: 'case-1', caseData: self::CASE, recipient: 'Aanvrager@Example.nl', sent: $sent);

		$this->assertSame(expected: ['status' => 'missed', 'overrunDays' => 3], actual: $recorded);
	}//end testAMailToTheRequesterRecordsTheFirstResponseAgainstTheTerm()

	/**
	 * A calendar-day term counts every day.
	 *
	 * @return void
	 */
	public function testACalendarDayTermCountsEveryDay(): void {
		$this->declaresThreeDays(mode: 'calendarDays');
		$this->outcomes->expects($this->once())->method('record')
			->with('case-1', new DateTimeImmutable('2026-09-10T23:59:59+02:00'), $this->anything(), 'calendarDays')
			->willReturn(['status' => 'met', 'overrunDays' => 0]);

		$this->subject()->recordIfFirst(
			caseId: 'case-1',
			caseData: self::CASE,
			recipient: 'aanvrager@example.nl',
			sent: new DateTimeImmutable('2026-09-08T10:00:00+02:00'),
		);
	}//end testACalendarDayTermCountsEveryDay()

	/**
	 * A case that already has its first response, a mail to someone else, and a case type without the term record nothing.
	 *
	 * @return void
	 */
	public function testOnlyTheFirstMailToTheRequesterOfATypeWithTheTermCounts(): void {
		$this->outcomes->expects($this->never())->method('record');
		$sent = new DateTimeImmutable('2026-09-08T10:00:00+02:00');
		$subject = $this->subject();

		$this->assertNull(
			actual: $subject->recordIfFirst(
				caseId: 'case-1',
				caseData: (self::CASE + ['firstResponseAt' => '2026-09-08T09:00:00+02:00']),
				recipient: 'aanvrager@example.nl',
				sent: $sent,
			)
		);
		$this->assertNull(actual: $subject->recordIfFirst(caseId: 'case-1', caseData: self::CASE, recipient: 'collega@gemeente.nl', sent: $sent));

		$this->terms->method('resolve')->willReturn(null);
		$this->assertNull(actual: $subject->recordIfFirst(caseId: 'case-1', caseData: self::CASE, recipient: 'aanvrager@example.nl', sent: $sent));
	}//end testOnlyTheFirstMailToTheRequesterOfATypeWithTheTermCounts()

	/**
	 * A case without a start date has nothing to count from.
	 *
	 * @return void
	 */
	public function testACaseWithoutAStartDateRecordsNothing(): void {
		$this->declaresThreeDays();
		$this->outcomes->expects($this->never())->method('record');
		$case = self::CASE;
		unset($case['startDate']);

		$this->assertNull(
			actual: $this->subject()->recordIfFirst(caseId: 'case-1', caseData: $case, recipient: 'aanvrager@example.nl', sent: new DateTimeImmutable())
		);
	}//end testACaseWithoutAStartDateRecordsNothing()

	/**
	 * A case without a case type asks for no term, and an unreadable start date has nothing to count from.
	 *
	 * @return void
	 */
	public function testNoCaseTypeOrAnUnreadableStartRecordsNothing(): void {
		$this->outcomes->expects($this->never())->method('record');
		$withoutType = self::CASE;
		$withoutType['caseType'] = '  ';
		$unreadable = self::CASE;
		$unreadable['startDate'] = 'ergens volgende week';

		$this->terms->expects($this->once())->method('resolve')->willReturn(
			value: ['definition' => ['standardDurationDays' => 3, 'countingMode' => 'workingDays'], 'resolvedFrom' => 'caseType', 'snapshot' => []]
		);
		$subject = $this->subject();

		$this->assertNull(
			actual: $subject->recordIfFirst(caseId: 'case-1', caseData: $withoutType, recipient: 'aanvrager@example.nl', sent: new DateTimeImmutable())
		);
		$this->assertNull(
			actual: $subject->recordIfFirst(caseId: 'case-1', caseData: $unreadable, recipient: 'aanvrager@example.nl', sent: new DateTimeImmutable())
		);
	}//end testNoCaseTypeOrAnUnreadableStartRecordsNothing()
}//end class
