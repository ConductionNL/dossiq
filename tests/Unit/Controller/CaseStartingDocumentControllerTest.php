<?php

/**
 * CaseStartingDocumentController tests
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseStartingDocumentController;
use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Controller\Support\EditShare;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\CaseDocuments\StartingDocuments;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The starting documents a case offers, and making one on the case.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseStartingDocumentController::class)]
class CaseStartingDocumentControllerTest extends TestCase {

	/**
	 * The signed-in user, null when nobody is.
	 *
	 * @var IUser|null
	 */
	private ?IUser $user;

	/**
	 * Access guard, mocked.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * Starting documents, mocked.
	 *
	 * @var StartingDocuments&MockObject
	 */
	private StartingDocuments $starting;

	/**
	 * File checks, mocked.
	 *
	 * @var CaseFileChecks&MockObject
	 */
	private CaseFileChecks $fileChecks;

	/**
	 * Edit share, mocked.
	 *
	 * @var EditShare&MockObject
	 */
	private EditShare $editShare;

	/**
	 * Logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->user = $this->createMock(IUser::class);
		$this->guard = $this->createMock(CaseAccessQuestionInterface::class);
		$this->starting = $this->createMock(StartingDocuments::class);
		$this->fileChecks = $this->createMock(CaseFileChecks::class);
		$this->editShare = $this->createMock(EditShare::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the controller.
	 *
	 * @return CaseStartingDocumentController The controller.
	 */
	private function controller(): CaseStartingDocumentController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);

		return new CaseStartingDocumentController(
			request: $this->createMock(IRequest::class),
			caseAccessGuard: $this->guard,
			userSession: $session,
			starting: $this->starting,
			fileChecks: $this->fileChecks,
			editShare: $this->editShare,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * Nobody signed in is refused on both routes, and nothing is filed.
	 *
	 * @return void
	 */
	public function testAnonymousIsUnauthorised(): void {
		$this->user = null;
		$this->starting->expects($this->never())->method('file');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->index('case-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->create('case-1', 'dt-1')->getStatus());
	}//end testAnonymousIsUnauthorised()

	/**
	 * A reader sees the document types; someone who may not read gets not-found.
	 *
	 * @return void
	 */
	public function testIndexListsForAReaderOnly(): void {
		$this->guard->method('allowsRead')->willReturnCallback(static fn (string $caseId): bool => $caseId === 'case-1');
		$this->starting->method('forCase')->with('case-1')->willReturn([['id' => 'dt-1']]);

		$listed = $this->controller()->index('case-1');
		self::assertSame(Http::STATUS_OK, $listed->getStatus());
		self::assertSame(['documentTypes' => [['id' => 'dt-1']]], $listed->getData());

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->index('case-2')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->index('  ')->getStatus());
	}//end testIndexListsForAReaderOnly()

	/**
	 * Without handle rights (or with an empty case id) nothing is made.
	 *
	 * @return void
	 */
	public function testCreateNeedsHandleRights(): void {
		$this->guard->method('allowsHandle')->willReturn(false);
		$this->starting->expects($this->never())->method('file');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->create('case-1', 'dt-1')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->create(' ', 'dt-1')->getStatus());
	}//end testCreateNeedsHandleRights()

	/**
	 * The made document is shared for editing; ids are trimmed.
	 *
	 * @return void
	 */
	public function testCreateSharesTheNewDocument(): void {
		$this->guard->method('allowsHandle')->with('case-1', $this->user)->willReturn(true);
		$this->starting->expects($this->once())->method('file')->with('case-1', 'dt-1')->willReturn(42);
		$node = $this->createMock(File::class);
		$this->fileChecks->method('caseFile')->with('case-1', 42)->willReturn($node);
		$shared = new JSONResponse(['editUrl' => '/x']);
		$this->editShare->expects($this->once())->method('share')->with($this->user, $node)->willReturn($shared);

		self::assertSame($shared, $this->controller()->create(' case-1 ', ' dt-1 '));
	}//end testCreateSharesTheNewDocument()

	/**
	 * A failure while filing is logged and answered as a server error.
	 *
	 * @return void
	 */
	public function testAFilingFailureIsAServerError(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->starting->method('file')->willThrowException(new RuntimeException('template missing'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $c): bool => $c['error'] === 'template missing')
		);

		$response = $this->controller()->create('case-1', 'dt-1');
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The document could not be made on this case.'], $response->getData());
	}//end testAFilingFailureIsAServerError()

	/**
	 * A document type the case type does not offer is not found.
	 *
	 * @return void
	 */
	public function testAnUnofferedTypeIsNotFound(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->starting->method('file')->willReturn(0);
		$this->editShare->expects($this->never())->method('share');

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->create('case-1', 'dt-9')->getStatus());
	}//end testAnUnofferedTypeIsNotFound()

	/**
	 * A made document that cannot be found on the case is a server error, not a share.
	 *
	 * @return void
	 */
	public function testAMissingFileIsAServerError(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->starting->method('file')->willReturn(42);
		$this->fileChecks->method('caseFile')->willReturn(null);
		$this->editShare->expects($this->never())->method('share');

		$response = $this->controller()->create('case-1', 'dt-1');
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The document was made but could not be found on the case.'], $response->getData());
	}//end testAMissingFileIsAServerError()
}//end class
