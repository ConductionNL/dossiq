<?php

/**
 * DeadlinePauseService guard and rationale coverage tests.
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
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\Pause\PauseReasonReader;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The pre-flight pause check and the rationale a suspension is written with.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DeadlinePauseService::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class DeadlinePauseServiceCoverageTest extends TestCase {

	/**
	 * The term service.
	 *
	 * @var TermService&MockObject
	 */
	private TermService $terms;

	/**
	 * The declarations reader.
	 *
	 * @var TermDeclarationReader&MockObject
	 */
	private TermDeclarationReader $declarations;

	/**
	 * The pause reasons reader.
	 *
	 * @var PauseReasonReader&MockObject
	 */
	private PauseReasonReader $reasons;

	/**
	 * Set up the doubles: one open instance of case-1, suspension allowed up to 30 days.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->terms = $this->createMock(originalClassName: TermService::class);
		$this->terms->method('getTermijnInstance')->willReturnMap(
			[
				['term-1', ['id' => 'term-1', 'case' => ' case-1 ', 'status' => 'running']],
				['term-paused', ['id' => 'term-paused', 'case' => 'case-1', 'status' => 'paused']],
			]
		);
		$this->declarations = $this->createMock(originalClassName: TermDeclarationReader::class);
		$this->declarations->method('forCase')->willReturn(['suspensionAllowed' => true, 'maxSuspensionDays' => 30]);
		$this->reasons = $this->createMock(originalClassName: PauseReasonReader::class);
	}//end setUp()

	/**
	 * The service with the given reasons reader.
	 *
	 * @param PauseReasonReader|null $reasons The reasons reader, or none.
	 *
	 * @return DeadlinePauseService
	 */
	private function service(?PauseReasonReader $reasons): DeadlinePauseService {
		return new DeadlinePauseService(termService: $this->terms, declarations: $this->declarations, reasons: $reasons);
	}//end service()

	/**
	 * A case type that declares no reasons takes a pause under any reason.
	 *
	 * @return void
	 */
	public function testAssertMayPauseAcceptsAnyReasonWhenNoneAreDeclared(): void {
		$this->reasons->expects($this->once())->method('forCase')->with('case-1')->willReturn([]);

		$this->service(reasons: $this->reasons)->assertMayPause(termInstanceId: 'term-1', durationDays: 10, pauseReason: ' herstel ');

		$this->addToAssertionCount(count: 1);
	}//end testAssertMayPauseAcceptsAnyReasonWhenNoneAreDeclared()

	/**
	 * The check refuses an undeclared reason, a too-long pause and a paused instance.
	 *
	 * @return void
	 */
	public function testAssertMayPauseRefusesWhatThePauseWouldRefuse(): void {
		$this->reasons->method('forCase')->willReturn([['key' => 'advies', 'name' => 'Advies', 'legalBasis' => 'Awb 4:15']]);
		$service = $this->service(reasons: $this->reasons);

		try {
			$service->assertMayPause(termInstanceId: 'term-1', durationDays: 10, pauseReason: 'herstel');
			$this->fail(message: 'An undeclared reason should be refused.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'pause-reason-not-declared', actual: $e->getRule());
		}

		try {
			$service->assertMayPause(termInstanceId: 'term-1', durationDays: 31, pauseReason: 'advies');
			$this->fail(message: 'A pause beyond the maximum should be refused.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'suspension-beyond-declared-maximum', actual: $e->getRule());
		}

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'TermijnInstance already paused: term-paused');
		$service->assertMayPause(termInstanceId: 'term-paused', durationDays: 1);
	}//end testAssertMayPauseRefusesWhatThePauseWouldRefuse()

	/**
	 * Without a reasons reader no reason is offered.
	 *
	 * @return void
	 */
	public function testNoReasonsReaderOffersNothing(): void {
		$this->assertSame(expected: [], actual: $this->service(reasons: null)->offeredReasons(caseId: 'case-1'));
	}//end testNoReasonsReaderOffersNothing()

	/**
	 * Without a picked reason the handler's own text is the rationale, and it is required.
	 *
	 * @return void
	 */
	public function testRationaleWithoutPickedReasonIsTheHandlersText(): void {
		$service = $this->service(reasons: null);

		$this->assertSame(expected: 'Wacht op stukken', actual: $service->suspendRationale(caseId: 'case-1', reason: 'Wacht op stukken', pauseReason: ''));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'reason_required');
		$service->suspendRationale(caseId: 'case-1', reason: '  ', pauseReason: '');
	}//end testRationaleWithoutPickedReasonIsTheHandlersText()

	/**
	 * A picked reason later in the declared list is found past the others; its name is the rationale.
	 *
	 * @return void
	 */
	public function testPickedReasonIsFoundPastOtherDeclaredReasons(): void {
		$this->reasons->method('forCase')->willReturn(
			[
				['key' => 'advies', 'name' => 'Advies', 'legalBasis' => 'Awb 4:15'],
				['key' => 'herstel', 'name' => 'Herstel verzuim', 'legalBasis' => 'Awb 4:5'],
			]
		);

		$rationale = $this->service(reasons: $this->reasons)->suspendRationale(caseId: 'case-1', reason: '', pauseReason: 'herstel');

		$this->assertSame(expected: 'Herstel verzuim', actual: $rationale);
	}//end testPickedReasonIsFoundPastOtherDeclaredReasons()
}//end class
