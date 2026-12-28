<?php

/**
 * CaseDocumentsController::listDossier() Wire-Contract Tests
 *
 * Contract coverage (gate-25) for the one dossier endpoint left without
 * executed proof of its wire behaviour: `listDossier()`, the case dossier
 * listing. It is `@NoAdminRequired` and returns document metadata whose
 * visibility depends on the caller's clearance
 * (`vertrouwelijkheidaanduiding`), enforced server-side by OpenRegister on the
 * caller's own read of the dossier, from the classification the
 * informatieobject schema declares (ADR-005 Rule 3). These tests pin:
 *
 *  - an anonymous caller is refused 401 and the dossier is never fetched;
 *  - an unavailable dossier store is a 503 carrying the store's own message,
 *    not an empty 200 a client would render as "this case has no documents";
 *  - the list that gets GROUPED and returned is the dossier exactly as the
 *    caller's read answered it, with nothing re-added;
 *  - a dossier with no `informatieobjecten` key is grouped as an empty list
 *    rather than throwing on the missing key.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Service\CaseDocuments\BulkDocumentActions;
use OCA\Dossiq\Service\CaseDocuments\DocumentApprovalClearance;

/**
 * Wire-contract tests for CaseDocumentsController::listDossier().
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseDocumentsController::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\BulkDocumentActions::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentWriteGate::class)]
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
		$this->fileService->expects($this->never())->method('groupByType');

		$response = $this->controller->listDossier(caseId: 'case-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'OpenRegister register not configured'], $response->getData());
	}//end testListDossierAnswers503WhenTheDossierStoreIsUnavailable()

	/**
	 * The list that is grouped and returned is the dossier as the caller's read
	 * answered it: OpenRegister already left out what the caller may not see,
	 * and nothing is re-added on the way to the response.
	 *
	 * @return void
	 */
	public function testListDossierGroupsTheDossierTheCallerRead(): void {
		$this->signIn(uid: 'handler-1');

		$public = ['id' => 'doc-1', 'vertrouwelijkheidaanduiding' => 'openbaar'];
		$this->fileService->method('getDossierForCase')->willReturn(
			['informatieobjecten' => [$public]]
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
		$this->assertSame([[...$public, 'canChangeAccess' => false]], $grouped);
		$this->assertSame(['overig' => [[...$public, 'canChangeAccess' => false]]], $response->getData());
	}//end testListDossierGroupsTheDossierTheCallerRead()

	/**
	 * A dossier without an `informatieobjecten` key is grouped as an empty
	 * list — the endpoint must not throw on a case that has no documents yet.
	 *
	 * @return void
	 */
	public function testListDossierOffersAnEmptyListWhenTheDossierHasNoDocuments(): void {
		$this->signIn();
		$this->fileService->method('getDossierForCase')->willReturn(['zaak' => 'case-1']);

		$grouped = null;
		$this->fileService->method('groupByType')->willReturnCallback(
			static function (array $documents) use (&$grouped): array {
				$grouped = $documents;
				return [];
			}
		);

		$response = $this->controller->listDossier(caseId: 'case-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $grouped);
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
