<?php

/**
 * DeadlineExtensionService refusal-path tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\DeadlineExtensionService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the refusals DeadlineExtensionService's other tests leave out.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DeadlineExtensionService::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\CaseDeadlineMirror::class)]
#[UsesClass(\OCA\Dossiq\Service\ExtensionRun::class)]
#[UsesClass(\OCA\Dossiq\Service\ExtensionLimits::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\MirroredCaseDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\StatutoryTermReading::class)]
class DeadlineExtensionServiceCoverageTest extends TestCase {

	/**
	 * The term service.
	 *
	 * @var TermService&MockObject
	 */
	private TermService&MockObject $terms;

	/**
	 * The date normaliser.
	 *
	 * @var CaseDateNormaliser&MockObject
	 */
	private CaseDateNormaliser&MockObject $dates;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->terms = $this->createMock(originalClassName: TermService::class);
		$this->dates = $this->createMock(originalClassName: CaseDateNormaliser::class);
		$this->dates->method('parse')->willReturnCallback(static fn (mixed $value): DateTimeImmutable => new DateTimeImmutable((string)$value));
		$this->dates->method('formatCalendarDate')->willReturnCallback(static fn (DateTimeInterface $moment): string => $moment->format('Y-m-d'));
	}//end setUp()

	/**
	 * The service, with or without the term engine's case mirror.
	 *
	 * @param boolean $withMirror Whether the mirror is wired.
	 *
	 * @return DeadlineExtensionService
	 */
	private function service(bool $withMirror): DeadlineExtensionService {
		$mirror = null;
		if ($withMirror === true) {
			$mirror = new CaseDeadlineMirror(
				settingsService: $this->createMock(originalClassName: SettingsService::class),
				store: $this->createMock(originalClassName: TermInstanceStore::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
			);
		}

		return new DeadlineExtensionService(termService: $this->terms, dates: $this->dates, mirror: $mirror);
	}//end service()

	/**
	 * Without the term engine a statutory extension is refused as indeterminate.
	 *
	 * @return void
	 */
	public function testWithoutTheTermEngineTheExtensionIsIndeterminate(): void {
		$this->terms->expects($this->never())->method('instancesForCase');

		try {
			$this->service(withMirror: false)->extendStatutoryTermOfCase(caseId: 'case-1', rationale: 'Advies nodig', days: 14);
			$this->fail(message: 'Expected a refusal');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'term-engine-unavailable', actual: $e->getRule());
			$this->assertSame(expected: RefusedException::STATUS_INDETERMINATE, actual: $e->getStatus());
		}
	}//end testWithoutTheTermEngineTheExtensionIsIndeterminate()

	/**
	 * A refusal raised while extending passes through unchanged, not as a ceiling.
	 *
	 * @return void
	 */
	public function testARefusalWhileExtendingPassesThrough(): void {
		$refusal = new RefusedException(rule: 'terms-unreadable', sentence: 'The terms could not be read.');
		$this->terms->method('instancesForCase')->with('case-1')
			->willReturn([['id' => 'ti-1', 'status' => 'running', 'endDateCurrent' => '2026-10-01']]);
		$this->terms->expects($this->once())->method('getTermijnInstance')->with('ti-1')->willThrowException($refusal);

		try {
			$this->service(withMirror: true)->extendStatutoryTermOfCase(caseId: 'case-1', rationale: 'Advies nodig', days: 14);
			$this->fail(message: 'Expected a refusal');
		} catch (RefusedException $e) {
			$this->assertSame(expected: $refusal, actual: $e);
		}
	}//end testARefusalWhileExtendingPassesThrough()

	/**
	 * An extension of an unknown term instance is refused before anything is stored.
	 *
	 * @return void
	 */
	public function testUnknownInstanceIsRefused(): void {
		$this->terms->method('getTermijnInstance')->willReturn(null);
		$this->terms->expects($this->never())->method('updateTermijnInstance');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'TermijnInstance not found: ti-9');

		$this->service(withMirror: false)->requestExtension(termInstanceId: 'ti-9', rationale: 'Advies nodig', newEndDate: '2026-11-01');
	}//end testUnknownInstanceIsRefused()

	/**
	 * A malformed end date is refused before the instance is read.
	 *
	 * @return void
	 */
	public function testMalformedEndDateIsRefused(): void {
		$this->terms->expects($this->never())->method('getTermijnInstance');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'newEinddatum must be in YYYY-MM-DD format');

		$this->service(withMirror: false)->requestSupervisorExtension(termInstanceId: 'ti-9', rationale: 'Advies nodig', newEndDate: '1-11-2026');
	}//end testMalformedEndDateIsRefused()
}//end class
