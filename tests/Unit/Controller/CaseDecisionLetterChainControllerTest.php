<?php

/**
 * Unit tests for CaseDecisionLetterChainController: the chain for a reader of
 * the case, and a refusal answered with its own sentence and status.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseDecisionLetterChainController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionLetterChainReader;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseDecisionLetterChainController::class)]
class CaseDecisionLetterChainControllerTest extends TestCase {

	/**
	 * The chain reader double.
	 *
	 * @var DecisionLetterChainReader&MockObject
	 */
	private DecisionLetterChainReader&MockObject $reader;

	/**
	 * Set up the reader double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reader = $this->createMock(originalClassName: DecisionLetterChainReader::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return CaseDecisionLetterChainController
	 */
	private function controller(): CaseDecisionLetterChainController {
		return new CaseDecisionLetterChainController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			chain: $this->reader,
		);
	}//end controller()

	/**
	 * A reader of the case gets the chain as `results`.
	 *
	 * @return void
	 */
	public function testAReaderOfTheCaseGetsItsChain(): void {
		$rows = [['id' => 'b1', 'reference' => 'B-2026-000123', 'state' => 'in-force']];
		$this->reader->expects($this->once())->method('forCase')->with('case-1')->willReturn($rows);

		$response = $this->controller()->index(id: 'case-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => $rows], actual: $response->getData());
	}//end testAReaderOfTheCaseGetsItsChain()

	/**
	 * A refusal answers its sentence with its own status.
	 *
	 * @return void
	 */
	public function testARefusalAnswersItsSentenceAndStatus(): void {
		$refusal = new RefusedException(
			rule: 'case-not-readable',
			sentence: 'You may not read this case',
			status: RefusedException::STATUS_FORBIDDEN,
		);
		$this->reader->method('forCase')->willThrowException($refusal);

		$response = $this->controller()->index(id: 'case-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'You may not read this case'], actual: $response->getData());
	}//end testARefusalAnswersItsSentenceAndStatus()
}//end class
