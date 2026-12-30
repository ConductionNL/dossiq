<?php

/**
 * ZrcCaseParts Unit Tests
 *
 * The shared collaborators of the case routes: each is built once and handed
 * out again, the uuid comes from the request path when it holds one, and the
 * refusal is the 403 the ZGW clients expect.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks;
use OCA\Dossiq\Controller\Support\ZrcCaseParts;
use OCA\Dossiq\Controller\Support\ZrcCaseReadAccess;
use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ZrcCaseParts.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcRelatedCases::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseReadAccess::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcPermissionDenied::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
final class ZrcCasePartsTest extends TestCase {

	/**
	 * The request the parts read the path from.
	 *
	 * @var IRequest&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $request;

	/**
	 * The subject, built over mocks.
	 *
	 * @var ZrcCaseParts
	 */
	private ZrcCaseParts $parts;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(originalClassName: IRequest::class);
		$l10n          = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->parts = new ZrcCaseParts(
			zgwService: $this->createMock(originalClassName: ZgwServiceInterface::class),
			request: $this->request,
			l10n: $l10n,
			caseRelationService: $this->createMock(originalClassName: CaseRelationServiceInterface::class),
			mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->createMock(originalClassName: OpenRegisterBridge::class),
		);
	}//end setUp()

	/**
	 * The uuid in the request path wins over the routed one.
	 *
	 * @return void
	 */
	public function testThePathUuidWinsOverTheRoutedOne(): void {
		$this->request->method('getRequestUri')
			->willReturn('/index.php/apps/dossiq/api/zgw/zaken/v1/zaken/0A1B2C3D-0000-4000-8000-1234567890AB');

		$this->assertSame(
			expected: '0A1B2C3D-0000-4000-8000-1234567890AB',
			actual: $this->parts->pathUuid(uuid: 'routed')
		);
	}//end testThePathUuidWinsOverTheRoutedOne()

	/**
	 * A path without a uuid leaves the routed one alone.
	 *
	 * @return void
	 */
	public function testAPathWithoutAUuidKeepsTheRoutedOne(): void {
		$this->request->method('getRequestUri')
			->willReturn('/index.php/apps/dossiq/api/zgw/zaken/v1/zaken');

		$this->assertSame(expected: 'routed', actual: $this->parts->pathUuid(uuid: 'routed'));
	}//end testAPathWithoutAUuidKeepsTheRoutedOne()

	/**
	 * Each collaborator is built once, of its own kind, and handed out again.
	 *
	 * @return void
	 */
	public function testEachCollaboratorIsBuiltOnceOfItsOwnKind(): void {
		$this->assertInstanceOf(expected: ZrcCaseBodyChecks::class, actual: $this->parts->bodyChecks());
		$this->assertSame(expected: $this->parts->bodyChecks(), actual: $this->parts->bodyChecks());

		$this->assertInstanceOf(expected: ZrcRelatedCases::class, actual: $this->parts->relatedCases());
		$this->assertSame(expected: $this->parts->relatedCases(), actual: $this->parts->relatedCases());

		$this->assertInstanceOf(expected: ZrcCaseReadAccess::class, actual: $this->parts->caseReadAccess());
		$this->assertSame(expected: $this->parts->caseReadAccess(), actual: $this->parts->caseReadAccess());
	}//end testEachCollaboratorIsBuiltOnceOfItsOwnKind()

	/**
	 * The refusal is a 403 with the permission-denied code, in the user's language.
	 *
	 * @return void
	 */
	public function testTheRefusalIsAForbiddenWithTheDeniedCode(): void {
		$response = $this->parts->deniedResponse();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'detail' => 'You do not have the correct permissions for this action.',
				'code'   => 'permission_denied',
			],
			actual: $response->getData()
		);
	}//end testTheRefusalIsAForbiddenWithTheDeniedCode()
}//end class
