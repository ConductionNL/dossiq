<?php

/**
 * CaseDocumentsController Wire-Contract Tests
 *
 * Contract coverage (gate-25) for the three CaseDocumentsController endpoints
 * that had no automated proof of their wire behaviour.
 *
 * Every informatieobject in the dossier carries a `vertrouwelijkheidaanduiding`
 * and the clearance gate for it is `InformatieobjectReader::guardReadable()`,
 * which answers a ready-made refusal Response or null. Three properties of the
 * way these endpoints use it are pinned, and each one fails silently:
 *
 *  - `linkExisting()` / `unlinkDocument()` return the reader's OWN response
 *    untouched — the controller must not downgrade a 403 into its own generic
 *    error, and must not run the mutation afterwards;
 *  - `bulkUpdateMetadata()` gates PER ID inside the loop. A document the caller
 *    may not read is reported as a per-id failure and is NOT written, while the
 *    rest of the batch still proceeds — a bulk route that gated only the first
 *    id, or aborted the whole batch, would both look correct from the outside;
 *  - a dossier backend that is not wired up answers 503, distinct from the 403
 *    above, so a client can tell "not allowed" from "store unavailable".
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
use OCA\Dossiq\Service\CaseDocuments\DossierUploadHandler;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectReader;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Service\CaseDocuments\BulkDocumentActions;
use OCA\Dossiq\Service\CaseDocuments\DocumentApprovalClearance;
use OCA\Dossiq\Service\CaseDocuments\DocumentCaseWriteGuard;
use OCA\Dossiq\Service\CaseDocuments\DocumentWriteGate;
use OCA\Dossiq\Service\CaseDocuments\DocumentCaseIds;

/**
 * Wire-contract tests for CaseDocumentsController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseDocumentsController::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\BulkDocumentActions::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentWriteGate::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentCaseWriteGuard::class)]
class CaseDocumentsControllerContractTest extends TestCase {

	/**
	 * The IRequest mock handed to the controller.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The dossier orchestrator.
	 *
	 * @var CaseDocumentsService|MockObject
	 */
	private CaseDocumentsService $fileService;

	/**
	 * The clearance-gated document reader.
	 *
	 * @var InformatieobjectReader|MockObject
	 */
	private InformatieobjectReader $reader;

	/**
	 * The upload decoding/screening collaborator (untouched by these routes).
	 *
	 * @var DossierUploadHandler|MockObject
	 */
	private DossierUploadHandler $uploadHandler;

	/**
	 * The user session.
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
	 * The cases each document belongs to, by document id.
	 *
	 * @var array<string, list<string>>
	 */
	private array $casesOf = [];

	/**
	 * The cases the caller may not change.
	 *
	 * @var list<string>
	 */
	private array $lockedCases = [];

	/**
	 * Whether the signed-in caller may add to the case the route names.
	 *
	 * @var bool
	 */
	private bool $mayAddToCase = true;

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
		$this->uploadHandler = $this->createMock(DossierUploadHandler::class);
		$store = $this->createMock(originalClassName: DocumentCaseIds::class);
		$store->method('caseIdsOf')->willReturnCallback(callback: fn (string $recordId): array => $this->casesOf[$recordId] ?? []);
		$this->uploadHandler->method('hasCaseUploadAccess')->willReturnCallback(
			callback: fn (IUser $user, string $caseId): bool => $this->mayAddToCase && in_array($caseId, $this->lockedCases, true) === false
		);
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
				caseWrites: new DocumentCaseWriteGuard(caseIds: $store, uploads: $this->uploadHandler),
				bulk: new BulkDocumentActions(
					reader: $this->reader,
					fileService: $this->fileService,
				),
			),
		);
	}//end setUp()

	/**
	 * Put a user in the session.
	 *
	 * @param string $uid The uid the session user reports.
	 *
	 * @return IUser|MockObject The session user.
	 */
	private function signIn(string $uid = 'handler'): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		// An unstubbed mock answers null where the server's IUser declares no return type.
		$user->method('getDisplayName')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

		return $user;
	}//end signIn()

	/**
	 * Make `getParam()` behave like the real request.
	 *
	 * @param array<string, mixed> $overrides Parameter values to serve.
	 *
	 * @return void
	 */
	private function withRequestParams(array $overrides): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($overrides): mixed {
				return ($overrides[$key] ?? $default);
			}
		);
	}//end withRequestParams()

	/**
	 * All three endpoints refuse an anonymous caller with 401 and neither read
	 * nor write a single informatieobject.
	 *
	 * @return void
	 */
	public function testAllThreeEndpointsRefuseAnAnonymousCallerWith401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->reader->expects($this->never())->method('guardReadable');
		$this->fileService->expects($this->never())->method('linkExistingInformatieobject');
		$this->fileService->expects($this->never())->method('unlinkInformatieobject');
		$this->fileService->expects($this->never())->method('updateMetadata');

		$responses = [
			'linkExisting' => $this->controller->linkExisting(caseId: 'case-1', infoObjectId: 'io-1'),
			'unlinkDocument' => $this->controller->unlinkDocument(caseId: 'case-1', infoObjectId: 'io-1'),
			'bulkUpdateMetadata' => $this->controller->bulkUpdateMetadata(),
		];

		foreach ($responses as $endpoint => $response) {
			$this->assertSame(
				Http::STATUS_UNAUTHORIZED,
				$response->getStatus(),
				$endpoint . ' must refuse an anonymous caller'
			);
			$this->assertSame(['error' => 'Not authenticated'], $response->getData());
		}
	}//end testAllThreeEndpointsRefuseAnAnonymousCallerWith401()

	/**
	 * linkExisting hands the clearance gate the document the route names, and
	 * returns the gate's OWN refusal untouched without linking anything.
	 *
	 * @return void
	 */
	/**
	 * An upload where every file failed does not answer 201.
	 *
	 * The per-file result list is the right shape when one of five fails. But
	 * answering 201 Created when NOTHING was created makes the failure
	 * invisible: the browser reads the status, sees success, and shows nothing
	 * at all. That is exactly how a total upload failure sat on `development`
	 * looking like a working feature, with the reason unread inside the body
	 * of a 201.
	 *
	 * @return void
	 */
	public function testAnUploadWhereEveryFileFailedDoesNotAnswer201(): void {
		$this->signIn();
		$this->withRequestParams(['metadata' => '{}']);
		$this->request->method('getUploadedFile')->willReturn(['name' => 'a.pdf']);
		$this->uploadHandler->method('hasCaseUploadAccess')->willReturn(true);
		$this->uploadHandler->method('decodeMetadata')->willReturn([]);
		$this->uploadHandler->method('normaliseUploadedFiles')->willReturn([['name' => 'a.pdf']]);
		$this->uploadHandler->method('uploadOne')->willReturn(
			['name' => 'a.pdf', 'success' => false, 'error' => 'the schema refused it']
		);

		$response = $this->controller->uploadDocument('case-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(
			'the schema refused it',
			$response->getData()['results'][0]['error'],
			'the reason still travels, it is the STATUS that was lying'
		);
	}//end testAnUploadWhereEveryFileFailedDoesNotAnswer201()

	/**
	 * A partial success is still 201, and still says which file failed.
	 *
	 * The control. Something WAS created, so the status is right and the list
	 * carries the rest. Turning every partial upload into an error would be
	 * the opposite defect.
	 *
	 * @return void
	 */
	public function testAPartialUploadIsStill201(): void {
		$this->signIn();
		$this->withRequestParams(['metadata' => '{}']);
		$this->request->method('getUploadedFile')->willReturn([['name' => 'a.pdf'], ['name' => 'b.pdf']]);
		$this->uploadHandler->method('hasCaseUploadAccess')->willReturn(true);
		$this->uploadHandler->method('decodeMetadata')->willReturn([]);
		$this->uploadHandler->method('normaliseUploadedFiles')->willReturn(
			[['name' => 'a.pdf'], ['name' => 'b.pdf']]
		);
		$this->uploadHandler->method('uploadOne')->willReturnOnConsecutiveCalls(
			['name' => 'a.pdf', 'success' => true, 'informatieobject' => ['id' => 'inf-1']],
			['name' => 'b.pdf', 'success' => false, 'error' => 'nope'],
		);

		$response = $this->controller->uploadDocument('case-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertCount(2, $response->getData()['results']);
	}//end testAPartialUploadIsStill201()

	public function testLinkExistingReturnsTheClearanceRefusalAndLinksNothing(): void {
		$user = $this->signIn();
		$refusal = new JSONResponse(data: ['error' => 'Insufficient clearance'], statusCode: Http::STATUS_FORBIDDEN);

		$this->reader->expects($this->once())
			->method('guardReadable')
			->with('io-confidential')
			->willReturn($refusal);
		$this->fileService->expects($this->never())->method('linkExistingInformatieobject');

		$response = $this->controller->linkExisting(caseId: 'case-1', infoObjectId: 'io-confidential');

		$this->assertSame($refusal, $response, 'the reader\'s own refusal must be returned verbatim');
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testLinkExistingReturnsTheClearanceRefusalAndLinksNothing()

	/**
	 * A cleared link answers 201 Created — a join is created, so 200 would
	 * misreport it — and carries the join result.
	 *
	 * @return void
	 */
	public function testLinkExistingAnswers201WithTheJoinForAClearedCaller(): void {
		$this->signIn();
		$this->reader->method('guardReadable')->willReturn(null);

		$this->fileService->expects($this->once())
			->method('linkExistingInformatieobject')
			->with('case-1', 'io-1')
			->willReturn(['id' => 'zio-3', 'zaak' => 'case-1']);

		$response = $this->controller->linkExisting(caseId: 'case-1', infoObjectId: 'io-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['id' => 'zio-3', 'zaak' => 'case-1'], $response->getData());
	}//end testLinkExistingAnswers201WithTheJoinForAClearedCaller()

	/**
	 * An unwired dossier store answers 503 — distinct from the 403 above, so a
	 * client can tell a permission problem from an outage.
	 *
	 * @return void
	 */
	public function testLinkExistingAnswers503WhenTheDossierStoreIsUnavailable(): void {
		$this->signIn();
		$this->reader->method('guardReadable')->willReturn(null);
		$this->fileService->method('linkExistingInformatieobject')
			->willThrowException(new \RuntimeException('OpenRegister is not available'));

		$response = $this->controller->linkExisting(caseId: 'case-1', infoObjectId: 'io-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'OpenRegister is not available'], $response->getData());
	}//end testLinkExistingAnswers503WhenTheDossierStoreIsUnavailable()

	/**
	 * unlinkDocument takes the same clearance gate before mutating, and returns
	 * the gate's refusal without unlinking.
	 *
	 * @return void
	 */
	public function testUnlinkDocumentReturnsTheClearanceRefusalAndUnlinksNothing(): void {
		$user = $this->signIn();
		$refusal = new JSONResponse(data: ['error' => 'Insufficient clearance'], statusCode: Http::STATUS_FORBIDDEN);

		$this->reader->expects($this->once())
			->method('guardReadable')
			->with('io-confidential')
			->willReturn($refusal);
		$this->fileService->expects($this->never())->method('unlinkInformatieobject');

		$response = $this->controller->unlinkDocument(caseId: 'case-1', infoObjectId: 'io-confidential');

		$this->assertSame($refusal, $response);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testUnlinkDocumentReturnsTheClearanceRefusalAndUnlinksNothing()

	/**
	 * A cleared unlink reports whether a join was actually removed under
	 * `unlinked` — the endpoint detaches the document from the case, it does
	 * not delete it, so the boolean is the whole result.
	 *
	 * @return void
	 */
	public function testUnlinkDocumentReportsWhetherAJoinWasRemoved(): void {
		$this->signIn();
		$this->reader->method('guardReadable')->willReturn(null);

		$this->fileService->expects($this->once())
			->method('unlinkInformatieobject')
			->with('case-1', 'io-1')
			->willReturn(true);

		$response = $this->controller->unlinkDocument(caseId: 'case-1', infoObjectId: 'io-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['unlinked' => true], $response->getData());
	}//end testUnlinkDocumentReportsWhetherAJoinWasRemoved()

	/**
	 * The bulk route gates EVERY id, not just the first: the document the
	 * caller may not read is reported as a per-id failure and never written,
	 * while the readable ones are still updated with the posted metadata.
	 *
	 * @return void
	 */
	public function testBulkUpdateMetadataGatesEveryIdAndStillProcessesTheRest(): void {
		$this->signIn();
		$this->withRequestParams(
			[
				'ids' => ['io-secret', 'io-ok'],
				'metadata' => ['vertrouwelijkheidaanduiding' => 'openbaar'],
			]
		);

		$this->reader->method('guardReadable')->willReturnCallback(
			static function (string $infoObjectId): ?JSONResponse {
				if ($infoObjectId === 'io-secret') {
					return new JSONResponse(data: ['error' => 'denied'], statusCode: Http::STATUS_FORBIDDEN);
				}

				return null;
			}
		);

		$this->fileService->expects($this->once())
			->method('updateMetadata')
			->with('io-ok', ['vertrouwelijkheidaanduiding' => 'openbaar'])
			->willReturn(['id' => 'io-ok']);

		$response = $this->controller->bulkUpdateMetadata();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'results' => [
					['id' => 'io-secret', 'success' => false, 'error' => 'Insufficient clearance'],
					['id' => 'io-ok', 'success' => true],
				],
			],
			$response->getData()
		);
	}//end testBulkUpdateMetadataGatesEveryIdAndStillProcessesTheRest()

	/**
	 * A backend failure on one id is reported against THAT id and does not
	 * abort the batch — the remaining ids are still attempted.
	 *
	 * @return void
	 */
	public function testBulkUpdateMetadataReportsAPerIdFailureWithoutAbortingTheBatch(): void {
		$this->signIn();
		$this->withRequestParams(['ids' => ['io-1', 'io-2'], 'metadata' => ['title' => 'Nieuw']]);
		$this->reader->method('guardReadable')->willReturn(null);

		$this->fileService->method('updateMetadata')->willReturnCallback(
			static function (string $infoObjectId, array $metadata): array {
				if ($infoObjectId === 'io-1') {
					throw new \RuntimeException('Store unavailable');
				}

				return ['id' => $infoObjectId];
			}
		);

		$response = $this->controller->bulkUpdateMetadata();

		$this->assertSame(
			[
				'results' => [
					['id' => 'io-1', 'success' => false, 'error' => 'Store unavailable'],
					['id' => 'io-2', 'success' => true],
				],
			],
			$response->getData()
		);
	}//end testBulkUpdateMetadataReportsAPerIdFailureWithoutAbortingTheBatch()
	/**
	 * A document the caller may not read is left out of the markers.
	 *
	 * Contract coverage for `case_documents#approvalMarkers` (gate-25). The
	 * endpoint takes a COMMA-SEPARATED `ids` parameter and answers a map keyed
	 * by id, and the two ways a document can be absent from that map are
	 * different facts: the caller may not read it, or it is not routed for
	 * approval at all. Both must be silent OMISSIONS, because a marker that
	 * appeared with `routed: false` would confirm the id exists.
	 *
	 * @return void
	 */
	public function testApprovalMarkersOmitsADocumentTheCallerMayNotRead(): void {
		$this->signIn();
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($key === 'ids' ? 'doc-a,doc-b' : $default)
		);

		$this->reader->method('guardReadable')->willReturnCallback(
			static fn (string $infoObjectId) => (
				$infoObjectId === 'doc-b' ? new JSONResponse([], Http::STATUS_FORBIDDEN) : null
			)
		);
		$this->approvals->method('forDocument')->willReturn(
			['routed' => true, 'cleared' => false, 'waitingOn' => ['teamleider']]
		);
		$this->approvals->method('describe')->willReturn('Waiting on the teamleider.');

		$markers = $this->controller->approvalMarkers()->getData()['markers'];

		self::assertArrayHasKey('doc-a', $markers);
		// OMITTED, not present with routed:false. A refused document that
		// still appeared in the map would confirm that id exists.
		self::assertArrayNotHasKey('doc-b', $markers);
	}//end testApprovalMarkersOmitsADocumentTheCallerMayNotRead()

	/**
	 * A document nobody routed for approval carries no marker.
	 *
	 * @return void
	 */
	public function testApprovalMarkersOmitsADocumentThatWasNeverRouted(): void {
		$this->signIn();
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($key === 'ids' ? 'doc-a' : $default)
		);

		$this->reader->method('guardReadable')->willReturn(null);
		$this->approvals->method('forDocument')->willReturn(['routed' => false]);

		self::assertSame([], $this->controller->approvalMarkers()->getData()['markers']);
	}//end testApprovalMarkersOmitsADocumentThatWasNeverRouted()

	/**
	 * A routed document carries its clearance, who it waits on and why.
	 *
	 * @return void
	 */
	public function testApprovalMarkersCarriesTheClearanceAndItsSentence(): void {
		$this->signIn();
		$this->request->method('getParam')->willReturnCallback(
			// SPACES AROUND THE COMMA are trimmed. A client that pretty-prints
			// its id list must not silently get an empty map.
			static fn (string $key, $default = null) => ($key === 'ids' ? 'doc-a , doc-c' : $default)
		);

		$this->reader->method('guardReadable')->willReturn(null);
		$this->approvals->method('forDocument')->willReturn(
			['routed' => true, 'cleared' => true, 'waitingOn' => []]
		);
		$this->approvals->method('describe')->willReturn('Approved by the teamleider on 3 March.');

		$markers = $this->controller->approvalMarkers()->getData()['markers'];

		self::assertSame(['doc-a', 'doc-c'], array_keys($markers));
		self::assertTrue($markers['doc-a']['routed']);
		self::assertTrue($markers['doc-a']['cleared']);
		self::assertSame('Approved by the teamleider on 3 March.', $markers['doc-a']['reason']);
	}//end testApprovalMarkersCarriesTheClearanceAndItsSentence()

	/**
	 * An anonymous caller is refused before any document is looked at.
	 *
	 * @return void
	 */
	public function testApprovalMarkersRefusesAnAnonymousCaller(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->reader->expects(self::never())->method('guardReadable');

		self::assertSame(
			Http::STATUS_UNAUTHORIZED,
			$this->controller->approvalMarkers()->getStatus()
		);
	}//end testApprovalMarkersRefusesAnAnonymousCaller()

	/**
	 * SECURITY: linking a document into a case the caller may not add to is
	 * refused before the document is read or anything is linked.
	 *
	 * @return void
	 */
	public function testLinkExistingRefusesACaseTheCallerMayNotAddToBeforeReadingOrLinking(): void {
		$this->signIn();
		$this->mayAddToCase = false;
		$this->reader->expects($this->never())->method('guardReadable');
		$this->fileService->expects($this->never())->method('linkExistingInformatieobject');

		$response = $this->controller->linkExisting(caseId: 'someone-elses-case', infoObjectId: 'io-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testLinkExistingRefusesACaseTheCallerMayNotAddToBeforeReadingOrLinking()

	/**
	 * SECURITY: unlinking a document from a case the caller may not change is
	 * refused before the document is read or anything is unlinked.
	 *
	 * @return void
	 */
	public function testUnlinkDocumentRefusesACaseTheCallerMayNotChangeBeforeReadingOrUnlinking(): void {
		$this->signIn();
		$this->mayAddToCase = false;
		$this->reader->expects($this->never())->method('guardReadable');
		$this->fileService->expects($this->never())->method('unlinkInformatieobject');

		$response = $this->controller->unlinkDocument(caseId: 'someone-elses-case', infoObjectId: 'io-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testUnlinkDocumentRefusesACaseTheCallerMayNotChangeBeforeReadingOrUnlinking()

	/**
	 * SECURITY: a document on a case the caller may not change cannot have its
	 * metadata or status written, and the refusal comes before it is read.
	 *
	 * @return void
	 */
	public function testASingleDocumentWriteNeedsTheChangeRightOnEveryCase(): void {
		$this->signIn();
		$this->casesOf = ['io-1' => ['case-mine', 'case-locked']];
		$this->lockedCases = ['case-locked'];
		$this->reader->expects($this->never())->method('guardReadable');
		$this->fileService->expects($this->never())->method('updateMetadata');
		$this->fileService->expects($this->never())->method('transitionStatus');

		$metadata = $this->controller->updateMetadata(infoObjectId: 'io-1');
		$status = $this->controller->transitionStatus(infoObjectId: 'io-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $metadata->getStatus());
		$this->assertSame(expected: 'case-locked', actual: $metadata->getData()['caseId']);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $status->getStatus());
	}//end testASingleDocumentWriteNeedsTheChangeRightOnEveryCase()

	/**
	 * SECURITY: one document on a locked case refuses the whole bulk write,
	 * naming that document, before anything is read or written.
	 *
	 * @return void
	 */
	public function testABulkWriteIsRefusedWholeAndNamesTheDocument(): void {
		$this->signIn();
		$this->casesOf = ['io-1' => ['case-mine'], 'io-2' => ['case-locked']];
		$this->lockedCases = ['case-locked'];
		$this->request->method('getParam')->willReturnMap(
			valueMap: [['ids', [], ['io-1', 'io-2']], ['status', '', 'final'], ['metadata', [], ['title' => 'x']]]
		);
		$this->reader->expects($this->never())->method('guardReadable');
		$this->fileService->expects($this->never())->method('bulkTransitionStatus');
		$this->fileService->expects($this->never())->method('updateMetadata');

		$status = $this->controller->bulkTransitionStatus();
		$metadata = $this->controller->bulkUpdateMetadata();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $status->getStatus());
		$this->assertSame(expected: 'io-2', actual: $status->getData()['documentId']);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $metadata->getStatus());
		$this->assertSame(expected: 'io-2', actual: $metadata->getData()['documentId']);
	}//end testABulkWriteIsRefusedWholeAndNamesTheDocument()

	/**
	 * A document on no case keeps today's rule: the read clearance decides.
	 *
	 * @return void
	 */
	public function testADocumentOnNoCaseKeepsTheReadClearanceRule(): void {
		$this->signIn();
		$this->casesOf = [];
		$this->reader->expects($this->once())->method('guardReadable')->willReturn(null);
		$this->fileService->expects($this->once())->method('transitionStatus')->willReturn(['id' => 'io-loose']);

		$response = $this->controller->transitionStatus(infoObjectId: 'io-loose');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testADocumentOnNoCaseKeepsTheReadClearanceRule()
}//end class
