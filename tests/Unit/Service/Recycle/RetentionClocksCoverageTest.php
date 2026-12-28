<?php

/**
 * RetentionClocks retention-month edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Recycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Recycle;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Recycle\RetentionClocks;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edges of the lawful-purpose retention lookup.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Recycle\RetentionClocks::class)]
class RetentionClocksCoverageTest extends TestCase {

	/**
	 * The case type resolver.
	 *
	 * @var CaseTypeResolver&MockObject
	 */
	private CaseTypeResolver $caseTypes;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Wire the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->caseTypes = $this->createMock(originalClassName: CaseTypeResolver::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the service under test.
	 *
	 * @return RetentionClocks
	 */
	private function clocks(): RetentionClocks {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $parameters = []): string => vsprintf($text, (array)$parameters)
		);

		return new RetentionClocks(caseTypes: $this->caseTypes, l10n: $l10n, logger: $this->logger);
	}//end clocks()

	/**
	 * A closed case without a case type has no lawful-purpose end date, and
	 * the resolver is never asked.
	 *
	 * @return void
	 */
	public function testClosedCaseWithoutCaseTypeHasNoDate(): void {
		$this->caseTypes->expects($this->never())->method('effectiveCaseType');

		$this->assertNull(actual: $this->clocks()->lawfulPurposeEndDate(case: ['endDate' => '2024-03-31']));

		$clocks = $this->clocks()->clocksFor(case: ['endDate' => '2024-03-31', 'caseType' => '  ']);
		$this->assertNull(actual: $clocks['lawfulPurpose']['date']);
		$this->assertSame(
			expected: 'This case type states no retention for personal data.',
			actual: $clocks['lawfulPurpose']['rule']
		);
		$this->assertFalse(condition: $clocks['disagree']);
	}//end testClosedCaseWithoutCaseTypeHasNoDate()

	/**
	 * An unreadable case type is logged with its id and yields no date.
	 *
	 * @return void
	 */
	public function testUnreadableCaseTypeIsLoggedAndYieldsNull(): void {
		$this->caseTypes->method('effectiveCaseType')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Dossiq: the case type behind the lawful-purpose clock could not be read',
				['caseType' => 'ct-1', 'error' => 'boom']
			);

		$this->assertNull(
			actual: $this->clocks()->lawfulPurposeEndDate(case: ['endDate' => '2024-03-31', 'caseType' => 'ct-1'])
		);
	}//end testUnreadableCaseTypeIsLoggedAndYieldsNull()

	/**
	 * A retention below one month or not numeric counts as none.
	 *
	 * @return void
	 */
	public function testNonPositiveOrNonNumericRetentionYieldsNull(): void {
		$this->caseTypes->method('effectiveCaseType')->willReturnOnConsecutiveCalls(
			['lawfulPurposeRetention' => 0],
			['lawfulPurposeRetention' => 'six']
		);

		$case = ['endDate' => '2024-03-31', 'caseType' => 'ct-1'];
		$this->assertNull(actual: $this->clocks()->lawfulPurposeEndDate(case: $case));
		$this->assertNull(actual: $this->clocks()->lawfulPurposeEndDate(case: $case));
	}//end testNonPositiveOrNonNumericRetentionYieldsNull()

	/**
	 * A case type reference given as an object is flattened via `@self.id`,
	 * and a month-end overflow is clamped back to the month end.
	 *
	 * @return void
	 */
	public function testCaseTypeObjectReferenceIsFlattened(): void {
		$this->caseTypes->expects($this->once())
			->method('effectiveCaseType')
			->with('ct-obj')
			->willReturn(['lawfulPurposeRetention' => '6']);

		$date = $this->clocks()->lawfulPurposeEndDate(
			case: ['endDate' => '2024-03-31', 'caseType' => ['@self' => ['id' => 'ct-obj']]]
		);

		$this->assertSame(expected: '2024-09-30', actual: $date);
	}//end testCaseTypeObjectReferenceIsFlattened()
}//end class
