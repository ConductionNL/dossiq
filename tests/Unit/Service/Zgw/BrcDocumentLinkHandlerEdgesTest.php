<?php

/**
 * BrcDocumentLinkHandler edges: a link the store answers as nothing.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\BrcCrossRegisterSyncInterface;
use OCA\Dossiq\Service\Zgw\BrcDocumentLinkHandler;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A delete whose read the store answers with no object, rather than an exception.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\BrcDocumentLinkHandler::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BioRequest::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
final class BrcDocumentLinkHandlerEdgesTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;
	private const BIO = '33333333-3333-4333-8333-333333333333';

	/**
	 * A null read is the service's 404: nothing is deleted, mirrored, announced or reported as a failure.
	 *
	 * @return void
	 */
	public function testADeleteOfALinkTheStoreAnswersAsNothingIsTheNotFoundAnswer(): void {
		$store = new RecordsBrcStoreCalls();
		$store->objects[self::BIO] = null;
		$notFound = new JSONResponse(data: ['detail' => 'Not found'], statusCode: 404);

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($store);
		$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '7', 'sourceSchema' => '71']);
		$this->answersOf($zgw)->expects($this->once())->method('notFound')->willReturn($notFound);
		$this->answersOf($zgw)->expects($this->never())->method('storeFailure');
		$this->notificationsOf($zgw)->expects($this->never())->method('deleted');
		$sync = $this->createMock(originalClassName: BrcCrossRegisterSyncInterface::class);
		$sync->expects($this->never())->method('deleteOioByDecisionAndIo');

		$response = (new BrcDocumentLinkHandler(zgwService: $zgw, sync: $sync, logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw)))
			->destroy(request: $this->createMock(originalClassName: IRequest::class), uuid: self::BIO);

		$this->assertSame(expected: $notFound, actual: $response);
		$this->assertSame(expected: [[self::BIO, '7', '71']], actual: $store->callsOf('find'));
		$this->assertSame(expected: [], actual: $store->callsOf('deleteObject'));
	}//end testADeleteOfALinkTheStoreAnswersAsNothingIsTheNotFoundAnswer()
}//end class
