<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rules that keep a document's ZGW record in step with its file.
 *
 * The store is doubled here so every test reads as the rule it pins: what a
 * new file gets, what a second write refreshes, what a rename and a delete
 * do, and where an API-first file goes on its first join. The store's own
 * OpenRegister calls are pinned in DocumentRecordStoreTest.
 *
 * @spec openspec/specs/document-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\DocumentDefaults;
use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCA\Dossiq\Service\CaseDocuments\ExecutableContentCheck;
use OCA\Dossiq\Service\CaseDocuments\ExecutableDropRefusal;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class DocumentProjectionServiceTest extends TestCase {
	private const CASE_ID = '11111111-1111-4111-8111-111111111111';
	private const OTHER_CASE_ID = '22222222-2222-4222-8222-222222222222';
	private const RECORD_ID = '33333333-3333-4333-8333-333333333333';
	private const TYPE_ID = '44444444-4444-4444-8444-444444444444';
	private const CASE_DIR = '/admin/files/Open Registers/Dossiq Case Management Register/' . self::CASE_ID;

	/** @var DocumentRecordStore&MockObject The store double. */
	private DocumentRecordStore&MockObject $store;

	/** @var CaseTypeResolver&MockObject The case type resolver double. */
	private CaseTypeResolver&MockObject $caseTypes;

	/** @var DocumentProjectionService The service under test. */
	private DocumentProjectionService $service;

	/** @var array<string, Folder|null> The folder the file-service stub answers per object uuid. */
	private array $folders = [];

	/**
	 * A service over a store that knows two cases and one document type.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(DocumentRecordStore::class);
		$this->caseTypes = $this->createMock(CaseTypeResolver::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$user->method('getDisplayName')->willReturn('Jan de Vries');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->store->method('findCase')->willReturnCallback(
			static function (string $caseId): ?array {
				if ($caseId === self::CASE_ID) {
					return ['id' => self::CASE_ID, 'caseType' => 'ct-1', 'assignee' => 'admin'];
				}

				if ($caseId === self::OTHER_CASE_ID) {
					return ['id' => self::OTHER_CASE_ID, 'caseType' => 'ct-1', 'assignee' => 'jan'];
				}

				return null;
			}
		);
		$this->store->method('findDocumentType')->willReturn(
			['id' => self::TYPE_ID, 'title' => 'Aanvraag', 'vertrouwelijkheidaanduiding' => 'openbaar']
		);
		$this->caseTypes->method('effectiveCaseType')->willReturn(['id' => 'ct-1', 'defaultInformatieobjecttype' => self::TYPE_ID]);

		$this->service = $this->serviceOver(store: $this->store, session: $session);
	}//end setUp()

	/**
	 * A service over a store double, with the real defaults on top of it.
	 *
	 * @param DocumentRecordStore&MockObject $store The store double.
	 * @param IUserSession $session The session, for author and direction.
	 *
	 * @return DocumentProjectionService The service.
	 */
	private function serviceOver(DocumentRecordStore&MockObject $store, IUserSession $session, ?ExecutableDropRefusal $refusal = null): DocumentProjectionService {
		$folders = &$this->folders;
		$fileService = new class ($folders) {
			/**
			 * @param array<string, Folder|null> $folders The folders, by object uuid.
			 */
			public function __construct(private array &$folders) {
			}

			/**
			 * @param mixed $objectEntity The object uuid.
			 * @param mixed $registerId The register.
			 *
			 * @return Folder|null The folder.
			 */
			public function getObjectFolder(mixed $objectEntity, mixed $registerId = null): ?Folder {
				return ($this->folders[(string)$objectEntity] ?? null);
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getFileService')->willReturn($fileService);
		$settings->method('getConfigValue')->willReturn('dossiq');

		return new DocumentProjectionService(
			store: $store,
			defaults: new DocumentDefaults(store: $store, caseTypes: $this->caseTypes, userSession: $session),
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			refusal: ($refusal ?? $this->createMock(ExecutableDropRefusal::class)),
		);
	}//end serviceOver()

	/**
	 * A file double with a path, an id and content to hash.
	 *
	 * @param string $path The node path.
	 * @param int $fileId The file id.
	 * @param string $content The bytes.
	 *
	 * @return File&MockObject The file.
	 */
	private function file(string $path, int $fileId = 501, string $content = 'hello'): File&MockObject {
		$node = $this->createMock(File::class);
		$node->method('getPath')->willReturn($path);
		$node->method('getId')->willReturn($fileId);
		$node->method('getName')->willReturn(basename($path));
		$node->method('getSize')->willReturn(strlen($content));
		$node->method('getMimeType')->willReturn('application/pdf');
		$node->method('fopen')->willReturnCallback(
			static function () use ($content) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, $content);
				rewind($stream);
				return $stream;
			}
		);

		return $node;
	}//end file()

	/**
	 * @return void
	 */
	public function testADropInTheCaseFolderCreatesTheRecordWithDerivedDefaults(): void {
		$this->store->method('findRecord')->willReturn(null);
		$saved = null;
		$this->store->expects($this->once())->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$saved): string {
				$saved = $record;
				return self::RECORD_ID;
			}
		);
		$this->store->expects($this->once())->method('ensureJoin')->with(self::CASE_ID, self::RECORD_ID);

		$record = $this->service->projectNode(node: $this->file(path: self::CASE_DIR . '/aanvraagformulier.pdf'));

		$this->assertSame(expected: self::RECORD_ID, actual: $record['id']);
		$this->assertSame(expected: 'aanvraagformulier', actual: $saved['title']);
		$this->assertSame(expected: 'aanvraagformulier.pdf', actual: $saved['fileName']);
		$this->assertSame(expected: 'application/pdf', actual: $saved['format']);
		$this->assertSame(expected: 5, actual: $saved['bestandsomvang']);
		$this->assertSame(expected: 'Jan de Vries', actual: $saved['auteur']);
		$this->assertSame(expected: 'draft', actual: $saved['status']);
		$this->assertSame(expected: self::TYPE_ID, actual: $saved['informatieobjecttype']);
		$this->assertSame(expected: 'openbaar', actual: $saved['vertrouwelijkheidaanduiding']);
		$this->assertSame(expected: 'incoming', actual: $saved['direction'], message: 'jan is not the assignee, so the file came in');
		$this->assertSame(expected: 501, actual: $saved['fileId']);
		$this->assertSame(expected: 'sha256', actual: $saved['integrity']['algorithm']);
		$this->assertSame(expected: hash('sha256', 'hello'), actual: $saved['integrity']['value']);
		$this->assertSame(expected: 'nld', actual: $saved['taal']);
	}//end testADropInTheCaseFolderCreatesTheRecordWithDerivedDefaults()

	/**
	 * @return void
	 */
	public function testTheAssigneesOwnDropIsInternal(): void {
		$this->store->method('findRecord')->willReturn(null);
		$saved = null;
		$this->store->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$saved): string {
				$saved = $record;
				return self::RECORD_ID;
			}
		);

		$dir = '/admin/files/Open Registers/Dossiq Case Management Register/' . self::OTHER_CASE_ID;
		$this->service->projectNode(node: $this->file(path: $dir . '/memo.pdf'));

		$this->assertSame(expected: 'internal', actual: $saved['direction']);
	}//end testTheAssigneesOwnDropIsInternal()

	/**
	 * @return void
	 */
	public function testTheClassificationFallsBackToTheCasesOwnLevel(): void {
		$store = $this->createMock(DocumentRecordStore::class);
		$store->method('findCase')->willReturn(['id' => self::CASE_ID, 'caseType' => '']);
		$store->method('findRecord')->willReturn(null);
		$store->method('findDocumentType')->willReturn([]);
		$saved = null;
		$store->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$saved): string {
				$saved = $record;
				return self::RECORD_ID;
			}
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$service = $this->serviceOver(store: $store, session: $session);

		$service->projectNode(node: $this->file(path: self::CASE_DIR . '/x.pdf'));

		$this->assertSame(expected: DocumentDefaults::FALLBACK_CLASSIFICATION, actual: $saved['vertrouwelijkheidaanduiding']);
		$this->assertSame(expected: '', actual: $saved['informatieobjecttype']);
		$this->assertSame(expected: '', actual: $saved['auteur']);
	}//end testTheClassificationFallsBackToTheCasesOwnLevel()

	/**
	 * @return void
	 */
	public function testASecondWriteRefreshesTheRecordAndCreatesNothing(): void {
		$existing = [
			'id' => self::RECORD_ID,
			'title' => 'Bouwtekening',
			'fileName' => 'aanvraagformulier.pdf',
			'bestandsomvang' => 5,
			'status' => 'draft',
			'fileId' => 501,
			'@self' => ['id' => self::RECORD_ID],
		];
		$this->store->method('findRecord')->with('', 501)->willReturn($existing);
		$saved = null;
		$this->store->expects($this->once())->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$saved): string {
				$saved = $record;
				return self::RECORD_ID;
			}
		);
		$this->store->expects($this->once())->method('ensureJoin');

		$this->service->projectNode(node: $this->file(path: self::CASE_DIR . '/aanvraagformulier.pdf', content: 'a longer body'));

		$this->assertSame(expected: self::RECORD_ID, actual: $saved['id'], message: 'the same record, not a second one');
		$this->assertSame(expected: 13, actual: $saved['bestandsomvang']);
		$this->assertSame(expected: hash('sha256', 'a longer body'), actual: $saved['integrity']['value']);
		$this->assertSame(expected: 'Bouwtekening', actual: $saved['title'], message: 'a refresh does not touch the title');
	}//end testASecondWriteRefreshesTheRecordAndCreatesNothing()

	/**
	 * REQ-ZAK-005c: an executable dropped into the case folder is removed and never projected.
	 *
	 * The refusal is the real one over the real executable check, so this fails when the check is removed.
	 *
	 * @return void
	 */
	public function testAnExecutableDroppedIntoTheCaseFolderIsRemovedAndNotProjected(): void {
		$this->store->expects($this->never())->method('saveRecord');
		$this->store->expects($this->never())->method('ensureJoin');
		$notifications = $this->createMock(INotificationManager::class);
		$notification  = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$notifications->method('createNotification')->willReturn($notification);
		$notifications->expects($this->once())->method('notify');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$service = $this->serviceOver(
			store: $this->store,
			session: $session,
			refusal: new ExecutableDropRefusal(
				executables: new ExecutableContentCheck(),
				notifications: $notifications,
				userSession: $session,
				logger: $this->createMock(LoggerInterface::class),
			),
		);

		$exe = $this->file(path: self::CASE_DIR . '/setup.exe', content: 'MZ binary');
		$exe->expects($this->once())->method('delete');
		$this->assertNull(actual: $service->projectNode(node: $exe));
	}//end testAnExecutableDroppedIntoTheCaseFolderIsRemovedAndNotProjected()

	/**
	 * REQ-ZAK-005c: a case document rewritten into an executable loses its record with the file.
	 *
	 * @return void
	 */
	public function testADocumentRewrittenIntoAnExecutableLosesItsRecordToo(): void {
		$this->store->method('findRecord')->willReturn(['id' => 'rec-1', 'status' => 'draft']);
		$this->store->expects($this->once())->method('deleteJoins')->with(recordId: 'rec-1');
		$this->store->expects($this->once())->method('deleteRecord')->with(recordId: 'rec-1');
		$this->store->expects($this->never())->method('saveRecord');
		$refusal = $this->createMock(ExecutableDropRefusal::class);
		$refusal->method('refuses')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$service = $this->serviceOver(store: $this->store, session: $session, refusal: $refusal);

		$rewritten = $this->file(path: self::CASE_DIR . '/report.pdf', content: 'MZ binary');
		$this->assertNull(actual: $service->projectNode(node: $rewritten));
	}//end testADocumentRewrittenIntoAnExecutableLosesItsRecordToo()

	/**
	 * REQ-ZAK-005c: a new executable has no record, so nothing is retired.
	 *
	 * @return void
	 */
	public function testANewExecutableLeavesNoRecordToRetire(): void {
		$this->store->method('findRecord')->willReturn(null);
		$this->store->expects($this->never())->method('deleteJoins');
		$this->store->expects($this->never())->method('deleteRecord');
		$refusal = $this->createMock(ExecutableDropRefusal::class);
		$refusal->method('refuses')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$service = $this->serviceOver(store: $this->store, session: $session, refusal: $refusal);

		$this->assertNull(actual: $service->projectNode(node: $this->file(path: self::CASE_DIR . '/setup.exe', content: 'MZ')));
	}//end testANewExecutableLeavesNoRecordToRetire()

	/**
	 * @return void
	 */
	public function testAFileOutsideAnyCaseFolderIsLeftAlone(): void {
		$this->store->expects($this->never())->method('saveRecord');
		$this->store->expects($this->never())->method('ensureJoin');

		$registerDir = '/admin/files/Open Registers/Dossiq Case Management Register';
		// A document's own folder: the uuid is not a case.
		$ownFolder = $this->file(path: $registerDir . '/' . self::RECORD_ID . '/x.pdf');
		$this->assertNull(actual: $this->service->projectNode(node: $ownFolder));
		// Straight under the register folder.
		$underRegister = $this->file(path: $registerDir . '/x.pdf');
		$this->assertNull(actual: $this->service->projectNode(node: $underRegister));
		// Not under the register tree at all.
		$elsewhere = $this->file(path: '/admin/files/Documents/x.pdf');
		$this->assertNull(actual: $this->service->projectNode(node: $elsewhere));
		$this->assertFalse(condition: $this->service->isUnderRegisterTree(path: '/admin/files/Documents/x.pdf'));
	}//end testAFileOutsideAnyCaseFolderIsLeftAlone()

	/**
	 * @return void
	 */
	public function testAFileInASubFolderIsStillTheCasesDocument(): void {
		$this->store->method('findRecord')->willReturn(null);
		$this->store->expects($this->once())->method('saveRecord')->willReturn(self::RECORD_ID);
		$this->store->expects($this->once())->method('ensureJoin')->with(self::CASE_ID, self::RECORD_ID);

		$record = $this->service->projectNode(node: $this->file(path: self::CASE_DIR . '/scans/2026/plattegrond.pdf'));

		$this->assertSame(expected: 'plattegrond', actual: $record['title']);
	}//end testAFileInASubFolderIsStillTheCasesDocument()

	/**
	 * @return void
	 */
	public function testARenameFollowsAndAHandSetTitleSurvives(): void {
		$derived = ['id' => self::RECORD_ID, 'title' => 'scan', 'fileName' => 'scan.pdf', 'status' => 'draft', 'fileId' => 501];
		$this->store->method('findRecord')->willReturn($derived);
		$saved = [];
		$this->store->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$saved): string {
				$saved[] = $record;
				return self::RECORD_ID;
			}
		);

		$this->service->rehomeNode(node: $this->file(path: self::CASE_DIR . '/bouwtekening.pdf'), sourcePath: self::CASE_DIR . '/scan.pdf');
		$this->assertSame(expected: 'bouwtekening.pdf', actual: $saved[0]['fileName']);
		$this->assertSame(expected: 'bouwtekening', actual: $saved[0]['title'], message: 'a derived title follows the name');

		$handSet = ['id' => self::RECORD_ID, 'title' => 'Bouwtekening begane grond', 'fileName' => 'scan.pdf', 'status' => 'draft', 'fileId' => 501];
		$store = $this->createMock(DocumentRecordStore::class);
		$store->method('findRecord')->willReturn($handSet);
		$store->expects($this->once())->method('saveRecord')->with(
			$this->callback(
				callback: static fn (array $record): bool => $record['title'] === 'Bouwtekening begane grond'
					&& $record['fileName'] === 'bouwtekening.pdf'
			)
		)->willReturn(self::RECORD_ID);
		$service = $this->serviceOver(store: $store, session: $this->createMock(IUserSession::class));
		$service->rehomeNode(node: $this->file(path: self::CASE_DIR . '/bouwtekening.pdf'), sourcePath: self::CASE_DIR . '/scan.pdf');
	}//end testARenameFollowsAndAHandSetTitleSurvives()

	/**
	 * @return void
	 */
	public function testDeletingADraftDocumentDeletesTheRecordAndItsJoins(): void {
		$this->store->method('findRecord')->willReturn(['id' => self::RECORD_ID, 'status' => 'draft']);
		$this->store->expects($this->once())->method('deleteJoins')->with(self::RECORD_ID);
		$this->store->expects($this->once())->method('deleteRecord')->with(self::RECORD_ID);
		$this->store->expects($this->never())->method('saveRecord');

		$this->service->retireNode(node: $this->file(path: self::CASE_DIR . '/x.pdf'));
	}//end testDeletingADraftDocumentDeletesTheRecordAndItsJoins()

	/**
	 * @return void
	 */
	public function testDeletingAFinalDocumentArchivesTheRecord(): void {
		$this->store->method('findRecord')->willReturn(['id' => self::RECORD_ID, 'status' => 'final']);
		$this->store->expects($this->once())->method('deleteJoins')->with(self::RECORD_ID);
		$this->store->expects($this->never())->method('deleteRecord');
		$this->store->expects($this->once())->method('saveRecord')->with(
			$this->callback(callback: static fn (array $record): bool => $record['status'] === 'archived' && $record['id'] === self::RECORD_ID)
		)->willReturn(self::RECORD_ID);

		$this->service->retireNode(node: $this->file(path: self::CASE_DIR . '/x.pdf'));
	}//end testDeletingAFinalDocumentArchivesTheRecord()

	/**
	 * @return void
	 */
	public function testDeletingAFileWithoutARecordDoesNothing(): void {
		$this->store->method('findRecord')->willReturn(null);
		$this->store->expects($this->never())->method('deleteJoins');
		$this->store->expects($this->never())->method('deleteRecord');

		$this->service->retireNode(node: $this->file(path: self::CASE_DIR . '/x.pdf'));
	}//end testDeletingAFileWithoutARecordDoesNothing()

	/**
	 * @return void
	 */
	public function testAMoveBetweenCasesReHomesTheDocument(): void {
		$record = ['id' => self::RECORD_ID, 'title' => 'x', 'fileName' => 'x.pdf', 'status' => 'draft', 'fileId' => 501];
		$this->store->method('findRecord')->willReturn($record);
		$this->store->expects($this->once())->method('deleteJoins')->with(self::RECORD_ID, self::CASE_ID);
		$this->store->expects($this->once())->method('saveRecord')->willReturn(self::RECORD_ID);
		$this->store->expects($this->once())->method('ensureJoin')->with(self::OTHER_CASE_ID, self::RECORD_ID);
		$this->store->expects($this->never())->method('deleteRecord');

		$target = '/admin/files/Open Registers/Dossiq Case Management Register/' . self::OTHER_CASE_ID . '/x.pdf';
		$this->service->rehomeNode(node: $this->file(path: $target), sourcePath: self::CASE_DIR . '/x.pdf');
	}//end testAMoveBetweenCasesReHomesTheDocument()

	/**
	 * @return void
	 */
	public function testAMoveOutOfEveryCaseFolderRetiresADraftWithNoCaseLeft(): void {
		$record = ['id' => self::RECORD_ID, 'status' => 'draft', 'fileId' => 501];
		$this->store->method('findRecord')->willReturn($record);
		$this->store->method('joinsFor')->willReturn([]);
		$this->store->expects($this->exactly(count: 2))->method('deleteJoins');
		$this->store->expects($this->once())->method('deleteRecord')->with(self::RECORD_ID);

		$this->service->rehomeNode(node: $this->file(path: '/admin/files/Documents/x.pdf'), sourcePath: self::CASE_DIR . '/x.pdf');
	}//end testAMoveOutOfEveryCaseFolderRetiresADraftWithNoCaseLeft()

	/**
	 * @return void
	 */
	public function testACaseHasAFolderOnlyWhenTheFileServiceAnswersOne(): void {
		$this->folders = [self::CASE_ID => $this->createMock(Folder::class)];
		$this->assertTrue(condition: $this->service->caseHasFolder(caseId: self::CASE_ID));
		$this->assertFalse(condition: $this->service->caseHasFolder(caseId: self::OTHER_CASE_ID));

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getFileService')->willReturn(null);
		$withoutFiles = new DocumentProjectionService(
			store: $this->store,
			defaults: new DocumentDefaults(
				store: $this->store,
				caseTypes: $this->caseTypes,
				userSession: $this->createMock(IUserSession::class),
			),
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			refusal: $this->createMock(ExecutableDropRefusal::class),
		);
		$this->assertNull(actual: $withoutFiles->folderOf(objectId: self::CASE_ID), message: 'no file service, no folder');
	}//end testACaseHasAFolderOnlyWhenTheFileServiceAnswersOne()

	/**
	 * @return void
	 */
	public function testTheFirstJoinMovesAnApiFirstFileIntoTheCase(): void {
		$this->store->method('findRecord')->with(self::RECORD_ID, 0)->willReturn(['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 900]);
		$moved = $this->createMock(File::class);
		$moved->method('getId')->willReturn(901);
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(900);
		$node->expects($this->once())->method('move')->with('/openregister/files/Open Registers/R/' . self::CASE_ID . '/x.pdf')->willReturn($moved);
		$own = $this->createMock(Folder::class);
		$own->method('nodeExists')->with('x.pdf')->willReturn(true);
		$own->method('get')->with('x.pdf')->willReturn($node);
		$caseFolder = $this->createMock(Folder::class);
		$caseFolder->method('getPath')->willReturn('/openregister/files/Open Registers/R/' . self::CASE_ID);
		$this->folders = [self::RECORD_ID => $own, self::CASE_ID => $caseFolder];
		$this->store->expects($this->once())->method('saveRecord')->with(
			$this->callback(callback: static fn (array $record): bool => $record['fileId'] === 901)
		)->willReturn(self::RECORD_ID);

		$this->assertTrue(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID));
	}//end testTheFirstJoinMovesAnApiFirstFileIntoTheCase()

	/**
	 * A move that changes the file id names the new id on the record as read again,
	 * even when that read already names it, and the old id first when the record named none.
	 *
	 * @return void
	 */
	public function testAMoveThatChangesTheFileIdIsWrittenBack(): void {
		$steps = [];
		$reads = [['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 900], ['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 901, 'title' => 'again']];
		$this->store->method('findRecord')->willReturnCallback(
			static function () use (&$reads, &$steps): ?array {
				$steps[] = 'read';
				return array_shift($reads);
			}
		);
		$moved = $this->createMock(File::class);
		$moved->method('getId')->willReturn(901);
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(900);
		$node->method('move')->willReturnCallback(
			static function (string $target) use (&$steps, $moved): File {
				$steps[] = 'move to ' . $target;
				return $moved;
			}
		);
		$own = $this->createMock(Folder::class);
		$own->method('nodeExists')->willReturn(true);
		$own->method('get')->willReturn($node);
		$caseFolder = $this->createMock(Folder::class);
		$caseFolder->method('getPath')->willReturn('/case');
		$this->folders = [self::RECORD_ID => $own, self::CASE_ID => $caseFolder];
		$this->store->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$steps): string {
				$steps[] = 'save ' . json_encode($record);
				return self::RECORD_ID;
			}
		);

		$this->assertTrue(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID));
		$this->assertSame(
			expected: ['read', 'move to /case/x.pdf', 'read', 'save ' . json_encode(['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 901, 'title' => 'again'])],
			actual: $steps
		);

		$steps = [];
		$reads = [['id' => self::RECORD_ID, 'fileName' => 'x.pdf'], null];
		$this->assertTrue(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID));
		$this->assertSame(
			expected: [
				'read',
				'save ' . json_encode(['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 900]),
				'move to /case/x.pdf',
				'read',
				'save ' . json_encode(['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 901]),
			],
			actual: $steps
		);
	}//end testAMoveThatChangesTheFileIdIsWrittenBack()

	/**
	 * A record that does not name its file yet names it before the move, so the move's own file event finds that
	 * record instead of projecting a second one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-projection/spec.md#requirement-a-document-names-its-file-before-the-file-moves-into-the-case
	 */
	public function testARecordNamesItsFileBeforeTheFileMoves(): void {
		$steps = [];
		$this->store->method('findRecord')->willReturn(['id' => self::RECORD_ID, 'fileName' => 'x.pdf']);
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(900);
		$node->expects($this->once())->method('move')->willReturnCallback(
			static function () use (&$steps, $node): File {
				$steps[] = 'move';
				return $node;
			}
		);
		$own = $this->createMock(Folder::class);
		$own->method('nodeExists')->with('x.pdf')->willReturn(true);
		$own->method('get')->with('x.pdf')->willReturn($node);
		$caseFolder = $this->createMock(Folder::class);
		$caseFolder->method('getPath')->willReturn('/openregister/files/Open Registers/R/' . self::CASE_ID);
		$this->folders = [self::RECORD_ID => $own, self::CASE_ID => $caseFolder];
		$this->store->expects($this->once())->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$steps): string {
				$steps[] = 'save fileId ' . (string)($record['fileId'] ?? '');
				return self::RECORD_ID;
			}
		);

		$this->assertTrue(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID));
		$this->assertSame(expected: ['save fileId 900', 'move'], actual: $steps);
	}//end testARecordNamesItsFileBeforeTheFileMoves()

	/**
	 * An example set document joined to its case: after the join moves its file and the move's file event is
	 * projected, the file has exactly one record, the one the set wrote, carrying the file's size, format and checksum.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-projection/spec.md#requirement-a-document-names-its-file-before-the-file-moves-into-the-case
	 */
	public function testAnExampleSetDocumentJoinedToItsCaseKeepsOneRecord(): void {
		$records = [self::RECORD_ID => ['id' => self::RECORD_ID, 'title' => 'Offerte herplant essen', 'fileName' => 'offerte.pdf', 'status' => 'draft']];
		$this->store->method('findRecord')->willReturnCallback(
			static function (string $recordId = '', int $fileId = 0) use (&$records): ?array {
				if ($recordId !== '') {
					return ($records[$recordId] ?? null);
				}

				foreach ($records as $record) {
					if ((int)($record['fileId'] ?? 0) === $fileId) {
						return $record;
					}
				}

				return null;
			}
		);
		$this->store->method('saveRecord')->willReturnCallback(
			static function (array $record) use (&$records): string {
				$id = (string)($record['id'] ?? ('new-' . count($records)));
				$records[$id] = (['id' => $id] + $record);
				return $id;
			}
		);

		$moved = $this->file(path: self::CASE_DIR . '/offerte.pdf', fileId: 900, content: 'offerte body');
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(900);
		$node->expects($this->once())->method('move')->with(self::CASE_DIR . '/offerte.pdf')->willReturn($moved);
		$own = $this->createMock(Folder::class);
		$own->method('nodeExists')->with('offerte.pdf')->willReturn(true);
		$own->method('get')->with('offerte.pdf')->willReturn($node);
		$caseFolder = $this->createMock(Folder::class);
		$caseFolder->method('getPath')->willReturn(self::CASE_DIR);
		$this->folders = [self::RECORD_ID => $own, self::CASE_ID => $caseFolder];

		$this->assertTrue(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID));
		$this->service->projectNode(node: $moved);

		$this->assertSame(expected: [self::RECORD_ID], actual: array_keys($records), message: 'the file has exactly one record');
		$record = $records[self::RECORD_ID];
		$this->assertSame(expected: 'Offerte herplant essen', actual: $record['title']);
		$this->assertSame(expected: 900, actual: $record['fileId']);
		$this->assertSame(expected: strlen('offerte body'), actual: $record['bestandsomvang']);
		$this->assertSame(expected: 'application/pdf', actual: $record['format']);
		$this->assertSame(expected: hash('sha256', 'offerte body'), actual: $record['integrity']['value']);
	}//end testAnExampleSetDocumentJoinedToItsCaseKeepsOneRecord()

	/**
	 * @return void
	 */
	public function testASecondJoinLeavesTheFileWhereItIs(): void {
		$this->store->method('findRecord')->willReturn(['id' => self::RECORD_ID, 'fileName' => 'x.pdf', 'fileId' => 900]);
		$own = $this->createMock(Folder::class);
		$own->method('nodeExists')->willReturn(false);
		$this->folders = [self::RECORD_ID => $own, self::OTHER_CASE_ID => $own];
		$this->store->expects($this->never())->method('saveRecord');

		$this->assertFalse(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::OTHER_CASE_ID));
	}//end testASecondJoinLeavesTheFileWhereItIs()

	/**
	 * A join for a record that never stored a file (no record, so no file
	 * name) moves nothing and does not look in any folder.
	 *
	 * @return void
	 */
	public function testAJoinForARecordWithoutAFileNameMovesNothing(): void {
		$this->store->method('findRecord')->willReturn(null);
		$own = $this->createMock(Folder::class);
		$own->expects($this->never())->method('nodeExists');
		$own->expects($this->never())->method('get');
		$this->folders = [self::RECORD_ID => $own, self::CASE_ID => $own];
		$this->store->expects($this->never())->method('saveRecord');

		$this->assertFalse(condition: $this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID));
	}//end testAJoinForARecordWithoutAFileNameMovesNothing()

	/**
	 * @return void
	 */
	public function testAJoinToACaseWithoutAFolderIsRefusedBeforeAnythingMoves(): void {
		$this->store->method('findRecord')->willReturn(['id' => self::RECORD_ID, 'fileName' => 'x.pdf']);
		$own = $this->createMock(Folder::class);
		$own->method('nodeExists')->willReturn(true);
		$own->expects($this->never())->method('get');
		$this->folders = [self::RECORD_ID => $own];

		$this->expectException(exception: RuntimeException::class);
		$this->service->homeDocument(recordId: self::RECORD_ID, caseId: self::CASE_ID);
	}//end testAJoinToACaseWithoutAFolderIsRefusedBeforeAnythingMoves()

	/**
	 * A projection for a file written with nobody signed in runs inside OpenRegister's system operation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-projection/spec.md#requirement-a-file-written-without-a-signed-in-user-is-projected-as-the-system-req-dpr-006
	 */
	public function testAsSystemRunsTheProjectionInsideTheSystemOperation(): void {
		$objectService = new class {
			public bool $asSystem = false;

			/**
			 * Mimic ObjectService::runAsSystem().
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed What it returns.
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->asSystem = true;
				try {
					return $operation();
				} finally {
					$this->asSystem = false;
				}
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$service = new DocumentProjectionService(
			store: $this->store,
			defaults: $this->createMock(DocumentDefaults::class),
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			refusal: $this->createMock(ExecutableDropRefusal::class),
		);

		$this->assertTrue($service->asSystem(operation: static fn (): bool => $objectService->asSystem));
		$this->assertFalse($objectService->asSystem, 'the elevation ends with the projection');
	}//end testAsSystemRunsTheProjectionInsideTheSystemOperation()
}//end class
