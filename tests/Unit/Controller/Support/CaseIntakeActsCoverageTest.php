<?php

/**
 * CaseIntakeActs refusal and success tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseIntakeActs;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\AdmissibilityJudgementInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers what CaseIntakeActsTest leaves out.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\CaseIntakeActs::class)]
class CaseIntakeActsCoverageTest extends TestCase {

	/**
	 * The refusal outcome.
	 *
	 * @var RefusalOutcomeInterface&MockObject
	 */
	private RefusalOutcomeInterface&MockObject $refusal;

	/**
	 * The admissibility judgement.
	 *
	 * @var AdmissibilityJudgementInterface&MockObject
	 */
	private AdmissibilityJudgementInterface&MockObject $admissibility;

	/**
	 * The acting user.
	 *
	 * @var IUser&MockObject
	 */
	private IUser&MockObject $user;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->refusal = $this->createMock(originalClassName: RefusalOutcomeInterface::class);
		$this->admissibility = $this->createMock(originalClassName: AdmissibilityJudgementInterface::class);
		$this->user = $this->createMock(originalClassName: IUser::class);
		$this->user->method('getUID')->willReturn('intaker');
	}//end setUp()

	/**
	 * The acts under test.
	 *
	 * @return CaseIntakeActs
	 */
	private function acts(): CaseIntakeActs {
		return new CaseIntakeActs(
			refusal: $this->refusal,
			admissibility: $this->admissibility,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end acts()

	/**
	 * A refused case answers the recorded refusal.
	 *
	 * @return void
	 */
	public function testARefusedCaseAnswersTheRecord(): void {
		$this->refusal->expects($this->once())->method('refuse')->with('case-1', 'Onvolledig', 'intaker')->willReturn(['status' => 'refused']);

		$response = $this->acts()->refuseCase(caseId: 'case-1', reason: 'Onvolledig', user: $this->user);

		$this->assertSame(expected: [Http::STATUS_OK, ['status' => 'refused']], actual: [$response->getStatus(), $response->getData()]);
	}//end testARefusedCaseAnswersTheRecord()

	/**
	 * A rule that refuses the refusal answers its own status and rule.
	 *
	 * @return void
	 */
	public function testARuleRefusingTheRefusalAnswersItsStatus(): void {
		$this->refusal->method('refuse')->willThrowException(new RefusedException(rule: 'case-closed', sentence: 'The case is closed.'));

		$response = $this->acts()->refuseCase(caseId: 'case-1', reason: 'Onvolledig', user: $this->user);

		$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $response->getStatus());
		$this->assertSame(expected: 'case-closed', actual: $response->getData()['error']);
	}//end testARuleRefusingTheRefusalAnswersItsStatus()

	/**
	 * An admissibility judgement answers what was recorded; a refused one answers its rule.
	 *
	 * @return void
	 */
	public function testAdmissibilityRecordedOrRefused(): void {
		$this->admissibility->method('judge')->willReturnOnConsecutiveCalls(
			['verdict' => 'admissible'],
			$this->throwException(exception: new RefusedException(rule: 'already-judged', sentence: 'Already judged.'))
		);
		$judgement = ['verdict' => 'admissible', 'reason' => 'Compleet', 'user' => $this->user];

		$recorded = $this->acts()->recordAdmissibility(caseId: 'case-1', judgement: $judgement);
		$refused = $this->acts()->recordAdmissibility(caseId: 'case-1', judgement: $judgement);

		$this->assertSame(expected: [Http::STATUS_OK, ['verdict' => 'admissible']], actual: [$recorded->getStatus(), $recorded->getData()]);
		$this->assertSame(expected: [RefusedException::STATUS_REFUSED, 'already-judged'], actual: [$refused->getStatus(), $refused->getData()['error']]);
	}//end testAdmissibilityRecordedOrRefused()
}//end class
