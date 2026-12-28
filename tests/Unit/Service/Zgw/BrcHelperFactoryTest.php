<?php

/**
 * BrcHelperFactory Unit Tests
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
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\BrcCrossRegisterSync;
use OCA\Dossiq\Service\Zgw\BrcDocumentLinkHandler;
use OCA\Dossiq\Service\Zgw\BrcHelperFactory;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each BRC helper the factory builds is the real implementation, wired to the collaborators it was given.
 *
 * @spec exclude Structural factory, no functional requirement.
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\BrcHelperFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BrcCrossRegisterSync::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BrcDocumentLinkHandler::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BioRequest::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
final class BrcHelperFactoryTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;
	/**
	 * The sync reads the store from the given ZGW service and the schema from the given settings.
	 *
	 * Without a zaakbesluit schema it logs the skip on the logger it is given and writes nothing.
	 *
	 * @return void
	 */
	public function testTheSyncUsesTheGivenServiceAndSettings(): void {
		$store = new RecordsBrcStoreCalls();
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('brc-006: case_decision_schema not configured, skipping zaakbesluit sync');

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->bridgeOf($zgw)->expects($this->once())->method('objectService')->willReturn($store);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->expects($this->once())->method('getConfigValue')->with('case_decision_schema')->willReturn('');

		$sync = (new BrcHelperFactory())->brcCrossRegisterSync(zgwService: $zgw, settingsService: $settings, logger: $logger, openRegister: $this->bridgeOf($zgw));

		$this->assertInstanceOf(expected: BrcCrossRegisterSync::class, actual: $sync);
		$sync->syncCaseDecisionToZrc(caseUrl: 'https://nc/zaken/v1/zaken/z', decisionUrl: 'https://nc/besluiten/v1/besluiten/b');
		$this->assertSame(expected: [], actual: $store->calls);
	}//end testTheSyncUsesTheGivenServiceAndSettings()

	/**
	 * The handler stores through the given ZGW service and mirrors the link through the given sync.
	 *
	 * @return void
	 */
	public function testTheHandlerUsesTheGivenServiceAndSync(): void {
		$store = new RecordsBrcStoreCalls();
		$store->saved = ['id' => 'bio-1'];
		$body = ['besluit' => 'https://nc/besluiten/v1/besluiten/b', 'informatieobject' => 'https://nc/documenten/v1/eio/d'];

		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturn(['valid' => true, 'status' => 200, 'detail' => '', 'enrichedBody' => $body]);
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($store);
		$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '7', 'sourceSchema' => '71']);
		$this->partsOf($zgw)->method('body')->willReturn($body);
		$this->resourcesOf($zgw)->method('rules')->willReturn($rules);
		$this->mappingOf($zgw)->method('inboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('inbound')->willReturnArgument(0);
		$this->mappingOf($zgw)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('outbound')->willReturnArgument(0);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://nc/besluiten/v1/besluitinformatieobjecten');

		$sync = $this->createMock(originalClassName: BrcCrossRegisterSyncInterface::class);
		$sync->expects($this->once())->method('createOioInDrc')->with($body['besluit'], $body['informatieobject']);

		$handler = (new BrcHelperFactory())->brcDocumentLinkHandler(zgwService: $zgw, sync: $sync, logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw));
		$response = $handler->create(request: $this->createMock(originalClassName: IRequest::class));

		$this->assertInstanceOf(expected: BrcDocumentLinkHandler::class, actual: $handler);
		$this->assertSame(expected: 201, actual: $response->getStatus());
		$this->assertSame(expected: [['7', '71', $body]], actual: $store->callsOf('saveObject'));
	}//end testTheHandlerUsesTheGivenServiceAndSync()
}//end class
