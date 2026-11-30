<?php

/**
 * Own test for ZrcDestroy, the delete path of a zaak or a zaak sub-resource (zrc-005b, zrc-023, C3, C4)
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcCaseRemoval;
use OCA\Dossiq\Controller\Support\ZrcClosedCaseState;
use OCA\Dossiq\Controller\Support\ZrcDestroy;
use OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Scope refusals, the sub-resource delete with its OIO cleanup, and the zaak delete's steps.
 *
 * @covers \OCA\Dossiq\Controller\Support\ZrcDestroy
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class ZrcDestroyTest extends TestCase {

	/**
	 * The shared ZGW service.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface&MockObject $zgw;

	/**
	 * The DRC document links.
	 *
	 * @var ZrcDocumentLinkSync&MockObject
	 */
	private ZrcDocumentLinkSync&MockObject $links;

	/**
	 * The zaak-closed state.
	 *
	 * @var ZrcClosedCaseState&MockObject
	 */
	private ZrcClosedCaseState&MockObject $closed;

	/**
	 * The zaak delete's steps.
	 *
	 * @var ZrcCaseRemoval&MockObject
	 */
	private ZrcCaseRemoval&MockObject $removal;

	/**
	 * The response the denied closure answers.
	 *
	 * @var JSONResponse
	 */
	private JSONResponse $denied;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->links = $this->createMock(originalClassName: ZrcDocumentLinkSync::class);
		$this->closed = $this->createMock(originalClassName: ZrcClosedCaseState::class);
		$this->removal = $this->createMock(originalClassName: ZrcCaseRemoval::class);
		$this->denied = new JSONResponse(data: ['code' => 'permission_denied'], statusCode: Http::STATUS_FORBIDDEN);
	}//end setUp()

	/**
	 * A sub-resource delete without zaken.verwijderen is denied before anything is read or deleted (C3).
	 *
	 * @return void
	 */
	public function testASubResourceWithoutTheDeleteScopeIsDenied(): void {
		$this->zgw->method('consumerHasScope')->willReturn(false);
		$this->zgw->expects($this->never())->method('handleDestroy');
		$this->links->expects($this->never())->method('getZioDataForOioSync');

		$this->assertSame(expected: $this->denied, actual: $this->destroy()->destroy(resource: 'rollen', uuid: 'r-1'));
	}//end testASubResourceWithoutTheDeleteScopeIsDenied()

	/**
	 * A deleted ZaakInformatieObject also deletes its OIO in DRC, with the zaak-closed state passed on (zrc-005b, zrc-007).
	 *
	 * @return void
	 */
	public function testADeletedZioDeletesItsOio(): void {
		$this->zgw->method('consumerHasScope')->willReturn(true);
		$this->links->method('getZioDataForOioSync')->with('zio-1')->willReturn(['zaakUrl' => 'z-url', 'ioUrl' => 'io-url']);
		$this->closed->method('resolveCaseClosedForExisting')->willReturn([true, true]);
		$gone = new JSONResponse(data: null, statusCode: Http::STATUS_NO_CONTENT);
		$this->zgw->expects($this->once())->method('handleDestroy')
			->with($this->anything(), 'zaken', 'zaakinformatieobjecten', 'zio-1', null, true, true)
			->willReturn($gone);
		$this->links->expects($this->once())->method('syncDeleteObjectInformatieObject')->with('z-url', 'io-url');

		$this->assertSame(expected: $gone, actual: $this->destroy()->destroy(resource: 'zaakinformatieobjecten', uuid: 'zio-1'));
	}//end testADeletedZioDeletesItsOio()

	/**
	 * A delete that did not succeed leaves the OIO alone, and other resources read no ZIO data.
	 *
	 * @return void
	 */
	public function testAFailedOrOtherDeleteSyncsNothing(): void {
		$this->zgw->method('consumerHasScope')->willReturn(true);
		$this->closed->method('resolveCaseClosedForExisting')->willReturn([false, true]);
		$this->zgw->method('handleDestroy')->willReturnOnConsecutiveCalls(
			new JSONResponse(data: [], statusCode: Http::STATUS_NOT_FOUND),
			new JSONResponse(data: null, statusCode: Http::STATUS_NO_CONTENT)
		);
		$this->links->expects($this->once())->method('getZioDataForOioSync')->willReturn(['zaakUrl' => 'z', 'ioUrl' => 'i']);
		$this->links->expects($this->never())->method('syncDeleteObjectInformatieObject');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->destroy()->destroy(resource: 'zaakinformatieobjecten', uuid: 'zio-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $this->destroy()->destroy(resource: 'statussen', uuid: 's-1')->getStatus());
	}//end testAFailedOrOtherDeleteSyncsNothing()

	/**
	 * A zaak delete without zaken.verwijderen is denied before the store is touched (C4).
	 *
	 * @return void
	 */
	public function testAZaakWithoutTheDeleteScopeIsDenied(): void {
		$this->zgw->method('consumerHasScope')->willReturn(false);
		$this->zgw->expects($this->never())->method('getObjectService');
		$this->removal->expects($this->never())->method('deleteCaseObject');

		$this->assertSame(expected: $this->denied, actual: $this->destroy()->destroy(resource: 'zaken', uuid: 'z-1'));
	}//end testAZaakWithoutTheDeleteScopeIsDenied()

	/**
	 * Without a store or a mapping the zaak delete answers the service's own response.
	 *
	 * @return void
	 */
	public function testAZaakDeleteWithoutStoreOrMapping(): void {
		$unavailable = new JSONResponse(data: [], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		$unmapped = new JSONResponse(data: [], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		$this->zgw->method('consumerHasScope')->willReturn(true);
		$this->zgw->method('getObjectService')->willReturnOnConsecutiveCalls(null, new \stdClass());
		$this->zgw->method('unavailableResponse')->willReturn($unavailable);
		$this->zgw->method('loadMappingConfig')->with('zaken', 'zaken')->willReturn(null);
		$this->zgw->method('mappingNotFoundResponse')->willReturn($unmapped);
		$this->removal->expects($this->never())->method('storedCaseDeleteRefusal');

		$this->assertSame(expected: $unavailable, actual: $this->destroy()->destroy(resource: 'zaken', uuid: 'z-1'));
		$this->assertSame(expected: $unmapped, actual: $this->destroy()->destroy(resource: 'zaken', uuid: 'z-1'));
	}//end testAZaakDeleteWithoutStoreOrMapping()

	/**
	 * A zaak delete runs its steps in order: refusal check, OIO cleanup, relations, the object, the announcement.
	 *
	 * @return void
	 */
	public function testAZaakDeleteRunsItsSteps(): void {
		$store = new \stdClass();
		$done = new JSONResponse(data: null, statusCode: Http::STATUS_NO_CONTENT);
		$steps = [];
		$this->zgw->method('consumerHasScope')->willReturn(true);
		$this->zgw->method('getObjectService')->willReturn($store);
		$this->zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '1', 'sourceSchema' => '2']);
		$this->removal->method('storedCaseDeleteRefusal')->willReturnCallback(function () use (&$steps) {
			$steps[] = 'refusal';
			return null;
		});
		$this->links->method('syncDeleteOiosBeforeCaseDelete')->with('z-1')->willReturnCallback(function () use (&$steps) {
			$steps[] = 'oio';
			return null;
		});
		$this->removal->method('cleanupRelationsOfDeletedCase')->willReturnCallback(function () use (&$steps): void {
			$steps[] = 'relations';
		});
		$this->removal->method('deleteCaseObject')->with($store, 'z-1')->willReturnCallback(function () use (&$steps) {
			$steps[] = 'object';
			return null;
		});
		$this->removal->method('caseDestroyed')->willReturnCallback(function () use (&$steps, $done) {
			$steps[] = 'announced';
			return $done;
		});

		$this->assertSame(expected: $done, actual: $this->destroy()->destroy(resource: 'zaken', uuid: 'z-1'));
		$this->assertSame(expected: ['refusal', 'oio', 'relations', 'object', 'announced'], actual: $steps);
	}//end testAZaakDeleteRunsItsSteps()

	/**
	 * A refused OIO cleanup or a failed object delete stops the zaak delete with that answer.
	 *
	 * @return void
	 */
	public function testAZaakDeleteStopsAtARefusedStep(): void {
		$oioRefused = new JSONResponse(data: [], statusCode: Http::STATUS_CONFLICT);
		$objectFailed = new JSONResponse(data: [], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		$this->zgw->method('consumerHasScope')->willReturn(true);
		$this->zgw->method('getObjectService')->willReturn(new \stdClass());
		$this->zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '1', 'sourceSchema' => '2']);
		$this->links->method('syncDeleteOiosBeforeCaseDelete')->willReturnOnConsecutiveCalls($oioRefused, null);
		$this->removal->expects($this->once())->method('cleanupRelationsOfDeletedCase');
		$this->removal->method('deleteCaseObject')->willReturn($objectFailed);
		$this->removal->expects($this->never())->method('caseDestroyed');

		$this->assertSame(expected: $oioRefused, actual: $this->destroy()->destroy(resource: 'zaken', uuid: 'z-1'));
		$this->assertSame(expected: $objectFailed, actual: $this->destroy()->destroy(resource: 'zaken', uuid: 'z-1'));
	}//end testAZaakDeleteStopsAtARefusedStep()

	/**
	 * The delete path over this test's collaborators.
	 *
	 * @return ZrcDestroy
	 */
	private function destroy(): ZrcDestroy {
		return new ZrcDestroy(
			zgwService: $this->zgw,
			request: $this->createMock(originalClassName: IRequest::class),
			documentLinks: $this->links,
			closedState: $this->closed,
			caseRemoval: $this->removal,
			denied: fn (): JSONResponse => $this->denied
		);
	}//end destroy()
}//end class
