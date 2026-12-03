<?php

/**
 * CaseDocumentsController::listDossier() Wire-Contract Tests
 *
 * Contract coverage (gate-25) for the one dossier endpoint left without
 * executed proof of its wire behaviour: `listDossier()`, the case dossier
 * listing. It is `@NoAdminRequired` and returns document metadata whose
 * visibility depends on the caller's clearance
 * (`vertrouwelijkheidaanduiding`), enforced server-side by
 * `InformatieobjectReader::filterForUser()` (ADR-005 Rule 3). These tests pin:
 *
 *  - an anonymous caller is refused 401 and the dossier is never fetched;
 *  - an unavailable dossier store is a 503 carrying the store's own message,
 *    not an empty 200 a client would render as "this case has no documents";
 *  - the clearance filter is applied for the SESSION user, and — the assertion
 *    that matters — the list that gets GROUPED and returned is the FILTERED
 *    one. Grouping the raw list instead would put every confidential document
 *    back on the wire while the filter still ran and still reported success:
 *    the filter would be executed, correct, and bypassed. Only comparing what
 *    goes INTO `groupByType()` against what came OUT of the filter can see that;
 *  - a dossier with no `informatieobjecten` key still reaches the filter with an
 *    empty list rather than throwing on the missing key.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseDocumentsController;
use OCA\Dossiq\Service\CaseDocuments\DocumentCaseWriteGuard;
use OCA\Dossiq\Service\CaseDocuments\DocumentWriteGate;
use OCA\Dossiq\Service\CaseDocuments\DossierUploadHandler;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectReader;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Service\CaseDocuments\BulkDocumentActions;
use OCA\Dossiq\Service\CaseDocuments\DocumentApprovalClearance;

/**
 * Wire-contract tests for CaseDocumentsController::listDossier().
 *
 * @covers \OCA\Dossiq\Controller\CaseDocumentsController
 * @uses \OCA\Dossiq\Service\CaseDocuments\BulkDocumentActions
 * @uses \OCA\Dossiq\Service\CaseDocuments\DocumentWriteGate
 */
class CaseDocumentsListContractTest extends TestCase {

	/**
	 * The IRequest mock handed to the controller.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The dossier orchestrator mock.
	 *
	 * @var CaseDocumentsService|MockObject
	 */
	private CaseDocumentsService $fileService;

	/**
	 * The clearance-gated document reader mock.
	 *
	 * @var InformatieobjectReader|MockObject
	 */
	private InformatieobjectReader $reader;

	/**
	 * The upload handler mock (unused by `listDossier()`, required to construct).
	 *
	 * @var DossierUploadHandler|MockObject
	 */
	private DossierUploadHandler $uploadHandler;

	/**
	 * The user session mock.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The approval-clearance mock (required to construct since #3004).
	 *
	 * @var DocumentApprovalClearance|MockObject
	 */
	private DocumentApprovalClearance $approvals;

	/**
	 * The controller under test.
	 *
	 * @var CaseDocumentsController
	 */
	private CaseDocumentsController $controller;

	/**
	 * Build the controller with all collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->fileService = $this->createMock(CaseDocumentsService::class);
		$this->reader = $this->createMock(InformatieobjectReader::class);
		$this->reader->method('withScanVerdicts')->willReturnArgument(0);
		$this->reader->method('withReviewVerdicts')->willReturnArgument(1);
		$this->reader->method('withAccessExceptionNames')->willReturnArgument(0);
		$this->uploadHandler = $this->createMock(DossierUploadHandler::class);
		$this->userSession = $this->createMock(IUserSession::class);

		// The seventh collaborator arrived with the approval chain on a
		// document (#3004). It is mocked rather than left out because every
		// test in this file builds the controller in setUp(), so one missing
		// argument reads as the whole contract being unreachable.
		$this->approvals = $this->createMock(DocumentApprovalClearance::class);

		$this->controller = new CaseDocumentsController(
			appName: 'dossiq',
			request: $this->request,
			fileService: $this->fileService,
			reader: $this->reader,
			uploadHandler: $this->uploadHandler,
			userSession: $this->userSession,
			approvals: $this->approvals,
			// A REAL bulk actions object over the SAME reader and dossier
			// service the assertions read through. Only the wiring line moved
			// when one act over many documents was split out.
			writes: new DocumentWriteGate(
				caseWrites: $this->caseWrites(),
				bulk: new BulkDocumentActions(
					reader: $this->reader,
					fileService: $this->fileService,
				),
			),
		);
	}//end setUp()

	/**
	 * A case write guard that marks every row as not changeable.
	 *
	 * @return DocumentCaseWriteGuard
	 */
	private function caseWrites(): DocumentCaseWriteGuard {
		$guard = $this->createMock(DocumentCaseWriteGuard::class);
		$guard->method('withChangeRight')->willReturnCallback(
			static fn ($user, array $documents): array => array_map(
				static fn (array $row): array => [...$row, 'canChangeAccess' => false],
				$documents
			)
		);

		return $guard;
	}//end caseWrites()

	/**
	 * Put an authenticated user in the session.
	 *
	 * @param string $uid The user id the session reports.
	 *
	 * @return IUser|MockObject The signed-in user.
	 */
	private function signIn(string $uid = 'handler-1'): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

		return $user;
	}//end signIn()

	/**
	 * An anonymous caller is refused 401 and the dossier is never fetched.
	 *
	 * @return void
	 */
	public function testListDossierRefusesAnAnonymousCallerWithoutFetchingTheDossier(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->fileService->expects($this->never())->method('getDossierForCase');
		$this->reader->expects($this->never())->method('filterForUser');

		$response = $this->controller->listDossier(caseId: 'case-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testListDossierRefusesAnAnonymousCallerWithoutFetchingTheDossier()

	/**
	 * An unavailable dossier store is a 503 carrying the store's own message —
	 * never an empty 200 that a client renders as "no documents on this case".
	 *
	 * @return void
	 */
	public function testListDossierAnswers503WhenTheDossierStoreIsUnavailable(): void {
		$this->signIn();
		$this->fileService->method('getDossierForCase')
			->willThrowException(new \RuntimeException('OpenRegister register not configured'));
		$this->reader->expects($this->never())->method('filterForUser');
		$this->fileService->expects($this->never())->method('groupByType');

		$response = $this->controller->listDossier(caseId: 'case-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'OpenRegister register not configured'], $response->getData());
	}//end testListDossierAnswers503WhenTheDossierStoreIsUnavailable()

	/**
	 * The clearance filter runs for the session user, and the list that is
	 * grouped and returned is the FILTERED one — a confidential document the
	 * reader removed must not reappear in the response because the grouping was
	 * fed the raw dossier.
	 *
	 * @return void
	 */
	public function testListDossierGroupsTheClearanceFilteredListAndNotTheRawDossier(): void {
		$this->signIn(uid: 'handler-1');

		$public = ['id' => 'doc-1', 'vertrouwelijkheidaanduiding' => 'openbaar'];
		$secret = ['id' => 'doc-2', 'vertrouwelijkheidaanduiding' => 'zeer_geheim'];
		$this->fileService->method('getDossierForCase')->willReturn(
			['informatieobjecten' => [$public, $secret]]
		);

		$filterSeen = [];
		$this->reader->expects($this->once())
			->method('filterForUser')
			->willReturnCallback(
				static function (IUser $user, array $informatieobjecten) use (&$filterSeen, $public): array {
					$filterSeen = ['uid' => $user->getUID(), 'offered' => $informatieobjecten];
					return [$public];
				}
			);

		$grouped = [];
		$this->fileService->expects($this->once())
			->method('groupByType')
			->willReturnCallback(
				static function (array $documents) use (&$grouped): array {
					$grouped = $documents;
					return ['overig' => $documents];
				}
			);

		$response = $this->controller->listDossier(caseId: 'case-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['uid' => 'handler-1', 'offered' => [$public, $secret]],
			$filterSeen,
			'the whole dossier must be offered to the clearance filter for the session user'
		);
		$this->assertSame(
			[[...$public, 'canChangeAccess' => false]],
			$grouped,
			'grouping must consume the FILTERED list — the removed document must not be regrouped'
		);
		$this->assertSame(['overig' => [[...$public, 'canChangeAccess' => false]]], $response->getData());
	}//end testListDossierGroupsTheClearanceFilteredListAndNotTheRawDossier()

	/**
	 * A dossier without an `informatieobjecten` key still reaches the filter,
	 * with an empty list — the endpoint must not throw on a case that has no
	 * documents yet.
	 *
	 * @return void
	 */
	public function testListDossierOffersAnEmptyListWhenTheDossierHasNoDocuments(): void {
		$this->signIn();
		$this->fileService->method('getDossierForCase')->willReturn(['zaak' => 'case-1']);

		$offered = null;
		$this->reader->expects($this->once())
			->method('filterForUser')
			->willReturnCallback(
				static function (IUser $user, array $informatieobjecten) use (&$offered): array {
					$offered = $informatieobjecten;
					return [];
				}
			);
		$this->fileService->method('groupByType')->willReturn([]);

		$response = $this->controller->listDossier(caseId: 'case-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $offered);
		$this->assertSame([], $response->getData());
	}//end testListDossierOffersAnEmptyListWhenTheDossierHasNoDocuments()

	/**
	 * The listing hands its rows, scan verdicts on, to the reader for the
	 * case's review verdicts, and groups what comes back.
	 *
	 * @return void
	 */
	public function testListDossierPutsEachDocumentsReviewVerdictOnItsRow(): void {
		$this->signIn();
		$this->fileService->method('getDossierForCase')->willReturn(value: ['informatieobjecten' => [['id' => 'doc-1'], ['id' => 'doc-2']]]);
		$grouped = [];
		$this->fileService->method('groupByType')->willReturnCallback(
			callback: static function (array $documents) use (&$grouped): array {
				$grouped = $documents;
				return ['overig' => $documents];
			}
		);
		$reader = $this->createMock(originalClassName: InformatieobjectReader::class);
		$reader->method('filterForUser')->willReturnArgument(argumentIndex: 1);
		$reader->method('withScanVerdicts')->willReturnArgument(argumentIndex: 0);
		$reader->method('withAccessExceptionNames')->willReturnArgument(argumentIndex: 0);
		$reader->expects($this->once())->method('withReviewVerdicts')
			->with('case-1', [['id' => 'doc-1'], ['id' => 'doc-2']])
			->willReturn(value: [['id' => 'doc-1', 'reviewVerdict' => 'deels_openbaar'], ['id' => 'doc-2']]);

		$controller = new CaseDocumentsController(
			appName: 'dossiq',
			request: $this->request,
			fileService: $this->fileService,
			reader: $reader,
			uploadHandler: $this->uploadHandler,
			userSession: $this->userSession,
			approvals: $this->approvals,
			writes: new DocumentWriteGate(
				caseWrites: $this->caseWrites(),
				bulk: new BulkDocumentActions(reader: $reader, fileService: $this->fileService),
			),
		);
		$controller->listDossier(caseId: 'case-1');

		$this->assertSame(
			expected: [
				['id' => 'doc-1', 'reviewVerdict' => 'deels_openbaar', 'canChangeAccess' => false],
				['id' => 'doc-2', 'canChangeAccess' => false],
			],
			actual: $grouped
		);
	}//end testListDossierPutsEachDocumentsReviewVerdictOnItsRow()
}//end class
