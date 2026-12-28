<?php

/**
 * PipelinqContactMomentController guard tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/specs/pipelinq-consumption/spec.md#requirement-one-seam-names-pipelinq-and-an-absent-pipelinq-is-a-different-answer-from-an-empty-one-req-plq-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PipelinqContactMomentController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\ContactMomentBridgeInterface;
use OCA\Dossiq\Kernel\Contracts\ContactMomentServiceInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A signed-out caller is refused 401 and one without handle access 403, before Pipelinq is asked.
 */
#[CoversClass(\OCA\Dossiq\Controller\PipelinqContactMomentController::class)]
class PipelinqContactMomentControllerCoverageTest extends TestCase {

	/**
	 * The Pipelinq bridge.
	 *
	 * @var ContactMomentBridgeInterface&MockObject
	 */
	private ContactMomentBridgeInterface $moments;

	/**
	 * The case guard.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $access;

	/**
	 * The controller for a signed-in user, or none.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return PipelinqContactMomentController
	 */
	private function controller(bool $signedIn): PipelinqContactMomentController {
		$this->moments = $this->createMock(originalClassName: ContactMomentBridgeInterface::class);
		$this->moments->expects($this->never())->method($this->anything());
		$this->access = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new PipelinqContactMomentController(
			request: $this->createMock(originalClassName: IRequest::class),
			moments: $this->moments,
			log: $this->createMock(originalClassName: ContactMomentServiceInterface::class),
			access: $this->access,
			userSession: $session,
			l10n: $l10n
		);
	}//end controller()

	/**
	 * Signed out, listing, logging, filing and unfiling are all refused as not signed in.
	 *
	 * @return void
	 */
	public function testASignedOutCallerIsRefused(): void {
		$controller = $this->controller(signedIn: false);

		$answers = [
			$controller->contactMoments(caseId: 'case-1'),
			$controller->fileContactMoment(caseId: 'case-1', momentId: 'm-1', targetCaseId: 'case-2'),
			$controller->unfileContactMoment(caseId: 'case-1', momentId: 'm-1'),
			$controller->logContactMoment(caseId: 'case-1'),
		];

		foreach ($answers as $answer) {
			$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $answer->getStatus());
			$this->assertSame(expected: ['error' => 'You are not signed in.'], actual: $answer->getData());
		}
	}//end testASignedOutCallerIsRefused()

	/**
	 * Without handle access a moment is not unfiled.
	 *
	 * @return void
	 */
	public function testUnfilingWithoutHandleAccessIsForbidden(): void {
		$controller = $this->controller(signedIn: true);
		$this->access->expects($this->once())->method('allowsHandle')->with('case-1')->willReturn(false);

		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $controller->unfileContactMoment(caseId: 'case-1', momentId: 'm-1')->getStatus()
		);
	}//end testUnfilingWithoutHandleAccessIsForbidden()
}//end class
