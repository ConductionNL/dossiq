<?php

/**
 * Own test for ZrcUpdate, the update and patch path of the ZRC API after its refusals (zrc-004b/c, zrc-007)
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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\Support\ZrcJoinAnswer;
use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Controller\Support\ZrcUpdate;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * The handler call with the closed state, and the answer per resource.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcClosedCaseState::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcJoinAnswer::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwParentStateResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
final class ZrcUpdateTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The shared ZGW service.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface&MockObject $zgw;

	/**
	 * The zaak's relevanteAndereZaken.
	 *
	 * @var ZrcRelatedCases&MockObject
	 */
	private ZrcRelatedCases&MockObject $related;

	/**
	 * Fresh collaborators per test; no mapping, so the closed state is unknown and nothing is forced-denied.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->zgw = $this->createMock(ZgwServiceInterface::class);
		$this->zgw->method('loadMappingConfig')->willReturn(null);
		$this->related = $this->createMock(ZrcRelatedCases::class);
	}//end setUp()

	/**
	 * A patch reaches the shared handler as partial, with the closed state passed on (zrc-007).
	 *
	 * @return void
	 */
	public function testAPatchReachesTheHandlerWithTheClosedState(): void {
		$answer = new JSONResponse(data: ['url' => 'x'], statusCode: Http::STATUS_OK);
		$this->resourcesOf($this->zgw)->expects($this->once())->method('update')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'zaken' && $r->resource === 'rollen' && $r->uuid === 'r-1'), true, null, null, true)
			->willReturn($answer);
		$this->related->expects($this->never())->method('applyInboundRelevanteAndereCases');

		$this->assertSame(expected: $answer, actual: $this->update()->applyUpdate(resource: 'rollen', uuid: 'r-1', isPatch: true));
	}//end testAPatchReachesTheHandlerWithTheClosedState()

	/**
	 * A failed update is answered as the handler gave it, without enrichment.
	 *
	 * @return void
	 */
	public function testAFailedUpdateIsNotEnriched(): void {
		$failed = new JSONResponse(data: ['code' => 'invalid'], statusCode: Http::STATUS_BAD_REQUEST);
		$this->resourcesOf($this->zgw)->method('update')->willReturn($failed);
		$this->related->expects($this->never())->method('enrichCaseRelevanteAndereCases');

		$result = $this->update()->applyUpdate(resource: 'zaakinformatieobjecten', uuid: 'z-1', isPatch: false);

		$this->assertSame(expected: $failed, actual: $result);
		$this->assertArrayNotHasKey(key: 'aardRelatieWeergave', array: $result->getData());
	}//end testAFailedUpdateIsNotEnriched()

	/**
	 * An updated join answers its immutable aardRelatieWeergave (zrc-004b/c).
	 *
	 * @return void
	 */
	public function testAnUpdatedJoinAnswersItsRelation(): void {
		$this->resourcesOf($this->zgw)->method('update')->willReturn(new JSONResponse(data: ['url' => 'j'], statusCode: Http::STATUS_OK));

		$result = $this->update()->applyUpdate(resource: 'zaakinformatieobjecten', uuid: 'j-1', isPatch: false);

		$this->assertSame(expected: ZrcJoinAnswer::RELATION_DISPLAY, actual: $result->getData()['aardRelatieWeergave']);
	}//end testAnUpdatedJoinAnswersItsRelation()

	/**
	 * An updated zaak routes the body's related zaken inbound, then re-emits them; a refused relation is the answer.
	 *
	 * @return void
	 */
	public function testAnUpdatedZaakRoutesItsRelatedCases(): void {
		$stored = new JSONResponse(data: ['url' => 'z'], statusCode: Http::STATUS_OK);
		$enriched = new JSONResponse(data: ['url' => 'z', 'relevanteAndereZaken' => []], statusCode: Http::STATUS_OK);
		$refused = new JSONResponse(data: ['code' => 'invalid'], statusCode: Http::STATUS_BAD_REQUEST);
		$this->resourcesOf($this->zgw)->method('update')->willReturn($stored);
		$this->partsOf($this->zgw)->method('body')->willReturn(['relevanteAndereZaken' => []]);
		$this->related->expects($this->exactly(count: 2))->method('applyInboundRelevanteAndereCases')
			->with('z-1', ['relevanteAndereZaken' => []])
			->willReturnOnConsecutiveCalls(null, $refused);
		$this->related->expects($this->once())->method('enrichCaseRelevanteAndereCases')->with($stored)->willReturn($enriched);

		$this->assertSame(expected: $enriched, actual: $this->update()->applyUpdate(resource: 'zaken', uuid: 'z-1', isPatch: false));
		$this->assertSame(expected: $refused, actual: $this->update()->applyUpdate(resource: 'zaken', uuid: 'z-1', isPatch: false));
	}//end testAnUpdatedZaakRoutesItsRelatedCases()

	/**
	 * The update path over this test's collaborators.
	 *
	 * @return ZrcUpdate
	 */
	private function update(): ZrcUpdate {
		return new ZrcUpdate(
			zgwService: $this->zgw,
			request: $this->createMock(IRequest::class),
			relatedCases: $this->related,
			parentState: new ZgwParentStateResolver(zgwMappingService: $this->createMock(ZgwMappingServiceInterface::class), logger: $this->createMock(LoggerInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgw)
		);
	}//end update()
}//end class
