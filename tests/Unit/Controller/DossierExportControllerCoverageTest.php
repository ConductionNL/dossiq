<?php

/**
 * DossierExportController coverage tests.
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
 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DossierExportController;
use OCA\Dossiq\Kernel\Contracts\DossierExportPlanInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The unauthenticated and failing arms of the dossier export.
 */
#[CoversClass(\OCA\Dossiq\Controller\DossierExportController::class)]
class DossierExportControllerCoverageTest extends TestCase {

	/**
	 * The export service.
	 *
	 * @var DossierExportPlanInterface&MockObject
	 */
	private DossierExportPlanInterface $fileExport;

	/**
	 * The access question.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fileExport = $this->createMock(originalClassName: DossierExportPlanInterface::class);
		$this->guard      = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->session    = $this->createMock(originalClassName: IUserSession::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return DossierExportController
	 */
	private function controller(): DossierExportController {
		return new DossierExportController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			fileExport: $this->fileExport,
			userSession: $this->session,
			logger: $this->logger,
			caseAccessGuard: $this->guard
		);
	}//end controller()

	/**
	 * Without a user the export answers 401 and asks nothing further.
	 *
	 * @return void
	 */
	public function testUnauthenticatedCallerGets401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->guard->expects($this->never())->method('allowsRead');
		$this->fileExport->expects($this->never())->method('buildPlan');

		$response = $this->controller()->export('case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testUnauthenticatedCallerGets401()

	/**
	 * A blank case id answers 400.
	 *
	 * @return void
	 */
	public function testBlankCaseIdGets400(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->guard->expects($this->never())->method('allowsRead');

		$response = $this->controller()->export('   ');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'A case id is required'], actual: $response->getData());
	}//end testBlankCaseIdGets400()

	/**
	 * A failing plan is logged with the case and answered with a generic 500.
	 *
	 * @return void
	 */
	public function testFailingPlanIsLoggedAndAnswered500(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->guard->method('allowsRead')->willReturn(true);
		$this->fileExport->method('buildPlan')->with('case-9')->willThrowException(new RuntimeException('db gone'));
		$this->logger->expects($this->once())->method('error')->with(
			'DossierExportController: export failed',
			['caseId' => 'case-9', 'exception' => 'db gone']
		);

		$response = $this->controller()->export('case-9');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Could not build dossier export'], actual: $response->getData());
	}//end testFailingPlanIsLoggedAndAnswered500()
}//end class
