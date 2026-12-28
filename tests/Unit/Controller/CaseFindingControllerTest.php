<?php

/**
 * Unit tests for CaseFindingController.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\CaseFindingController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\FindingRecorderInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The record-finding act: read the verdicts, record one.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseFindingController::class)]
class CaseFindingControllerTest extends TestCase {

	/** @var FindingRecorderInterface&MockObject */
	private FindingRecorderInterface $findings;

	/** @var CaseAccessQuestionInterface&MockObject */
	private CaseAccessQuestionInterface $caseAccess;

	/** @var IRequest&MockObject */
	private IRequest $request;

	/** @var IUser&MockObject */
	private IUser $user;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->findings   = $this->createMock(originalClassName: FindingRecorderInterface::class);
		$this->caseAccess = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->request    = $this->createMock(originalClassName: IRequest::class);
		$this->user       = $this->createMock(originalClassName: IUser::class);
		$this->user->method('getUID')->willReturn('jan');
	}//end setUp()

	/**
	 * The controller for a signed-in user, or for nobody.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return CaseFindingController
	 */
	private function controller(bool $signedIn = true): CaseFindingController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->user;
		}

		$session->method('getUser')->willReturn($user);

		return new CaseFindingController(
			appName: 'dossiq',
			request: $this->request,
			findings: $this->findings,
			userSession: $session,
			caseAccess: $this->caseAccess,
		);
	}//end controller()

	/**
	 * A reader gets the verdicts and the findings.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheVerdictsAndFindings(): void {
		$read = ['verdicts' => [['key' => 'upheld', 'label' => 'Upheld']], 'findings' => []];
		$this->caseAccess->method('allowsRead')->with('case-1', $this->user)->willReturn(true);
		$this->findings->expects($this->once())->method('findingsFor')->with('case-1')->willReturn($read);

		$response = $this->controller()->index(caseId: ' case-1 ');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $read, actual: $response->getData());
	}//end testAReaderGetsTheVerdictsAndFindings()

	/**
	 * A non-reader, or nobody, reads nothing.
	 *
	 * @return void
	 */
	public function testTheReadIsRefusedToANonReaderAndToNobody(): void {
		$this->caseAccess->method('allowsRead')->willReturn(false);
		$this->findings->expects($this->never())->method('findingsFor');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->index(caseId: 'case-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller(signedIn: false)->index(caseId: 'case-1')->getStatus());
	}//end testTheReadIsRefusedToANonReaderAndToNobody()

	/**
	 * A failing read answers 503.
	 *
	 * @return void
	 */
	public function testAFailingReadAnswersUnavailable(): void {
		$this->caseAccess->method('allowsRead')->willReturn(true);
		$this->findings->method('findingsFor')->willThrowException(new RuntimeException('down'));

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $this->controller()->index(caseId: 'case-1')->getStatus());
	}//end testAFailingReadAnswersUnavailable()

	/**
	 * Someone who may change the case records a finding as themselves.
	 *
	 * @return void
	 */
	public function testAWorkerRecordsAFindingAsThemselves(): void {
		$this->caseAccess->method('allowsHandle')->with('case-1', $this->user)->willReturn(true);
		$this->request->method('getParam')->willReturnMap([['verdict', '', 'upheld'], ['motivation', '', 'Too late.']]);
		$this->findings->expects($this->once())
			->method('record')
			->with('case-1', 'upheld', 'Too late.', 'jan')
			->willReturn(['id' => 'f-1', 'verdict' => 'upheld']);

		$response = $this->controller()->create(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'f-1', 'verdict' => 'upheld'], actual: $response->getData());
	}//end testAWorkerRecordsAFindingAsThemselves()

	/**
	 * Someone who may not change the case records nothing.
	 *
	 * @return void
	 */
	public function testRecordingIsRefusedToSomeoneWhoMayNotChangeTheCase(): void {
		$this->caseAccess->method('allowsHandle')->willReturn(false);
		$this->findings->expects($this->never())->method('record');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->create(caseId: 'case-1')->getStatus());
	}//end testRecordingIsRefusedToSomeoneWhoMayNotChangeTheCase()

	/**
	 * A refused verdict answers 400 with the reason; a failing register answers 503.
	 *
	 * @return void
	 */
	public function testARefusedVerdictAnswersBadRequestAndAFailingRegisterUnavailable(): void {
		$this->caseAccess->method('allowsHandle')->willReturn(true);
		$this->findings->method('record')->willReturnOnConsecutiveCalls(
			$this->throwException(exception: new InvalidArgumentException('Choose one of the verdicts this case type offers.')),
			$this->throwException(exception: new RuntimeException('down'))
		);

		$refused = $this->controller()->create(caseId: 'case-1');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refused->getStatus());
		$this->assertSame(expected: 'Choose one of the verdicts this case type offers.', actual: $refused->getData()['message']);
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $this->controller()->create(caseId: 'case-1')->getStatus());
	}//end testARefusedVerdictAnswersBadRequestAndAFailingRegisterUnavailable()
}//end class
