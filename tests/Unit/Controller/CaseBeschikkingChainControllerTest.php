<?php

/**
 * Unit tests for CaseBeschikkingChainController: the chain for a reader of
 * the case, and a refusal answered with its own sentence and status.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseBeschikkingChainController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Beschikking\BeschikkingChainReader;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Controller\CaseBeschikkingChainController
 * @uses \OCA\Dossiq\Exception\RefusedException
 */
class CaseBeschikkingChainControllerTest extends TestCase {

	/**
	 * The chain reader double.
	 *
	 * @var BeschikkingChainReader&MockObject
	 */
	private BeschikkingChainReader&MockObject $reader;

	/**
	 * Set up the reader double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reader = $this->createMock(originalClassName: BeschikkingChainReader::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return CaseBeschikkingChainController
	 */
	private function controller(): CaseBeschikkingChainController {
		return new CaseBeschikkingChainController(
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
