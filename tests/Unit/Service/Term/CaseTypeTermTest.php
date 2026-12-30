<?php

/**
 * CaseTypeTerm Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DeadlineExtensionService;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\CaseTypeTerm;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for CaseTypeTerm.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\CaseTypeTerm::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseTypeTermTest extends TestCase {
	use MakesCaseDateNormaliser;


	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var CaseTypeTerm
	 */
	private CaseTypeTerm $service;

	/**
	 * @var TermDefinitions&\PHPUnit\Framework\MockObject\MockObject
	 */
	private TermDefinitions $definitions;

	/**
	 * @var DeadlineExtensionService&\PHPUnit\Framework\MockObject\MockObject
	 */
	private DeadlineExtensionService $extensions;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->definitions = $this->createMock(TermDefinitions::class);
		$this->definitions->method('activeFor')->willReturnCallback(
			static fn (string $caseType): ?array => $caseType === 'woo-verzoek'
				? ['standardDurationDays' => 28, 'extensionCapacity' => 14, 'countExtensions' => 1]
				: null
		);
		$this->definitions->method('endDateFor')->willReturnCallback(
			static fn (DateTimeImmutable $start, int $days): DateTimeImmutable => $start->modify('+' . $days . ' days')
		);
		$this->definitions->method('countedEndDateFor')->willReturnCallback(
			static fn (DateTimeImmutable $start, int $days): DateTimeImmutable => $start->modify('+' . $days . ' days')
		);
		$this->extensions = $this->createMock(DeadlineExtensionService::class);

		$this->service = new CaseTypeTerm(
			logger: $this->logger,
			dates: $this->caseDates(),
			definitions: $this->definitions,
			extensions: $this->extensions,
		);
	}//end setUp()

	/**
	 * Calculate returns 28-day deadline from receipt date.
	 *
	 * Acceptance criterion: case created 2026-05-01 → expectedResolution 2026-05-29.
	 *
	 * @return void
	 */
	public function testCalculateReturns28DayDeadline(): void {
		$result = $this->service->endFor(caseType: 'woo-verzoek', receiptDate: '2026-05-01', ruleScope: 'woo');

		$this->assertSame('2026-05-29', $result['expectedResolution']);
		$this->assertSame('P28D', $result['processingPeriod']);
	}//end testCalculateReturns28DayDeadline()

	/**
	 * Calculate refuses a date it cannot read, and names the field.
	 *
	 * The refusal used to say "Invalid receiptDate"; it now says which field
	 * and what a readable value looks like, because the handler reading it is
	 * the one who has to fix it.
	 *
	 * @return void
	 */
	public function testCalculateThrowsForInvalidDate(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/receiptDate/');

		$this->service->endFor(caseType: 'woo-verzoek', receiptDate: 'not-a-date', ruleScope: 'woo');
	}//end testCalculateThrowsForInvalidDate()

	/**
	 * A d-m-Y value is refused rather than read as a day PHP happens to accept.
	 *
	 * @return void
	 */
	public function testCalculateRefusesADayMonthYearValue(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->service->endFor(caseType: 'woo-verzoek', receiptDate: '31-01-2028', ruleScope: 'woo');
	}//end testCalculateRefusesADayMonthYearValue()

	/**
	 * Without an administered Woo term definition the term is not counted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function testCalculateRefusesWithoutADefinition(): void {
		$service = new CaseTypeTerm(
			logger: $this->logger,
			dates: $this->caseDates(),
		);

		try {
			$service->endFor(caseType: 'woo-verzoek', receiptDate: '2026-05-01', ruleScope: 'woo');
			self::fail('A Woo term without a definition must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('woo-term-definition-missing', $e->getRule());
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
		}
	}//end testCalculateRefusesWithoutADefinition()

	/**
	 * The extension goes through the term engine on the statutory term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function testExtendDeadlineExtendsTheStatutoryTerm(): void {
		$this->extensions->expects(self::once())->method('extendStatutoryTermOfCase')
			->with('case-uuid-001', 'Complex request', 14, self::isInstanceOf(\Closure::class))
			->willReturn([
				'previous' => '2026-05-29',
				'instance' => ['id' => 'ti-1', 'status' => 'verlengd', 'endDateCurrent' => '2026-06-12', 'countExtensions' => 1],
			]);

		$result = $this->service->extendTermOfCase(caseType: 'woo-verzoek', caseId: 'case-uuid-001', reason: 'Complex request', ruleScope: 'woo');

		self::assertSame('2026-05-29', $result['previousDeadline']);
		self::assertSame('2026-06-12', $result['deadline']);
		self::assertSame(1, $result['countExtensions']);
		self::assertSame('ti-1', $result['termInstanceId'], 'the notice names the term it extended');
		self::assertSame('case-uuid-001', $result['caseId']);
		self::assertSame('Complex request', $result['extensionReason']);
	}//end testExtendDeadlineExtendsTheStatutoryTerm()

	/**
	 * The two weeks count from the original end of the first four, unrolled.
	 *
	 * A request received on Saturday 2 May 2026 has its four weeks end on
	 * Saturday 30 May, which the Algemene termijnenwet carries to Monday
	 * 1 June. The extension counts from the Saturday (Ruben, 2026-10-09):
	 * 13 June, which the engine then rolls in turn.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function testTheExtensionCountsFromTheUnrolledOriginalEnd(): void {
		$base = null;
		$this->extensions->method('extendStatutoryTermOfCase')->willReturnCallback(
			static function (string $caseId, string $rationale, int $days, \Closure $baseOf) use (&$base): array {
				$base = $baseOf(['id' => 'ti-1', 'startDate' => '2026-05-02T10:00:00+02:00', 'endDateCurrent' => '2026-06-01']);
				return ['previous' => '2026-06-01', 'instance' => ['endDateCurrent' => '2026-06-15', 'countExtensions' => 1]];
			}
		);

		$this->service->extendTermOfCase(caseType: 'woo-verzoek', caseId: 'case-uuid-001', reason: 'Veel documenten', ruleScope: 'woo');

		self::assertSame('2026-05-30', $base, 'From the Saturday the four weeks end on, not the Monday it rolled to.');
	}//end testTheExtensionCountsFromTheUnrolledOriginalEnd()

	/**
	 * A second extension is refused with 409, not a 500.
	 *
	 * Acceptance criterion: second extension attempt returns error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function testExtendDeadlineRefusesASecondExtension(): void {
		$this->extensions->method('extendStatutoryTermOfCase')
			->willThrowException(new RefusedException(rule: 'extension-ceiling-reached', sentence: 'This term has had every extension it allows (1).'));

		try {
			$this->service->extendTermOfCase(caseType: 'woo-verzoek', caseId: 'case-uuid-001', reason: 'Complex request', ruleScope: 'woo');
			self::fail('A second extension must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('extension-ceiling-reached', $e->getRule());
			self::assertSame(409, $e->getStatus());
		}
	}//end testExtendDeadlineRefusesASecondExtension()

	/**
	 * ExtendDeadline throws when reason is empty.
	 *
	 * @return void
	 */
	public function testExtendDeadlineThrowsForEmptyReason(): void {
		try {
			$this->service->extendTermOfCase(caseType: 'woo-verzoek', caseId: 'case-uuid-001', reason: '', ruleScope: 'woo');
			self::fail('An extension without a reason must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('woo-extension-reason-missing', $e->getRule());
			self::assertSame(422, $e->getStatus());
		}
	}//end testExtendDeadlineThrowsForEmptyReason()

	/**
	 * Without a term engine the extension is refused as unavailable, before anything is extended.
	 *
	 * @return void
	 */
	public function testExtendDeadlineWithoutATermEngineIsUnavailable(): void {
		$service = new CaseTypeTerm(
			logger: $this->logger,
			dates: $this->caseDates(),
			definitions: $this->definitions,
		);

		try {
			$service->extendTermOfCase(caseType: 'woo-verzoek', caseId: 'case-uuid-001', reason: 'More time needed', ruleScope: 'woo');
			self::fail('An extension without a term engine must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('woo-extension-unavailable', $e->getRule());
			self::assertSame(422, $e->getStatus());
		}
	}//end testExtendDeadlineWithoutATermEngineIsUnavailable()
}//end class
