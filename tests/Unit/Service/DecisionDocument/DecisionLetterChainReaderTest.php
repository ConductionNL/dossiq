<?php

/**
 * Unit tests for DecisionLetterChainReader: the chain for a reader of the case;
 * 401 anonymous and 403 without read access, neither reading anything.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionLetterChainReader;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionLetterChain::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionLetterChainReader::class)]
class DecisionLetterChainReaderTest extends TestCase {

	/**
	 * The session double.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The case access guard double.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface&MockObject $guard;

	/**
	 * The repository double.
	 *
	 * @var DecisionDocumentRepository&MockObject
	 */
	private DecisionDocumentRepository&MockObject $repository;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->repository = $this->createMock(originalClassName: DecisionDocumentRepository::class);
	}//end setUp()

	/**
	 * The reader under test.
	 *
	 * @return DecisionLetterChainReader
	 */
	private function reader(): DecisionLetterChainReader {
		return new DecisionLetterChainReader(session: $this->session, guard: $this->guard, repository: $this->repository);
	}//end reader()

	/**
	 * A reader of the case gets its beschikkingen in issue order, with the replaced one naming its successor.
	 *
	 * @return void
	 */
	public function testAReaderOfTheCaseGetsItsChainInIssueOrder(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->guard->expects($this->once())->method('allowsRead')->with('case-1', $user)->willReturn(true);
		$second = ['id' => 'b2', 'reference' => 'B-2', 'decisionType' => 'amendment', 'currentStatus' => 'signed', '@self' => ['created' => '2026-02-01']];
		$first = ['id' => 'b1', 'reference' => 'B-1', 'currentStatus' => 'sent', 'supersededBy' => 'b2', '@self' => ['created' => '2026-01-01']];
		$this->repository->expects($this->once())->method('findByCase')->with('case-1')->willReturn([$second, $first]);

		$chain = $this->reader()->forCase(caseId: 'case-1');

		$this->assertSame(expected: ['b1', 'b2'], actual: array_column($chain, 'id'));
		$this->assertSame(expected: ['replaced', 'in-force'], actual: array_column($chain, 'state'));
		$this->assertSame(expected: 'B-2', actual: $chain[0]['replacedBy']);
	}//end testAReaderOfTheCaseGetsItsChainInIssueOrder()

	/**
	 * Without a signed-in user the read is refused with 401 and nothing is read.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->repository->expects($this->never())->method('findByCase');

		try {
			$this->reader()->forCase(caseId: 'case-1');
			$this->fail(message: 'An anonymous caller read the chain');
		} catch (RefusedException $refusal) {
			$this->assertSame(expected: 401, actual: $refusal->getStatus());
		}
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * Someone who may not read the case is refused with 403 and nothing is read.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotReadTheCaseIsRefused(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->guard->method('allowsRead')->willReturn(false);
		$this->repository->expects($this->never())->method('findByCase');

		try {
			$this->reader()->forCase(caseId: 'case-1');
			$this->fail(message: 'A caller without read access read the chain');
		} catch (RefusedException $refusal) {
			$this->assertSame(expected: RefusedException::STATUS_FORBIDDEN, actual: $refusal->getStatus());
			$this->assertSame(expected: 'You may not read this case', actual: $refusal->getSentence());
		}
	}//end testACallerWhoMayNotReadTheCaseIsRefused()
}//end class
