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
use OCA\Dossiq\Controller\Support\CaseCaller;
use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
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

	/**
	 * The case access guard.
	 *
	 * @var CaseAccessQuestionInterface
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * The write rule of a document on several cases.
	 *
	 * @var DocumentWriteGateInterface
	 */
	private DocumentWriteGateInterface $writeGate;

	/**
	 * The caller's session.
	 *
	 * @var IUserSession
	 */
	private IUserSession $session;

	/**
	 * Where the file sits in the store.
	 *
	 * @var string
	 */
	private string $path;

	/**
	 * Whether the restriction guard lets the caller read the file.
	 *
	 * @var boolean
	 */
	private bool $readable = true;

	/**
	 * The fake version manager.
	 *
	 * @var object
	 */
	private object $manager;

	/**
	 * Set up a reader of the case, a file in its folder and two versions.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$user          = $this->createMock(originalClassName: IUser::class);
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->session->method('getUser')->willReturn($user);
		$this->guard     = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->writeGate = $this->createMock(originalClassName: DocumentWriteGateInterface::class);
		$this->path      = '/openregister/files/Open Registers/Dossiq Register/' . self::CASE_ID . '/besluit.pdf';
		$this->manager   = new class {
			/**
			 * Fake state: rolledBack.
			 *
			 * @var array
			 */
			public array $rolledBack = [];

			/**
			 * Fake state: rollbackWorks.
			 *
			 * @var boolean
			 */
			public bool $rollbackWorks = true;

			/**
			 * Fake getVersionsForFile.
			 *
			 * @param object $user The user.
			 * @param object $file The file.
			 *
			 * @return array
			 */
			public function getVersionsForFile(object $user, object $file): array {
				$version = new class {
					/**
					 * Fake getRevisionId.
					 *
					 * @return int
					 */
					public function getRevisionId(): int {
						return 1000;
					}

					/**
					 * Fake getTimestamp.
					 *
					 * @return int
					 */
					public function getTimestamp(): int {
						return 1000;
					}

					/**
					 * Fake getSize.
					 *
					 * @return int
					 */
					public function getSize(): int {
						return 4;
					}
				};
				return [$version];
			}

			/**
			 * Fake read.
			 *
			 * @param object $version The version.
			 *
			 * @return mixed
			 */
			public function read(object $version) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, 'old!');
				rewind($stream);
				return $stream;
			}

			/**
			 * Fake rollback.
			 *
			 * @param object $version The version.
			 *
			 * @return bool
			 */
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
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getPath')->willReturn($this->path);
		$file->method('getName')->willReturn('besluit.pdf');
		$file->method('getMimetype')->willReturn('application/pdf');
		$file->method('getMTime')->willReturn(2000);
		$file->method('getOwner')->willReturn($this->createMock(originalClassName: IUser::class));
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getFirstNodeById')->willReturn($file);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->with('openregister')->willReturn($folder);

		$restriction = new class ($this) {
			/**
			 * Fake __construct.
			 *
			 * @param CaseFileVersionsControllerTest $test The test.
			 */
			public function __construct(private CaseFileVersionsControllerTest $test) {
			}

			/**
			 * Fake mayRead.
			 *
			 * @param int $fileId The fileId.
			 *
			 * @return bool
			 */
			public function mayRead(int $fileId): bool {
				return $this->test->fileIsReadable();
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($restriction): object {
				if ($id === FileVersionReader::VERSION_MANAGER) {
					return $this->manager;
				}

				return $restriction;
			}
		);
		$documents = $this->createMock(originalClassName: FileDocumentLookupInterface::class);
		$documents->method('recordIdOfFile')->willReturn('doc-1');

		return new CaseFileVersionsController(
			request: $this->createMock(originalClassName: IRequest::class),
			caller: new CaseCaller(userSession: $this->session, accessGuard: $this->guard),
			fileChecks: new CaseFileChecks(
				rootFolder: $root,
				writeGate: $this->writeGate,
				documents: $documents,
				container: $container,
			),
			versions: new FileVersionReader(container: $container, userManager: $this->createMock(originalClassName: IUserManager::class)),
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
		$this->guard->method('allowsRead')->willReturn(true);

		$response = $this->controller()->index(caseId: self::CASE_ID, fileId: 42);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '1000', actual: $response->getData()['versions'][0]['revision']);
		$this->assertSame(expected: 4, actual: $response->getData()['versions'][0]['size']);
	}

	/**
	 * Someone who may not read the case gets no versions.
	 *
	 * @return void
	 */
	public function testRefusesSomeoneWhoMayNotReadTheCase(): void {
		$this->guard->method('allowsRead')->willReturn(false);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '1000')->getStatus()
		);
	}

	/**
	 * A file outside the case's folder is not on the case, whatever the reader may read.
	 *
	 * @return void
	 */
	public function testRefusesAFileOfAnotherCase(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->path = '/openregister/files/Open Registers/Dossiq Register/other-case/besluit.pdf';

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
	}

	/**
	 * A restricted file the caller is not a reader of stays closed.
	 *
	 * @return void
	 */
	public function testRefusesARestrictedFile(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->readable = false;

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
	}

	/**
	 * One version downloads with the file's name and type; an unknown one is a 404.
	 *
	 * @return void
	 */
	public function testDownloadsOneVersion(): void {
		$this->guard->method('allowsRead')->willReturn(true);

		$response = $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: 'old!', actual: $response->render());
		$this->assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '9')->getStatus()
		);
	}

	/**
	 * Restoring needs the case's mutation access, then rolls the version back.
	 *
	 * @return void
	 */
	public function testRestoresForSomeoneWhoMayChangeTheCase(): void {
		$this->guard->method('allowsHandle')->willReturn(true);

		$response = $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertSame(expected: ['restored' => '1000'], actual: $response->getData());
		$this->assertSame(expected: [1000], actual: $this->manager->rolledBack);
	}

	/**
	 * A reader who may not change the case restores nothing.
	 *
	 * @return void
	 */
	public function testRefusesARestoreWithoutMutationAccess(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->guard->method('allowsHandle')->willReturn(false);

		$response = $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $this->manager->rolledBack);
	}

	/**
	 * A document another case keeps from writes is not restored either.
	 *
	 * @return void
	 */
	public function testRefusesARestoreTheWriteGateRefuses(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->writeGate->method('refusedWrite')->willReturn(new JSONResponse(['error' => 'no'], Http::STATUS_FORBIDDEN));

		$response = $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $this->manager->rolledBack);
	}

	/**
	 * A backend that will not roll back answers a conflict, and a signed-out caller is refused.
	 *
	 * @return void
	 */
	public function testAnswersAFailedRestoreAndASignedOutCaller(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->manager->rollbackWorks = false;

		$this->assertSame(
			expected: Http::STATUS_CONFLICT,
			actual: $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000')->getStatus()
		);

		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->session->method('getUser')->willReturn(null);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->index(caseId: self::CASE_ID, fileId: 42)->getStatus());
		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->controller()->restore(caseId: self::CASE_ID, fileId: 42, revision: '1000')->getStatus()
		);
	}

	/**
	 * A version backend that answers no list is a 503, not an empty history.
	 *
	 * @return void
	 */
	public function testAnswersUnavailableWhenTheBackendListsNoVersions(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->manager = new class {
			/**
			 * Fake getVersionsForFile that answers no list.
			 *
			 * @param object $user The user.
			 * @param object $file The file.
			 *
			 * @return mixed
			 */
			public function getVersionsForFile(object $user, object $file): mixed {
				return null;
			}
		};

		$response = $this->controller()->index(caseId: self::CASE_ID, fileId: 42);

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'File versions are not available on this server.'], actual: $response->getData());
	}

	/**
	 * A version the backend lists but cannot read is a 503, not an empty download.
	 *
	 * @return void
	 */
	public function testAnswersUnavailableWhenAVersionCannotBeRead(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->manager = new class ($this->manager) {
			/**
			 * Fake __construct.
			 *
			 * @param object $inner The manager that lists the versions.
			 */
			public function __construct(private object $inner) {
			}

			/**
			 * Fake getVersionsForFile, as the inner manager.
			 *
			 * @param object $user The user.
			 * @param object $file The file.
			 *
			 * @return array
			 */
			public function getVersionsForFile(object $user, object $file): array {
				return $this->inner->getVersionsForFile($user, $file);
			}

			/**
			 * Fake read that opens no stream.
			 *
			 * @param object $version The version.
			 *
			 * @return mixed
			 */
			public function read(object $version): mixed {
				return false;
			}
		};

		$response = $this->controller()->download(caseId: self::CASE_ID, fileId: 42, revision: '1000');

		$this->assertNotInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'This version could not be read.'], actual: $response->getData());
	}
}
