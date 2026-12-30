<?php

/**
 * Unit tests for the per-case guard on the dossier export plan.
 *
 * The plan spans every case linked through `_sourceCase`, so one unauthorised
 * call walks a whole bezwaar and beroep chain rather than a single case. The
 * endpoint is `#[NoAdminRequired]` for the right reason — caseworkers export
 * dossiers, not admins — which puts the entire refusal on `CaseAccessQuestion`,
 * and these arms are what prove it is asked before anything is read.
 *
 * The doubles use `onlyMethods`, not `addMethods`: a double that can invent a
 * method the real class lacks passes on a call production would fatal on.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DossierExportController;
use OCA\Dossiq\Service\DossierExportPlan;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests that a caller unrelated to the case gets a status and no plan.
 */
#[UsesClass(\OCA\Dossiq\Service\DossierExportPlan::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseAccessQuestion::class)]
#[CoversClass(\OCA\Dossiq\Controller\DossierExportController::class)]
class DossierExportControllerGuardTest extends TestCase {
	/**
	 * @var DossierExportPlan|MockObject
	 */
	private $fileExport;

	/**
	 * @var CaseAccessQuestion|MockObject
	 */
	private $caseAccessGuard;

	/**
	 * @var IUserSession|MockObject
	 */
	private $userSession;

	/**
	 * Set up the collaborators with an authenticated caller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fileExport = $this->getMockBuilder(DossierExportPlan::class)
			->disableOriginalConstructor()
			->onlyMethods(['buildPlan'])
			->getMock();

		$this->caseAccessGuard = $this->getMockBuilder(CaseAccessQuestion::class)
			->disableOriginalConstructor()
			->onlyMethods(['allowsRead'])
			->getMock();

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('outsider');

		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * Build the subject under test.
	 *
	 * @return DossierExportController
	 */
	private function controller(): DossierExportController {
		return new DossierExportController(
			'dossiq',
			$this->createMock(IRequest::class),
			$this->fileExport,
			$this->userSession,
			$this->createMock(LoggerInterface::class),
			$this->caseAccessGuard
		);
	}//end controller()

	/**
	 * A caller with no read access to the case is refused with 403, and the
	 * plan is never built — the refusal precedes every read.
	 *
	 * @return void
	 */
	public function testCallerWithoutCaseAccessIsRefusedBeforeThePlanIsBuilt(): void {
		$this->caseAccessGuard->method('allowsRead')->willReturn(false);
		$this->fileExport->expects($this->never())->method('buildPlan');

		$response = $this->controller()->export('someone-elses-case');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Not authorized'], $response->getData());
	}//end testCallerWithoutCaseAccessIsRefusedBeforeThePlanIsBuilt()

	/**
	 * A caller who may read the case still gets the plan. Without this arm a
	 * guard that refused unconditionally would satisfy the arm above.
	 *
	 * @return void
	 */
	public function testCallerWithCaseAccessStillGetsThePlan(): void {
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);
		$this->fileExport->expects($this->once())
			->method('buildPlan')
			->willReturn(['documents' => []]);

		$response = $this->controller()->export('my-own-case');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['documents' => []], $response->getData());
	}//end testCallerWithCaseAccessStillGetsThePlan()

	/**
	 * A blank case id is a bad request rather than a guard call on nothing.
	 *
	 * @return void
	 */
	public function testABlankCaseIdIsRefusedBeforeTheGuardIsAsked(): void {
		$this->caseAccessGuard->expects($this->never())->method('allowsRead');

		$response = $this->controller()->export('   ');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testABlankCaseIdIsRefusedBeforeTheGuardIsAsked()
}//end class
