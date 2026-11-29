<?php

/**
 * Unit tests for CaseFileVersionsController.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseFileVersionsController;
use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentWriteGateInterface;
use OCA\Dossiq\Kernel\Contracts\FileDocumentLookupInterface;
use OCA\Dossiq\Service\Documents\FileVersionReader;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests that a case file's versions are served only after the case checks.
 */
final class CaseFileVersionsControllerTest extends TestCase {

	private const CASE_ID = 'd0d1386f-8bc6-4759-b5c6-33f552faf2bd';

	private CaseAccessGuardInterface $guard;

	private DocumentWriteGateInterface $writeGate;

	private IUserSession $session;

	private string $path;

	private bool $readable = true;

	private object $manager;

	/**
	 * Set up a reader of the case, a file in its folder and two versions.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$user          = $this->createMock(IUser::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($user);
		$this->guard     = $this->createMock(CaseAccessGuardInterface::class);
		$this->writeGate = $this->createMock(DocumentWriteGateInterface::class);
		$this->path      = '/openregister/files/Open Registers/Dossiq Register/' . self::CASE_ID . '/besluit.pdf';
		$this->manager   = new class {
			public array $rolledBack = [];

			public bool $rollbackWorks = true;

			public function getVersionsForFile(object $user, object $file): array {
				$version = new class {
					public function getRevisionId(): int {
						return 1000;
					}

					public function getTimestamp(): int {
						return 1000;
					}

					public function getSize(): int {
						return 4;
					}
				};
				return [$version];
			}

			public function read(object $version) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, 'old!');
				rewind($stream);
				return $stream;
			}

			public function rollback(object $version): bool {
				$this->rolledBack[] = $version->getRevisionId();
				return $this->rollbackWorks;
			}
		};
	}

	/**
	 * The controller over the collaborators.
	 *
	 * @return CaseFileVersionsController
	 */
	private function controller(): CaseFileVersionsController {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn($this->path);
		$file->method('getName')->willReturn('besluit.pdf');
		$file->method('getMimetype')->willReturn('application/pdf');
		$file->method('getMTime')->willReturn(2000);
		$file->method('getOwner')->willReturn($this->createMock(IUser::class));
		$folder = $this->createMock(Folder::class);
		$folder->method('getFirstNodeById')->willReturn($file);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('openregister')->willReturn($folder);

		$restriction = new class ($this) {
			public function __construct(private CaseFileVersionsControllerTest $test) {
			}

			public function mayRead(int $fileId): bool {
				return $this->test->fileIsReadable();
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => $id === FileVersionReader::VERSION_MANAGER ? $this->manager : $restriction
		);
		$documents = $this->createMock(FileDocumentLookupInterface::class);
		$documents->method('recordIdOfFile')->willReturn('doc-1');

		return new CaseFileVersionsController(
			request: $this->createMock(IRequest::class),
			caseAccessGuard: $this->guard,
			userSession: $this->session,
			fileChecks: new CaseFileChecks(
				rootFolder: $root,
				writeGate: $this->writeGate,
				documents: $documents,
				container: $container,
			),
			versions: new FileVersionReader(container: $container, userManager: $this->createMock(IUserManager::class)),
		);
	}

	/**
	 * Whether the restriction guard lets the caller read the file.
	 *
	 * @return bool
	 */
	public function fileIsReadable(): bool {
		return $this->readable;
	}

	/**
	 * A reader of the case gets the file's earlier versions.
	 *
	 * @return void
	 */
	public function testListsTheVersionsForAReaderOfTheCase(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(true);

		$response = $this->controller()->index(caseId: self::CASE_ID, fileId: 42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('1000', $response->getData()['versions'][0]['revision']);
		$this->assertSame(4, $response->getData()['versions'][0]['size']);
	}

	/**
	 * Someone who may not read the case gets no versions.
	 *
	 * @return void
	 */
	public function testRefusesSomeoneWhoMayNotReadTheCase(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(false);

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '1000')->getStatus());
	}

	/**
	 * A file outside the case's folder is not on the case, whatever the reader may read.
	 *
	 * @return void
	 */
	public function testRefusesAFileOfAnotherCase(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(true);
		$this->path = '/openregister/files/Open Registers/Dossiq Register/other-case/besluit.pdf';

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
	}

	/**
	 * A restricted file the caller is not a reader of stays closed.
	 *
	 * @return void
	 */
	public function testRefusesARestrictedFile(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(true);
		$this->readable = false;

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
	}

	/**
	 * One version downloads with the file's name and type; an unknown one is a 404.
	 *
	 * @return void
	 */
	public function testDownloadsOneVersion(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(true);

		$response = $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('old!', $response->render());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '9')->getStatus());
	}

	/**
	 * Restoring needs the case's mutation access, then rolls the version back.
	 *
	 * @return void
	 */
	public function testRestoresForSomeoneWhoMayChangeTheCase(): void {
		$this->guard->method('hasCaseMutationAccess')->willReturn(true);

		$response = $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertSame(['restored' => '1000'], $response->getData());
		$this->assertSame([1000], $this->manager->rolledBack);
	}

	/**
	 * A reader who may not change the case restores nothing.
	 *
	 * @return void
	 */
	public function testRefusesARestoreWithoutMutationAccess(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(true);
		$this->guard->method('hasCaseMutationAccess')->willReturn(false);

		$response = $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame([], $this->manager->rolledBack);
	}

	/**
	 * A document another case keeps from writes is not restored either.
	 *
	 * @return void
	 */
	public function testRefusesARestoreTheWriteGateRefuses(): void {
		$this->guard->method('hasCaseMutationAccess')->willReturn(true);
		$this->writeGate->method('refusedWrite')->willReturn(new JSONResponse(['error' => 'no'], Http::STATUS_FORBIDDEN));

		$response = $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame([], $this->manager->rolledBack);
	}

	/**
	 * A backend that will not roll back answers a conflict, and a signed-out caller a 401.
	 *
	 * @return void
	 */
	public function testAnswersAFailedRestoreAndASignedOutCaller(): void {
		$this->guard->method('hasCaseMutationAccess')->willReturn(true);
		$this->manager->rollbackWorks = false;

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000')->getStatus());

		$this->session = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn(null);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000')->getStatus());
	}
}
