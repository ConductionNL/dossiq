<?php

/**
 * Unit tests for CaseFindingFollowUpController.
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
use OCA\Dossiq\Controller\CaseFindingFollowUpController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Finding\FindingApproval;
use OCA\Dossiq\Service\Finding\FindingLetter;
use OCA\Dossiq\Service\Finding\FindingRefused;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Approving a finding and writing its letter answer with the right status.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseFindingFollowUpController::class)]
class CaseFindingFollowUpControllerTest extends TestCase {

	/** @var FindingApproval&MockObject */
	private FindingApproval $approval;

	/** @var FindingLetter&MockObject */
	private FindingLetter $letter;

	/** @var CaseAccessQuestionInterface&MockObject */
	private CaseAccessQuestionInterface $caseAccess;

	/** @var IUser&MockObject */
	private IUser $user;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->approval   = $this->createMock(originalClassName: FindingApproval::class);
		$this->letter     = $this->createMock(originalClassName: FindingLetter::class);
		$this->caseAccess = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->user       = $this->createMock(originalClassName: IUser::class);
		$this->user->method('getUID')->willReturn('joris');
		$this->user->method('getDisplayName')->willReturn('Joris Vink');
	}//end setUp()

	/**
	 * The controller for a signed-in user, or for nobody.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return CaseFindingFollowUpController
	 */
	private function controller(bool $signedIn = true): CaseFindingFollowUpController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->user : null);

		return new CaseFindingFollowUpController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			approval: $this->approval,
			letter: $this->letter,
			userSession: $session,
			caseAccess: $this->caseAccess
		);
	}//end controller()

	/**
	 * A reader of the case approves with their id and name.
	 *
	 * @return void
	 */
	public function testApproveAsksWithTheApprover(): void {
		$this->caseAccess->method('allowsRead')->willReturn(true);
		$this->approval->expects($this->once())->method('approve')
			->with('case-1', 'finding-1', ['uid' => 'joris', 'name' => 'Joris Vink'])
			->willReturn(['id' => 'finding-1', 'approvedBy' => 'joris']);

		$response = $this->controller()->approve(caseId: ' case-1 ', findingId: 'finding-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('joris', $response->getData()['approvedBy']);
	}//end testApproveAsksWithTheApprover()

	/**
	 * Nobody signed in, or no read right: 403 before anything is read.
	 *
	 * @return void
	 */
	public function testApproveWithoutReadAccessIsForbidden(): void {
		$this->caseAccess->method('allowsRead')->willReturn(false);
		$this->approval->expects($this->never())->method('approve');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->approve(caseId: 'case-1', findingId: 'finding-1')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(signedIn: false)->approve(caseId: 'case-1', findingId: 'finding-1')->getStatus());
	}//end testApproveWithoutReadAccessIsForbidden()

	/**
	 * Without the role: 403 with the reason; nothing to approve: 400; a failure: 503.
	 *
	 * @return void
	 */
	public function testApproveRefusalsAnswerWithTheirStatus(): void {
		$this->caseAccess->method('allowsRead')->willReturn(true);
		$this->approval->method('approve')->willReturnOnConsecutiveCalls(
			self::throwException(new FindingRefused('Only the person who holds the approving role on this case may approve the verdict.')),
			self::throwException(new InvalidArgumentException('This verdict is approved already.')),
			self::throwException(new RuntimeException('boom'))
		);

		$refused = $this->controller()->approve(caseId: 'case-1', findingId: 'finding-1');
		self::assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		self::assertStringContainsString('approving role', $refused->getData()['message']);
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->approve(caseId: 'case-1', findingId: 'finding-1')->getStatus());
		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller()->approve(caseId: 'case-1', findingId: 'finding-1')->getStatus());
	}//end testApproveRefusalsAnswerWithTheirStatus()

	/**
	 * A handler of the case writes the letter: 201 with the finding.
	 *
	 * @return void
	 */
	public function testLetterIsWrittenByAHandler(): void {
		$this->caseAccess->method('allowsHandle')->willReturn(true);
		$this->letter->expects($this->once())->method('write')->with('case-1', 'finding-1')->willReturn(['id' => 'finding-1', 'letter' => 'doc-9']);

		$response = $this->controller()->letter(caseId: 'case-1', findingId: 'finding-1');

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame('doc-9', $response->getData()['letter']);
	}//end testLetterIsWrittenByAHandler()

	/**
	 * No handle right: 403; a letter that is not due: 400 with the reason.
	 *
	 * @return void
	 */
	public function testLetterRefusals(): void {
		$this->caseAccess->method('allowsHandle')->willReturnOnConsecutiveCalls(false, true);
		$this->letter->method('write')->willThrowException(new InvalidArgumentException('The verdict is not approved yet.'));

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->letter(caseId: 'case-1', findingId: 'finding-1')->getStatus());
		$notDue = $this->controller()->letter(caseId: 'case-1', findingId: 'finding-1');
		self::assertSame(Http::STATUS_BAD_REQUEST, $notDue->getStatus());
		self::assertSame('The verdict is not approved yet.', $notDue->getData()['message']);
	}//end testLetterRefusals()

	/**
	 * A letter that fails for any other reason answers 503 without its message.
	 *
	 * @return void
	 */
	public function testALetterThatCannotBeMadeAnswers503(): void {
		$this->caseAccess->method('allowsHandle')->willReturn(true);
		$this->letter->method('write')->willThrowException(new \RuntimeException('docgen down'));

		$response = $this->controller()->letter(caseId: ' case-1 ', findingId: 'finding-1');

		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		self::assertSame(['message' => 'The letter could not be made. Try again later.'], $response->getData());
	}//end testALetterThatCannotBeMadeAnswers503()
}//end class
