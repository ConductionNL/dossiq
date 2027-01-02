<?php

/**
 * Unit tests for ZgwResourceOperations: the five ZGW resource operations and their refusals.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ResourceWrite;
use OCA\Dossiq\Service\Zgw\RuleFlags;
use OCA\Dossiq\Service\Zgw\ZgwErrorAnswers;
use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCA\Dossiq\Service\Zgw\ZgwResourceDestroy;
use OCA\Dossiq\Service\Zgw\ZgwResourceList;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperations;
use OCA\Dossiq\Service\Zgw\ZgwResourceParts;
use OCA\Dossiq\Service\Zgw\ZgwResourceShow;
use OCA\Dossiq\Service\Zgw\ZgwResourceWrite;
use OCA\Dossiq\Service\Zgw\ZgwStoredObject;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each operation finds the mapping, refuses without one, and hands the right parts to the right helper.
 *
 * @covers \OCA\Dossiq\Service\Zgw\ZgwResourceOperations
 * @uses   \OCA\Dossiq\Service\Zgw\ResourceRoute
 * @uses   \OCA\Dossiq\Service\Zgw\ResourceWrite
 * @uses   \OCA\Dossiq\Service\Zgw\RuleFlags
 */
class ZgwResourceOperationsTest extends TestCase {

	private const MAPPING = ['sourceSchema' => 'besluit', 'enabled' => true];

	/**
	 * The ZGW service double.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface $zgw;

	/**
	 * The error answers double.
	 *
	 * @var ZgwErrorAnswers&MockObject
	 */
	private ZgwErrorAnswers $errors;

	/**
	 * The parts double.
	 *
	 * @var ZgwResourceParts&MockObject
	 */
	private ZgwResourceParts $parts;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * What the mapping lookup answers.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $mapping = self::MAPPING;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->errors  = $this->createMock(ZgwErrorAnswers::class);
		$this->zgw     = $this->createMock(ZgwServiceInterface::class);
		$this->parts   = $this->createMock(ZgwResourceParts::class);
		$this->request = $this->createMock(IRequest::class);
		$this->zgw->method('errorAnswers')->willReturn($this->errors);
		$this->zgw->method('loadMappingConfig')->willReturnCallback(fn (): ?array => $this->mapping);
	}//end setUp()

	/**
	 * The operations over the doubles.
	 *
	 * @param object|null                $objectService  OpenRegister's object service, or null when absent.
	 * @param DecidiqDecisionStore|null  $besluitStore   The decidiq decision store.
	 * @param DecidiqBesluitRecords|null $besluitRecords The decidiq besluit records.
	 *
	 * @return ZgwResourceOperations
	 */
	private function operations(
		?object $objectService = new \stdClass(),
		?DecidiqDecisionStore $besluitStore = null,
		?DecidiqBesluitRecords $besluitRecords = null,
	): ZgwResourceOperations {
		return new ZgwResourceOperations(
			zgw: $this->zgw,
			parts: $this->parts,
			objectService: $objectService,
			besluitStore: $besluitStore,
			besluitRecords: $besluitRecords,
		);
	}//end operations()

	/**
	 * Records that read beside the mapping or not.
	 *
	 * @param bool $readsBeside Whether they read beside the mapping.
	 *
	 * @return DecidiqBesluitRecords&MockObject
	 */
	private function records(bool $readsBeside): DecidiqBesluitRecords {
		$records = $this->createMock(DecidiqBesluitRecords::class);
		$records->method('readsBeside')->with(self::MAPPING)->willReturn($readsBeside);
		return $records;
	}//end records()

	/**
	 * The rules come from the parts.
	 *
	 * @return void
	 */
	public function testTheRulesComeFromTheParts(): void {
		$rules = $this->createMock(ZgwBusinessRulesService::class);
		$this->parts->method('rules')->willReturn($rules);

		$this->assertSame($rules, $this->operations()->rules());
	}//end testTheRulesComeFromTheParts()

	/**
	 * Without OpenRegister every operation answers unavailable and touches no part.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterEveryOperationIsUnavailable(): void {
		$unavailable = new JSONResponse(['detail' => 'unavailable'], 503);
		$this->errors->method('unavailable')->willReturn($unavailable);
		$this->zgw->method('requestParts')->willReturn($this->createMock(ZgwRequestParts::class));
		$this->parts->expects($this->never())->method($this->anything());
		$ops = $this->operations(objectService: null);

		$this->assertSame($unavailable, $ops->index($this->request, 'zaken', 'zaken'));
		$this->assertSame($unavailable, $ops->create(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken'), null, false));
		$this->assertSame($unavailable, $ops->show($this->request, 'zaken', 'zaken', 'u-1'));
		$this->assertSame($unavailable, $ops->update(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken', uuid: 'u-1'), new RuleFlags(action: 'update', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: false)));
		$this->assertSame($unavailable, $ops->destroy(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken', uuid: 'u-1'), null, null, false));
	}//end testWithoutOpenRegisterEveryOperationIsUnavailable()

	/**
	 * An unknown mapping is refused with the api and resource it asked for.
	 *
	 * @return void
	 */
	public function testAnUnknownMappingIsRefused(): void {
		$this->mapping = null;
		$notFound = new JSONResponse(['detail' => 'no mapping'], 404);
		$this->errors->expects($this->exactly(3))->method('mappingNotFound')->with('zaken', 'rollen')->willReturn($notFound);
		$this->parts->expects($this->never())->method($this->anything());
		$ops = $this->operations();

		$this->assertSame($notFound, $ops->index($this->request, 'zaken', 'rollen'));
		$this->assertSame($notFound, $ops->create(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'rollen'), null, false));
		$this->assertSame($notFound, $ops->show($this->request, 'zaken', 'rollen', 'u-1'));
	}//end testAnUnknownMappingIsRefused()

	/**
	 * The index lists through the lister; decidiq's records only for besluiten/besluiten.
	 *
	 * @return void
	 */
	public function testTheIndexListsWithDecidiqRecordsOnlyForBesluiten(): void {
		$records = $this->records(readsBeside: true);
		$seen = [];
		$lister = $this->createMock(ZgwResourceList::class);
		$lister->method('answer')->willReturnCallback(
			function (ResourceRoute $route, array $mappingConfig, \Closure $records) use (&$seen): JSONResponse {
				$seen[] = [$route->api, $route->resource, $mappingConfig, $records()];
				return new JSONResponse(['results' => []]);
			}
		);
		$this->parts->method('lister')->willReturn($lister);
		$ops = $this->operations(besluitRecords: $records);

		$ops->index($this->request, 'besluiten', 'besluiten');
		$ops->index($this->request, 'besluiten', 'besluitinformatieobjecten');
		$ops->index($this->request, 'zaken', 'besluiten');

		$this->assertSame(
			[
				['besluiten', 'besluiten', self::MAPPING, $records],
				['besluiten', 'besluitinformatieobjecten', self::MAPPING, null],
				['zaken', 'besluiten', self::MAPPING, null],
			],
			$seen
		);
	}//end testTheIndexListsWithDecidiqRecordsOnlyForBesluiten()

	/**
	 * Decidiq's records are used only when present and reading beside the mapping.
	 *
	 * @return void
	 */
	public function testDecidiqBesluitenOnlyWhenTheyReadBesideTheMapping(): void {
		$beside = $this->records(readsBeside: true);

		$this->assertSame($beside, $this->operations(besluitRecords: $beside)->decidiqBesluiten(self::MAPPING));
		$this->assertNull($this->operations(besluitRecords: $this->records(readsBeside: false))->decidiqBesluiten(self::MAPPING));
		$this->assertNull($this->operations()->decidiqBesluiten(self::MAPPING));
	}//end testDecidiqBesluitenOnlyWhenTheyReadBesideTheMapping()

	/**
	 * Create writes a draft with the create flags; the decidiq store only for besluiten that it receives.
	 *
	 * @return void
	 */
	public function testCreateWritesTheDraftWithItsFlags(): void {
		$receiving = $this->createMock(DecidiqDecisionStore::class);
		$receiving->method('receivesNewDecisions')->willReturn(true);
		$closed = $this->createMock(DecidiqDecisionStore::class);
		$closed->method('receivesNewDecisions')->willReturn(false);
		$seen = [];
		$writer = $this->createMock(ZgwResourceWrite::class);
		$writer->method('create')->willReturnCallback(
			function (ResourceWrite $draft, RuleFlags $flags, \Closure $decidiq) use (&$seen): JSONResponse {
				$seen[] = [
					$draft->route->api . '/' . $draft->route->resource,
					$draft->mapping,
					$draft->existing,
					[$flags->action, $flags->parentCaseTypeDraft, $flags->caseClosed, $flags->hasGeforceerd],
					$decidiq(),
				];
				return new JSONResponse([], 201);
			}
		);
		$this->parts->method('writer')->willReturn($writer);

		$answer = $this->operations(besluitStore: $receiving)->create(new ResourceRoute(request: $this->request, api: 'besluiten', resource: 'besluiten'), true, true, false);
		$this->operations(besluitStore: $receiving)->create(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken'), null, false);
		$this->operations(besluitStore: $closed)->create(new ResourceRoute(request: $this->request, api: 'besluiten', resource: 'besluiten'), null, false);
		$this->operations()->create(new ResourceRoute(request: $this->request, api: 'besluiten', resource: 'besluiten'), null, false);

		$this->assertSame(201, $answer->getStatus());
		$this->assertSame(
			[
				['besluiten/besluiten', self::MAPPING, null, ['create', false, true, true], $receiving],
				['zaken/zaken', self::MAPPING, null, ['create', null, null, false], null],
				['besluiten/besluiten', self::MAPPING, null, ['create', null, null, false], null],
				['besluiten/besluiten', self::MAPPING, null, ['create', null, null, false], null],
			],
			$seen
		);
	}//end testCreateWritesTheDraftWithItsFlags()

	/**
	 * Show reads through the reader with the uuid and decidiq's records.
	 *
	 * @return void
	 */
	public function testShowReadsTheObject(): void {
		$records = $this->records(readsBeside: true);
		$shown = new JSONResponse(['uuid' => 'u-1']);
		$reader = $this->createMock(ZgwResourceShow::class);
		$reader->expects($this->once())->method('show')->willReturnCallback(
			function (ResourceRoute $route, array $mappingConfig, ?DecidiqBesluitRecords $given) use ($records, $shown): JSONResponse {
				$this->assertSame('u-1', $route->uuid);
				$this->assertSame(self::MAPPING, $mappingConfig);
				$this->assertSame($records, $given);
				return $shown;
			}
		);
		$this->parts->method('reader')->willReturn($reader);

		$this->assertSame($shown, $this->operations(besluitRecords: $records)->show($this->request, 'besluiten', 'besluiten', 'u-1'));
	}//end testShowReadsTheObject()

	/**
	 * A store that fails while finding decidiq's records answers a store failure naming the object.
	 *
	 * @return void
	 */
	public function testShowAnswersAStoreFailure(): void {
		$records = $this->createMock(DecidiqBesluitRecords::class);
		$failure = new RuntimeException('store down');
		$records->method('readsBeside')->willThrowException($failure);
		$answer = new JSONResponse(['detail' => 'store'], 500);
		$this->errors->expects($this->once())->method('storeFailure')->with($failure, 'ZGW show', 'besluiten u-9')->willReturn($answer);
		$this->parts->expects($this->never())->method('reader');

		$this->assertSame($answer, $this->operations(besluitRecords: $records)->show($this->request, 'besluiten', 'besluiten', 'u-9'));
	}//end testShowAnswersAStoreFailure()

	/**
	 * Update reads the stored object at the path's uuid, then writes with the patch or update flags.
	 *
	 * @return void
	 */
	public function testUpdateWritesOverTheStoredObject(): void {
		$requestParts = $this->createMock(ZgwRequestParts::class);
		$requestParts->method('pathUuid')->with($this->request, 'u-body')->willReturn('u-path');
		$this->zgw->method('requestParts')->willReturn($requestParts);
		$stored = $this->createMock(ZgwStoredObject::class);
		$stored->method('read')->willReturnCallback(
			function (ResourceRoute $route, array $mappingConfig, string $operation, \Closure $records): array {
				$this->assertSame('ZGW update', $operation);
				return ['uuid' => $route->uuid, 'records' => $records()];
			}
		);
		$this->parts->method('storedObject')->willReturn($stored);
		$seen = [];
		$writer = $this->createMock(ZgwResourceWrite::class);
		$writer->method('update')->willReturnCallback(
			function (ResourceWrite $draft, RuleFlags $flags, \Closure $records) use (&$seen): JSONResponse {
				$seen[] = [$draft->route->uuid, $draft->existing, [$flags->action, $flags->parentCaseTypeDraft, $flags->caseClosed, $flags->hasGeforceerd], $records()];
				return new JSONResponse([]);
			}
		);
		$this->parts->method('writer')->willReturn($writer);
		$ops = $this->operations();

		$ops->update(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken', uuid: 'u-body'), new RuleFlags(action: 'patch', parentCaseTypeDraft: true, caseClosed: false, hasGeforceerd: true));
		$ops->update(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken', uuid: 'u-body'), new RuleFlags(action: 'update', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: false));

		$this->assertSame(
			[
				['u-path', ['uuid' => 'u-path', 'records' => null], ['patch', true, false, true], null],
				['u-path', ['uuid' => 'u-path', 'records' => null], ['update', null, null, false], null],
			],
			$seen
		);
	}//end testUpdateWritesOverTheStoredObject()

	/**
	 * An update or delete of an object that cannot be read answers the read's refusal and writes nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectIsNotWritten(): void {
		$requestParts = $this->createMock(ZgwRequestParts::class);
		$requestParts->method('pathUuid')->willReturnArgument(1);
		$this->zgw->method('requestParts')->willReturn($requestParts);
		$missing = new JSONResponse(['detail' => 'not found'], 404);
		$operations = [];
		$stored = $this->createMock(ZgwStoredObject::class);
		$stored->method('read')->willReturnCallback(
			function (ResourceRoute $route, array $mappingConfig, string $operation) use (&$operations, $missing): JSONResponse {
				$operations[] = $operation;
				return $missing;
			}
		);
		$this->parts->method('storedObject')->willReturn($stored);
		$this->parts->expects($this->never())->method('writer');
		$this->parts->expects($this->never())->method('destroyer');
		$ops = $this->operations();

		$this->assertSame($missing, $ops->update(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken', uuid: 'u-1'), new RuleFlags(action: 'update', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: false)));
		$this->assertSame($missing, $ops->destroy(new ResourceRoute(request: $this->request, api: 'zaken', resource: 'zaken', uuid: 'u-1'), null, null, false));
		$this->assertSame(['ZGW update', 'ZGW delete'], $operations);
	}//end testAnUnreadableObjectIsNotWritten()

	/**
	 * Destroy deletes the stored object with the destroy flags.
	 *
	 * @return void
	 */
	public function testDestroyDeletesTheStoredObject(): void {
		$records = $this->records(readsBeside: true);
		$stored = $this->createMock(ZgwStoredObject::class);
		$stored->method('read')->willReturnCallback(
			static fn (ResourceRoute $route, array $mappingConfig, string $operation, \Closure $given): array => ['uuid' => $route->uuid, 'fromDecidiq' => $given() === $records]
		);
		$this->parts->method('storedObject')->willReturn($stored);
		$deleted = new JSONResponse(null, 204);
		$destroyer = $this->createMock(ZgwResourceDestroy::class);
		$destroyer->expects($this->once())->method('destroy')->willReturnCallback(
			function (ResourceWrite $write, RuleFlags $flags) use ($deleted): JSONResponse {
				$this->assertSame(['uuid' => 'u-3', 'fromDecidiq' => true], $write->existing);
				$this->assertSame(self::MAPPING, $write->mapping);
				$this->assertSame(['destroy', false, true, true], [$flags->action, $flags->parentCaseTypeDraft, $flags->caseClosed, $flags->hasGeforceerd]);
				return $deleted;
			}
		);
		$this->parts->method('destroyer')->willReturn($destroyer);

		$this->assertSame($deleted, $this->operations(besluitRecords: $records)->destroy(new ResourceRoute(request: $this->request, api: 'besluiten', resource: 'besluiten', uuid: 'u-3'), false, true, true));
	}//end testDestroyDeletesTheStoredObject()
}//end class
