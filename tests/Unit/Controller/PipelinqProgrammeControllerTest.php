<?php

/**
 * PipelinqProgrammeController Unit Tests.
 *
 * Pins the 401 for a caller without a session on every endpoint, the 400 for
 * a link that names no programme, and the answer to a link pipelinq accepts.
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
 * @spec openspec/specs/pipelinq-consumption/spec.md#requirement-a-case-hangs-under-a-programme-by-reference-and-the-progress-figure-names-its-mode-req-plq-08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PipelinqProgrammeController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\ProgrammeConsumerInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PipelinqProgrammeController.
 */
#[CoversClass(\OCA\Dossiq\Controller\PipelinqProgrammeController::class)]
class PipelinqProgrammeControllerTest extends TestCase {

	/**
	 * The programme consumer.
	 *
	 * @var ProgrammeConsumerInterface&MockObject
	 */
	private ProgrammeConsumerInterface $programmes;

	/**
	 * Per-case access.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $access;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->programmes = $this->createMock(ProgrammeConsumerInterface::class);
		$this->access     = $this->createMock(CaseAccessQuestionInterface::class);
	}//end setUp()

	/**
	 * The controller, with or without a signed-in caller.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return PipelinqProgrammeController
	 */
	private function controller(bool $signedIn): PipelinqProgrammeController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);

		return new PipelinqProgrammeController('dossiq', $this->createMock(IRequest::class), $this->programmes, $this->access, $session, $l10n);
	}//end controller()

	/**
	 * Every endpoint answers 401 without a session, and asks nobody.
	 *
	 * @return void
	 */
	public function testEveryEndpointNeedsASession(): void {
		$this->access->expects($this->never())->method($this->anything());
		$this->programmes->expects($this->never())->method($this->anything());
		$controller = $this->controller(signedIn: false);

		foreach ([$controller->programme('case-1'), $controller->linkProgramme('case-1', 'prog-1'), $controller->programmeOptions()] as $response) {
			$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
			$this->assertSame(['error' => 'T:You are not signed in.'], $response->getData());
		}
	}//end testEveryEndpointNeedsASession()

	/**
	 * A link that names no programme is a 400, before anything else is asked.
	 *
	 * @return void
	 */
	public function testALinkWithoutAProgrammeIsABadRequest(): void {
		$this->programmes->expects($this->never())->method('linkCase');

		$response = $this->controller(signedIn: false)->linkProgramme('case-1', '  ');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'T:Choose a programme.'], $response->getData());
	}//end testALinkWithoutAProgrammeIsABadRequest()

	/**
	 * A link pipelinq accepts answers linked.
	 *
	 * @return void
	 */
	public function testAnAcceptedLinkAnswersLinked(): void {
		$this->access->method('allowsHandle')->willReturn(true);
		$this->programmes->expects($this->once())->method('linkCase')->with('prog-1', 'case-1', 'Bouwvergunning')
			->willReturn(['linked' => true, 'reason' => '']);

		$response = $this->controller(signedIn: true)->linkProgramme('case-1', 'prog-1', 'Bouwvergunning');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['linked' => true], $response->getData());
	}//end testAnAcceptedLinkAnswersLinked()
}//end class
