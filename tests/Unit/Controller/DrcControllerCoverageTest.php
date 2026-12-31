<?php

/**
 * DrcController coverage tests.
 *
 * Covers the branches the contract and golden tests leave out: the scope
 * refusals of every write, the generic create / update for non-EIO resources,
 * indicatieGebruiksrecht maintenance on gebruiksrecht create and delete, the
 * failure paths of create, download, lock and unlock, bestandsdelen
 * enrichment on show, and the chunked upload from refusal to merge.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DrcController;
use OCA\Dossiq\Controller\DrcFileController;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCA\Dossiq\Tests\Support\DrcControllers;

/**
 * The OpenRegister ObjectService surface DrcController calls, without a lock system.
 *
 * Parameter names match the real service: the controller passes named arguments.
 */
interface DrcCoverageObjectServiceStub {
	/**
	 * Stand-in for find().
	 *
	 * @param mixed $id The id.
	 * @param ?ObjectFindOptions $options The options.
	 * @param bool $_rbac The rbac.
	 * @param bool $_multitenancy The multitenancy.
	 *
	 * @return mixed
	 */
	public function find(mixed $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed;

	/**
	 * Stand-in for buildSearchQuery().
	 *
	 * @param array $requestParams The request params.
	 * @param mixed $register The register.
	 * @param mixed $schema The schema.
	 *
	 * @return array
	 */
	public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array;

	/**
	 * Stand-in for searchObjectsPaginated().
	 *
	 * @param array $query The query.
	 *
	 * @return array
	 */
	public function searchObjectsPaginated(array $query): array;

	/**
	 * Stand-in for saveObject().
	 *
	 * @param array $object The object.
	 * @param ObjectSaveOptions $options The options.
	 * @param bool $_rbac The rbac.
	 * @param bool $_multitenancy The multitenancy.
	 *
	 * @return mixed
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): mixed;

	/**
	 * Stand-in for deleteObject().
	 *
	 * @param ObjectDeletion $deletion The deletion.
	 *
	 * @return mixed
	 */
	public function deleteObject(ObjectDeletion $deletion): mixed;

	/**
	 * Stand-in for lockObject().
	 *
	 * @param LockRequest $request The request.
	 * @param bool $advisory The advisory.
	 *
	 * @return mixed
	 */
	public function lockObject(LockRequest $request, bool $advisory = false): mixed;

	/**
	 * Stand-in for unlockObject().
	 *
	 * @param UnlockRequest $request The request.
	 *
	 * @return mixed
	 */
	public function unlockObject(UnlockRequest $request): mixed;
}//end interface

/**
 * The same surface with OpenRegister's dedicated lock table.
 */
interface DrcCoverageLockInfoObjectServiceStub extends DrcCoverageObjectServiceStub {
	/**
	 * Stand-in for getLockInfo().
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array
	 */
	public function getLockInfo(string $uuid): array;
}//end interface

/**
 * A `php://` stream wrapper that serves a fixed request body for `php://input`.
 *
 * Registered only for the duration of one controller call, so the chunk
 * upload can read a raw body under the CLI SAPI.
 */
final class DrcCoverageInputStream {
	/**
	 * The body `php://input` returns.
	 *
	 * @var string
	 */
	public static string $body = '';

	/**
	 * The stream context PHP assigns.
	 *
	 * @var mixed
	 */
	public $context;

	/**
	 * The read position.
	 *
	 * @var int
	 */
	private int $position = 0;

	/**
	 * Stand-in for stream_open().
	 *
	 * @param string $path The path.
	 * @param string $mode The mode.
	 * @param int $options The options.
	 * @param ?string $openedPath The opened path.
	 *
	 * @return bool
	 */
	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		return $path === 'php://input';
	}

	/**
	 * Stand-in for stream_read().
	 *
	 * @param int $count The count.
	 *
	 * @return string
	 */
	public function stream_read(int $count): string {
		$chunk = substr(self::$body, $this->position, $count);
		$this->position += strlen($chunk);
		return $chunk;
	}

	/**
	 * Stand-in for stream_eof().
	 *
	 * @return bool
	 */
	public function stream_eof(): bool {
		return $this->position >= strlen(self::$body);
	}

	/**
	 * Stand-in for stream_stat().
	 *
	 * @return array
	 */
	public function stream_stat(): array {
		return [];
	}
}//end class

/**
 * Coverage tests for DrcController.
 */
#[CoversClass(\OCA\Dossiq\Controller\DrcController::class)]
#[CoversClass(\OCA\Dossiq\Controller\DrcFileController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesTrait(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioRelationLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentDownload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class DrcControllerCoverageTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The ZGW mapping configurations the controller reads; a bare mock until a test sets one.
	 *
	 * @var ZgwMappingService|null
	 */
	private ?ZgwMappingService $mappings = null;

	private const UUID = 'd0000000-1111-2222-3333-444455556666';

	private const GR_UUID = 'a0000000-1111-2222-3333-444455556666';

	private const MAPPING = ['sourceRegister' => '1', 'sourceSchema' => '15'];

	private const CHUNK = 10485760;

	/**
	 * The logger the ZGW service hands out.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * The document (file store) service.
	 *
	 * @var ZgwDocumentService&MockObject
	 */
	private $docs;

	/**
	 * The business rules service.
	 *
	 * @var ZgwBusinessRulesService&MockObject
	 */
	private $rules;

	/**
	 * Set up the shared collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->docs = $this->createMock(ZgwDocumentService::class);
		$this->rules = $this->createMock(ZgwBusinessRulesService::class);
	}//end setUp()

	/**
	 * A ZGW service with an authorised caller.
	 *
	 * @param object|null         $objects The object service, or null when OpenRegister is unwired.
	 * @param array|callable|null $mapping The mapping every resource loads, or a callback per (api, resource).
	 * @param bool                $scoped  Whether the consumer holds the scope asked for.
	 *
	 * @return ZgwService&MockObject
	 */
	private function zgw(?object $objects, array|callable|null $mapping = self::MAPPING, bool $scoped = true): ZgwService {
		$zgw = $this->createMock(ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->authOf($zgw)->method('hasScope')->willReturn($scoped);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($objects);
		$this->resourcesOf($zgw)->method('rules')->willReturn($this->rules);
		if (is_callable($mapping) === true) {
			$zgw->method('loadMappingConfig')->willReturnCallback($mapping);
		} else {
			$zgw->method('loadMappingConfig')->willReturn($mapping);
		}

		return $zgw;
	}//end zgw()

	/**
	 * The controller over a ZGW service.
	 *
	 * @param ZgwService           $zgw    The ZGW service.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return DrcController
	 */
	private function controller(ZgwService $zgw, array $params = []): DrcController {
		return DrcControllers::documents(...$this->controllerArgs(zgw: $zgw, params: $params));
	}//end controller()

	/**
	 * The file routes over a ZGW service (method-decomposition 8dr1).
	 *
	 * @param ZgwService           $zgw    The ZGW service.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return DrcFileController
	 */
	private function files(ZgwService $zgw, array $params = []): DrcFileController {
		return DrcControllers::files(...$this->controllerArgs(zgw: $zgw, params: $params));
	}//end files()

	/**
	 * The request, ZGW service and l10n a Documenten controller is built over.
	 *
	 * @param ZgwService           $zgw    The ZGW service.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{appName: string, request: IRequest, zgwService: ZgwService, l10n: IL10N, documents: ZgwDocumentService, mappings: ZgwMappingService, logger: LoggerInterface, openRegister: OpenRegisterBridge}
	 */
	private function controllerArgs(ZgwService $zgw, array $params): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return ['appName' => 'dossiq', 'request' => $request, 'zgwService' => $zgw, 'l10n' => $l10n, 'documents' => $this->docs, 'mappings' => $this->mappings ?? $this->createMock(ZgwMappingService::class), 'logger' => $this->logger, 'openRegister' => $this->bridgeOf($zgw)];
	}//end controllerArgs()

	/**
	 * An object service stub.
	 *
	 * @param bool $withLockInfo Whether it has OpenRegister's lock table.
	 *
	 * @return DrcCoverageObjectServiceStub&MockObject
	 */
	private function objects(bool $withLockInfo = false): DrcCoverageObjectServiceStub {
		if ($withLockInfo === true) {
			return $this->createMock(DrcCoverageLockInfoObjectServiceStub::class);
		}

		return $this->createMock(DrcCoverageObjectServiceStub::class);
	}//end objects()

	/**
	 * Run a call while `php://input` serves the given body.
	 *
	 * @param string   $body The raw request body.
	 * @param callable $call The call.
	 *
	 * @return mixed What the call returns.
	 */
	private function withInput(string $body, callable $call): mixed {
		DrcCoverageInputStream::$body = $body;
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', DrcCoverageInputStream::class);
		try {
			return $call();
		} finally {
			stream_wrapper_restore('php');
		}
	}//end withInput()

	// ------------------------------------------------------------------
	// Scopes and generic resources
	// ------------------------------------------------------------------

	/**
	 * Create, update and destroy answer 403 naming their scope, and reach no handler.
	 *
	 * @return void
	 */
	public function testEveryWriteWithoutItsScopeIsRefused(): void {
		$zgw = $this->zgw(objects: $this->objects(), scoped: false);
		$this->resourcesOf($zgw)->expects($this->never())->method('create');
		$this->resourcesOf($zgw)->expects($this->never())->method('update');
		$this->resourcesOf($zgw)->expects($this->never())->method('destroy');
		$controller = $this->controller(zgw: $zgw);

		$cases = [
			'documenten.aanmaken' => $controller->create(resource: 'enkelvoudiginformatieobjecten'),
			'documenten.bijwerken' => $controller->update(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID),
			'documenten.verwijderen' => $controller->destroy(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID),
		];

		foreach ($cases as $scope => $response) {
			$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
			$this->assertSame(expected: 'Scope ' . $scope . ' is required for this operation.', actual: $response->getData()['detail']);
		}
	}//end testEveryWriteWithoutItsScopeIsRefused()

	/**
	 * Other resources go to the generic create and full update unchanged.
	 *
	 * @return void
	 */
	public function testOtherResourcesUseTheGenericCreateAndUpdate(): void {
		$zgw = $this->zgw(objects: $this->objects());
		$created = new JSONResponse(data: ['url' => 'x'], statusCode: Http::STATUS_CREATED);
		$updated = new JSONResponse(data: ['url' => 'y']);
		$this->resourcesOf($zgw)->expects($this->once())->method('create')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'objectinformatieobjecten'))
			->willReturn($created);
		$this->resourcesOf($zgw)->expects($this->once())->method('update')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'verzendingen' && $r->uuid === self::UUID), false)
			->willReturn($updated);
		$controller = $this->controller(zgw: $zgw);

		$this->assertSame(expected: $created, actual: $controller->create(resource: 'objectinformatieobjecten'));
		$this->assertSame(expected: $updated, actual: $controller->update(resource: 'verzendingen', uuid: self::UUID));
	}//end testOtherResourcesUseTheGenericCreateAndUpdate()

	// ------------------------------------------------------------------
	// Gebruiksrechten: indicatieGebruiksrecht
	// ------------------------------------------------------------------

	/**
	 * A created gebruiksrecht sets indicatieGebruiksrecht on its document, saving the whole object.
	 *
	 * @return void
	 */
	public function testCreatingAGebruiksrechtMarksItsDocument(): void {
		$objects = $this->objects();
		$objects->expects($this->once())->method('find')
			->with(self::UUID, $this->callback(callback: static fn (ObjectFindOptions $o): bool => $o->register === '1' && $o->schema === '15'))
			->willReturn(['id' => self::UUID, '@self' => ['id' => self::UUID], 'organisation' => 'org', 'title' => 'Besluit']);
		$objects->expects($this->once())->method('saveObject')
			->with(
				['title' => 'Besluit', 'usageRightsIndication' => true],
				$this->callback(callback: static fn (ObjectSaveOptions $o): bool => $o->uuid === self::UUID && $o->target->schema === '15')
			)
			->willReturnArgument(0);
		$zgw = $this->zgw(objects: $objects);
		$created = new JSONResponse(
			data: ['informatieobject' => 'https://drc.example/enkelvoudiginformatieobjecten/' . self::UUID],
			statusCode: Http::STATUS_CREATED
		);
		$this->resourcesOf($zgw)->expects($this->once())->method('create')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'gebruiksrechten'))
			->willReturn($created);

		$this->assertSame(expected: $created, actual: $this->controller(zgw: $zgw)->create(resource: 'gebruiksrechten'));
	}//end testCreatingAGebruiksrechtMarksItsDocument()

	/**
	 * Data provider: created gebruiksrechten whose document cannot be marked.
	 *
	 * @return array<string, array{0: mixed, 1: bool, 2: bool}>
	 */
	public static function unmarkableGebruiksrechtProvider(): array {
		$url = 'https://drc.example/enkelvoudiginformatieobjecten/' . self::UUID;
		return [
			'non-array body' => ['created', true, true],
			'no informatieobject' => [['omschrijving' => 'x'], true, true],
			'url without a uuid' => [['informatieobject' => 'https://drc.example/eio/none'], true, true],
			'OpenRegister unwired' => [['informatieobject' => $url], false, true],
			'no EIO mapping' => [['informatieobject' => $url], true, false],
		];
	}//end unmarkableGebruiksrechtProvider()

	/**
	 * A gebruiksrecht create that cannot reach its document still answers the create, writing nothing.
	 *
	 * @param mixed $data        The created response body.
	 * @param bool  $wired       Whether OpenRegister is wired.
	 * @param bool  $withMapping Whether the EIO mapping exists.
	 *
	 * @return void
	 */
	#[DataProvider('unmarkableGebruiksrechtProvider')]
	public function testAGebruiksrechtCreateThatCannotMarkItsDocumentWritesNothing(mixed $data, bool $wired, bool $withMapping): void {
		$objects = $this->objects();
		$objects->expects($this->never())->method('find');
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(
			objects: match ($wired) {
				true => $objects,
				default => null,
			},
			mapping: match ($withMapping) {
				true => self::MAPPING,
				default => null,
			}
		);
		$created = new JSONResponse(data: $data, statusCode: Http::STATUS_CREATED);
		$this->resourcesOf($zgw)->method('create')->willReturn($created);

		$this->assertSame(expected: $created, actual: $this->controller(zgw: $zgw)->create(resource: 'gebruiksrechten'));
	}//end testAGebruiksrechtCreateThatCannotMarkItsDocumentWritesNothing()

	/**
	 * A failed write of the indication is logged as a warning and the create still answers 201.
	 *
	 * @return void
	 */
	public function testAFailedIndicationWriteOnCreateIsAWarning(): void {
		$objects = $this->objects();
		$objects->method('find')->willThrowException(new RuntimeException('gone'));
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->resourcesOf($zgw)->method('create')->willReturn(
			new JSONResponse(data: ['informatieobject' => 'https://drc.example/eio/' . self::UUID], statusCode: Http::STATUS_CREATED)
		);
		$this->logger->expects($this->once())->method('warning')->with('drc-006: Failed to set indicatieGebruiksrecht: gone');

		$response = $this->controller(zgw: $zgw)->create(resource: 'gebruiksrechten');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
	}//end testAFailedIndicationWriteOnCreateIsAWarning()

	/**
	 * Data provider: gebruiksrecht deletes whose document cannot be resolved.
	 *
	 * @return array<string, array{0: bool, 1: bool, 2: mixed}>
	 */
	public static function unresolvableGebruiksrechtProvider(): array {
		return [
			'OpenRegister unwired' => [false, true, null],
			'no gebruiksrechten mapping' => [true, false, null],
			'gebruiksrecht not found' => [true, true, new RuntimeException('not found')],
			'document reference without uuid' => [true, true, ['document' => 'https://drc.example/eio/none']],
		];
	}//end unresolvableGebruiksrechtProvider()

	/**
	 * Deleting a gebruiksrecht whose document cannot be resolved deletes it and touches nothing else.
	 *
	 * @param bool  $wired       Whether OpenRegister is wired.
	 * @param bool  $withMapping Whether the gebruiksrechten mapping exists.
	 * @param mixed $found       What find() answers, or the exception it throws.
	 *
	 * @return void
	 */
	#[DataProvider('unresolvableGebruiksrechtProvider')]
	public function testDeletingAGebruiksrechtWithoutAResolvableDocumentOnlyDeletes(bool $wired, bool $withMapping, mixed $found): void {
		$objects = $this->objects();
		if ($found instanceof \Throwable) {
			$objects->method('find')->willThrowException($found);
		} else {
			$objects->method('find')->willReturn($found);
		}

		$objects->expects($this->never())->method('buildSearchQuery');
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(
			objects: match ($wired) {
				true => $objects,
				default => null,
			},
			mapping: match ($withMapping) {
				true => self::MAPPING,
				default => null,
			}
		);
		$deleted = new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
		$this->resourcesOf($zgw)->expects($this->once())->method('destroy')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'gebruiksrechten' && $r->uuid === self::GR_UUID))
			->willReturn($deleted);

		$this->assertSame(expected: $deleted, actual: $this->controller(zgw: $zgw)->destroy(resource: 'gebruiksrechten', uuid: self::GR_UUID));
	}//end testDeletingAGebruiksrechtWithoutAResolvableDocumentOnlyDeletes()

	/**
	 * When OpenRegister or the mapping disappears between resolving and counting, nothing is cleared.
	 *
	 * @return void
	 */
	public function testTheIndicationCheckStopsWithoutObjectServiceOrMapping(): void {
		// OpenRegister answers the lookup, then is gone for the count.
		$objects = $this->objects();
		$objects->method('find')->willReturn(['document' => 'https://drc.example/eio/' . self::UUID]);
		$objects->expects($this->never())->method('buildSearchQuery');
		$zgw = $this->createMock(ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->authOf($zgw)->method('hasScope')->willReturn(true);
		$this->bridgeOf($zgw)->method('objectService')->willReturnOnConsecutiveCalls($objects, null);
		$zgw->method('loadMappingConfig')->willReturn(self::MAPPING);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->assertSame(
			expected: Http::STATUS_NO_CONTENT,
			actual: $this->controller(zgw: $zgw)->destroy(resource: 'gebruiksrechten', uuid: self::GR_UUID)->getStatus()
		);

		// The gebruiksrechten mapping answers the lookup, then is gone for the count.
		$calls = 0;
		$zgw = $this->zgw(
			objects: $objects,
			mapping: static function () use (&$calls): ?array {
				$calls++;
				return match ($calls) {
					1 => self::MAPPING,
					default => null,
				};
			}
		);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->assertSame(
			expected: Http::STATUS_NO_CONTENT,
			actual: $this->controller(zgw: $zgw)->destroy(resource: 'gebruiksrechten', uuid: self::GR_UUID)->getStatus()
		);
		$this->assertSame(expected: 2, actual: $calls);
	}//end testTheIndicationCheckStopsWithoutObjectServiceOrMapping()

	/**
	 * A failing count of the remaining gebruiksrechten is a warning and clears nothing.
	 *
	 * @return void
	 */
	public function testAFailingCountOfRemainingGebruiksrechtenIsAWarning(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturn(['informatieobject' => 'https://drc.example/eio/' . self::UUID]);
		$objects->method('buildSearchQuery')->willThrowException(new RuntimeException('index down'));
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->logger->expects($this->once())->method('warning')
			->with('drc-006: Failed to check remaining gebruiksrechten: index down');

		$response = $this->controller(zgw: $zgw)->destroy(resource: 'gebruiksrechten', uuid: self::GR_UUID);

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testAFailingCountOfRemainingGebruiksrechtenIsAWarning()

	/**
	 * When the last gebruiksrecht went but its document cannot be read, the failed clear is a warning.
	 *
	 * @return void
	 */
	public function testAFailedClearOfTheIndicationIsAWarning(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturnCallback(
			static function (mixed $id): array {
				if ($id === self::GR_UUID) {
					return ['document' => 'https://drc.example/eio/' . self::UUID];
				}

				throw new RuntimeException('document unreadable');
			}
		);
		$objects->expects($this->once())->method('buildSearchQuery')
			->with(['document' => self::UUID, '_limit' => 1], 1, 15)
			->willReturn(['q' => 1]);
		$objects->method('searchObjectsPaginated')->willReturn(['total' => 0, 'results' => []]);
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->logger->expects($this->once())->method('warning')
			->with('drc-006: Failed to clear indicatieGebruiksrecht: document unreadable');

		$response = $this->controller(zgw: $zgw)->destroy(resource: 'gebruiksrechten', uuid: self::GR_UUID);

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testAFailedClearOfTheIndicationIsAWarning()

	// ------------------------------------------------------------------
	// EIO delete
	// ------------------------------------------------------------------

	/**
	 * Without OpenRegister the EIO delete runs the generic delete and skips relations, cascade and files.
	 *
	 * @return void
	 */
	public function testDeletingAnEioWithoutOpenRegisterOnlyDeletes(): void {
		$zgw = $this->zgw(objects: null);
		$deleted = new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
		$this->resourcesOf($zgw)->expects($this->once())->method('destroy')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'enkelvoudiginformatieobjecten' && $r->uuid === self::UUID))
			->willReturn($deleted);
		$this->docs->expects($this->never())->method($this->anything());

		$this->assertSame(expected: $deleted, actual: $this->controller(zgw: $zgw)->destroy(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID));
	}//end testDeletingAnEioWithoutOpenRegisterOnlyDeletes()

	/**
	 * A failed file cleanup after a delete is a warning, and the delete still answers 204.
	 *
	 * @return void
	 */
	public function testAFailedFileCleanupAfterDeleteIsAWarning(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturn(['id' => self::UUID]);
		$objects->expects($this->never())->method('buildSearchQuery');
		$zgw = $this->zgw(
			objects: $objects,
			mapping: static fn (string $api, string $resource): ?array => match ($resource) {
				'enkelvoudiginformatieobjecten' => self::MAPPING,
				default => null,
			}
		);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$failure = new RuntimeException('disk full');
		$this->docs->expects($this->once())->method('deleteFiles')->with(self::UUID)->willThrowException($failure);
		$this->logger->expects($this->once())->method('warning')
			->with('DRC file cleanup failed: disk full', ['exception' => $failure]);

		$response = $this->controller(zgw: $zgw)->destroy(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testAFailedFileCleanupAfterDeleteIsAWarning()

	/**
	 * A gebruiksrechten mapping with no searchable register leaves orphans, and says so.
	 *
	 * @return void
	 */
	public function testAnUnsearchableGebruiksrechtenMappingIsLoggedOnCascade(): void {
		$objects = $this->objects();
		$objects->method('find')->willThrowException(new RuntimeException('no file'));
		$objects->expects($this->never())->method('buildSearchQuery');
		$zgw = $this->zgw(
			objects: $objects,
			mapping: static fn (string $api, string $resource): ?array => match ($resource) {
				'enkelvoudiginformatieobjecten' => self::MAPPING,
				'gebruiksrechten' => ['sourceRegister' => 'documenten', 'sourceSchema' => ''],
				default => null,
			}
		);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->docs->expects($this->never())->method('deleteFiles');
		$this->logger->expects($this->once())->method('error')->with(
			'drc-008: gebruiksrechten mapping has no searchable register/schema, so the gebruiksrechten of '
			. self::UUID . ' are being left behind as orphans'
		);

		$response = $this->controller(zgw: $zgw)->destroy(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testAnUnsearchableGebruiksrechtenMappingIsLoggedOnCascade()

	/**
	 * A failing cascade search is a warning, and the delete still answers 204.
	 *
	 * @return void
	 */
	public function testAFailingCascadeIsAWarning(): void {
		$objects = $this->objects();
		$objects->method('find')->willThrowException(new RuntimeException('no file'));
		$objects->expects($this->once())->method('buildSearchQuery')
			->with(['document' => '%' . self::UUID . '%', '_limit' => 100], 1, 15)
			->willThrowException(new RuntimeException('search down'));
		$objects->expects($this->never())->method('deleteObject');
		$zgw = $this->zgw(
			objects: $objects,
			mapping: static fn (string $api, string $resource): ?array => match ($resource) {
				'enkelvoudiginformatieobjecten', 'gebruiksrechten' => self::MAPPING,
				default => null,
			}
		);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->logger->expects($this->once())->method('warning')
			->with('drc-008: Failed to cascade delete gebruiksrechten for EIO ' . self::UUID . ': search down');

		$response = $this->controller(zgw: $zgw)->destroy(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testAFailingCascadeIsAWarning()

	// ------------------------------------------------------------------
	// EIO create
	// ------------------------------------------------------------------

	/**
	 * The EIO create answers the service's 503 without OpenRegister and its 404 without a mapping.
	 *
	 * @return void
	 */
	public function testEioCreateWithoutObjectServiceOrMapping(): void {
		$unavailable = new JSONResponse(data: ['detail' => 'unavailable'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		$zgw = $this->zgw(objects: null);
		$this->answersOf($zgw)->method('unavailable')->willReturn($unavailable);
		$this->assertSame(expected: $unavailable, actual: $this->controller(zgw: $zgw)->create(resource: 'enkelvoudiginformatieobjecten'));

		$notMapped = new JSONResponse(data: ['detail' => 'no mapping'], statusCode: Http::STATUS_NOT_FOUND);
		$zgw = $this->zgw(objects: $this->objects(), mapping: null);
		$this->answersOf($zgw)->expects($this->once())->method('mappingNotFound')
			->with('documenten', 'enkelvoudiginformatieobjecten')
			->willReturn($notMapped);
		$this->assertSame(expected: $notMapped, actual: $this->controller(zgw: $zgw)->create(resource: 'enkelvoudiginformatieobjecten'));
	}//end testEioCreateWithoutObjectServiceOrMapping()

	/**
	 * A body that breaks the create rules answers the validation error with the rule's status, saving nothing.
	 *
	 * @return void
	 */
	public function testEioCreateRefusedByTheRulesAnswersTheValidationError(): void {
		$objects = $this->objects();
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->partsOf($zgw)->method('body')->willReturn(['titel' => '']);
		$ruleResult = ['valid' => false, 'status' => Http::STATUS_BAD_REQUEST, 'detail' => 'titel'];
		$this->rules->expects($this->once())->method('validate')
			->with(ZgwWriteCheckArguments::startsWith('documenten', 'enkelvoudiginformatieobjecten', 'create', ['titel' => ''], null, $objects, self::MAPPING))
			->willReturn($ruleResult);
		$this->answersOf($zgw)->expects($this->once())->method('validationError')->with($ruleResult)
			->willReturn(['invalidParams' => [['name' => 'titel']]]);

		$response = $this->controller(zgw: $zgw)->create(resource: 'enkelvoudiginformatieobjecten');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['invalidParams' => [['name' => 'titel']]], actual: $response->getData());
	}//end testEioCreateRefusedByTheRulesAnswersTheValidationError()

	/**
	 * A failure while creating is logged and answered 400 with its message.
	 *
	 * @return void
	 */
	public function testEioCreateFailureIsALogged400(): void {
		$zgw = $this->zgw(objects: $this->objects());
		$failure = new RuntimeException('body unreadable');
		$this->partsOf($zgw)->method('body')->willThrowException($failure);
		$this->logger->expects($this->once())->method('error')
			->with('DRC create error: body unreadable', ['exception' => $failure]);

		$response = $this->controller(zgw: $zgw)->create(resource: 'enkelvoudiginformatieobjecten');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'body unreadable'], actual: $response->getData());
	}//end testEioCreateFailureIsALogged400()

	/**
	 * A document saved with an empty file name stores its inhoud as `document`.
	 *
	 * @return void
	 */
	public function testEioCreateStoresInhoudUnderTheDefaultNameWhenTheFileNameIsEmpty(): void {
		$objects = $this->objects();
		$objects->expects($this->once())->method('saveObject')
			->with(['title' => 'Brief'])
			->willReturn(['id' => self::UUID, 'fileName' => '', 'fileSize' => 5, 'fileId' => 7]);
		$zgw = $this->zgw(objects: $objects);
		$this->partsOf($zgw)->method('body')->willReturn(['titel' => 'Brief', 'inhoud' => 'aGVsbG8=']);
		$this->rules->method('validate')->willReturn(['valid' => true, 'enrichedBody' => ['titel' => 'Brief', 'inhoud' => 'aGVsbG8=']]);
		$this->mappingOf($zgw)->method('inbound')->willReturn(['title' => 'Brief', 'content' => 'aGVsbG8=']);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://drc.example/eio');
		$this->mappingOf($zgw)->method('outbound')->willReturn(['titel' => 'Brief']);
		$this->docs->expects($this->once())->method('storeBase64')->with(self::UUID, 'document', 'aGVsbG8=')->willReturn(5);
		$this->docs->expects($this->once())->method('getFileId')->with(self::UUID, 'document')->willReturn(7);
		$this->notificationsOf($zgw)->expects($this->once())->method('publish')
			->with('documenten', 'enkelvoudiginformatieobjecten', 'https://drc.example/eio/' . self::UUID, 'create');

		$response = $this->controller(zgw: $zgw)->create(resource: 'enkelvoudiginformatieobjecten');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['titel' => 'Brief', 'bestandsdelen' => []], actual: $response->getData());
	}//end testEioCreateStoresInhoudUnderTheDefaultNameWhenTheFileNameIsEmpty()

	// ------------------------------------------------------------------
	// Show: bestandsdelen enrichment
	// ------------------------------------------------------------------

	/**
	 * Data provider: stored fileParts and the bestandsdelen show adds.
	 *
	 * @return array<string, array{0: mixed, 1: list<array<string, mixed>>}>
	 */
	public static function filePartsProvider(): array {
		$base = 'https://drc.example/bestandsdelen/' . self::UUID . '?volgnummer=';
		$two = [
			['url' => $base . '1', 'sequenceNumber' => 1, 'size' => self::CHUNK, 'lock' => ''],
			['url' => $base . '2', 'sequenceNumber' => 2, 'size' => 100, 'lock' => ''],
		];
		return [
			'pending as JSON' => [json_encode(['pending' => true, 'totalParts' => 2, 'fileSize' => self::CHUNK + 100]), $two],
			'pending as array' => [['pending' => true, 'totalParts' => 2, 'fileSize' => self::CHUNK + 100], $two],
			'not pending' => [['pending' => false, 'totalParts' => 2], []],
			'unparseable JSON' => ['{not json', []],
			'neither string nor array' => [42, []],
		];
	}//end filePartsProvider()

	/**
	 * Show adds the bestandsdelen of a pending chunked upload, and an empty list otherwise.
	 *
	 * @param mixed                            $fileParts The stored fileParts.
	 * @param list<array<string, mixed>> $expected  The bestandsdelen.
	 *
	 * @return void
	 */
	#[DataProvider('filePartsProvider')]
	public function testShowAddsTheBestandsdelenOfAPendingUpload(mixed $fileParts, array $expected): void {
		$objects = $this->objects();
		$objects->expects($this->once())->method('find')
			->with(self::UUID, $this->isInstanceOf(className: ObjectFindOptions::class))
			->willReturn(['id' => self::UUID, 'fileParts' => $fileParts]);
		$zgw = $this->zgw(objects: $objects);
		$this->resourcesOf($zgw)->method('show')->willReturn(new JSONResponse(data: ['titel' => 'Brief']));
		$this->partsOf($zgw)->method('baseUrl')->with($this->anything(), 'documenten', 'bestandsdelen')->willReturn('https://drc.example/bestandsdelen');

		$response = $this->controller(zgw: $zgw)->show(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['titel' => 'Brief', 'bestandsdelen' => $expected], actual: $response->getData());
	}//end testShowAddsTheBestandsdelenOfAPendingUpload()

	/**
	 * Without a mapping, or with a non-array body, show answers the response untouched.
	 *
	 * @return void
	 */
	public function testShowLeavesTheResponseWithoutMappingOrArrayBody(): void {
		$objects = $this->objects();
		$objects->expects($this->never())->method('find');
		$zgw = $this->zgw(objects: $objects, mapping: null);
		$this->resourcesOf($zgw)->method('show')->willReturn(new JSONResponse(data: ['titel' => 'Brief']));
		$response = $this->controller(zgw: $zgw)->show(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID);
		$this->assertSame(expected: ['titel' => 'Brief'], actual: $response->getData());

		$objects = $this->objects();
		$objects->expects($this->once())->method('find')->willReturn(['fileParts' => '']);
		$zgw = $this->zgw(objects: $objects);
		$this->resourcesOf($zgw)->method('show')->willReturn(new JSONResponse(data: 'plain'));
		$response = $this->controller(zgw: $zgw)->show(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID);
		$this->assertSame(expected: 'plain', actual: $response->getData());
	}//end testShowLeavesTheResponseWithoutMappingOrArrayBody()

	// ------------------------------------------------------------------
	// Download
	// ------------------------------------------------------------------

	/**
	 * A stored file downloads with its name and format.
	 *
	 * @return void
	 */
	public function testDownloadStreamsTheStoredFile(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturn(['id' => self::UUID, 'fileName' => 'brief.pdf', 'format' => 'application/pdf']);
		$zgw = $this->zgw(objects: $objects);
		$mappings = $this->createMock(ZgwMappingService::class);
		$mappings->method('getMapping')->with('enkelvoudiginformatieobject')->willReturn(self::MAPPING);
		$this->mappings = $mappings;
		$this->docs->method('fileExists')->with(self::UUID, 'brief.pdf')->willReturn(true);
		$this->docs->expects($this->once())->method('getContent')->with(self::UUID, 'brief.pdf')->willReturn('%PDF-1.7');

		$response = $this->files(zgw: $zgw)->download(uuid: self::UUID);

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: '%PDF-1.7', actual: $response->render());
		$this->assertSame(expected: 'application/pdf', actual: $response->getHeaders()['Content-Type']);
		$this->assertStringContainsString(needle: 'brief.pdf', haystack: $response->getHeaders()['Content-Disposition']);
	}//end testDownloadStreamsTheStoredFile()

	/**
	 * A failing lookup answers 404 Not found and is logged, never leaking the cause.
	 *
	 * @return void
	 */
	public function testAFailingDownloadIsALogged404(): void {
		$objects = $this->objects();
		$failure = new RuntimeException('db secret');
		$objects->method('find')->willThrowException($failure);
		$zgw = $this->zgw(objects: $objects);
		$mappings = $this->createMock(ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(self::MAPPING);
		$this->mappings = $mappings;
		$this->logger->expects($this->once())->method('error')
			->with('DRC download error: db secret', ['exception' => $failure]);

		$response = $this->files(zgw: $zgw)->download(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Not found'], actual: $response->getData());
	}//end testAFailingDownloadIsALogged404()

	// ------------------------------------------------------------------
	// Lock
	// ------------------------------------------------------------------

	/**
	 * Without an EIO mapping a failing lock has no fallback and answers 400 with the cause.
	 *
	 * @return void
	 */
	public function testALockWithoutMappingThatFailsAnswersTheCause(): void {
		$objects = $this->objects();
		$objects->expects($this->never())->method('find');
		$objects->expects($this->once())->method('lockObject')
			->with($this->callback(callback: static fn (LockRequest $r): bool => $r->identifier === self::UUID))
			->willThrowException(new RuntimeException('no user session'));
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects, mapping: null);

		$response = $this->files(zgw: $zgw)->lock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'no user session'], actual: $response->getData());
	}//end testALockWithoutMappingThatFailsAnswersTheCause()

	/**
	 * An unreadable document counts as unlocked; a lockId that cannot be stored is a warning, and the lock still answers.
	 *
	 * @return void
	 */
	public function testALockIdThatCannotBeStoredIsAWarning(): void {
		$objects = $this->objects();
		$objects->expects($this->exactly(count: 2))->method('find')->willThrowException(new RuntimeException(message: 'unreadable'));
		$objects->expects($this->once())->method('lockObject');
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->logger->expects($this->once())->method('warning')
			->with('DRC: Failed to store lockId in data blob: unreadable');

		$response = $this->files(zgw: $zgw)->lock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{32}$/', string: $response->getData()['lock']);
	}//end testALockIdThatCannotBeStoredIsAWarning()

	/**
	 * A lock table that throws falls back to the data blob.
	 *
	 * @return void
	 */
	public function testALockTableThatThrowsFallsBackToTheDataBlob(): void {
		$objects = $this->objects(withLockInfo: true);
		$objects->expects($this->once())->method('getLockInfo')->with(self::UUID)->willThrowException(new RuntimeException('no table'));
		$objects->method('find')->willReturn(['id' => self::UUID, 'lockId' => 'blob-lock']);
		$objects->expects($this->never())->method('lockObject');

		$response = $this->files(zgw: $this->zgw(objects: $objects))->lock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Document is already locked.'], actual: $response->getData());
	}//end testALockTableThatThrowsFallsBackToTheDataBlob()

	// ------------------------------------------------------------------
	// Unlock
	// ------------------------------------------------------------------

	/**
	 * An unlock without a lockId and without the forcing scope is refused with its own sentence.
	 *
	 * @return void
	 */
	public function testAnUnlockWithoutLockIdOrForcingScopeIsRefused(): void {
		$objects = $this->objects(withLockInfo: true);
		$objects->method('getLockInfo')->willReturn(['lock_id' => 'L1']);
		$objects->expects($this->never())->method('unlockObject');
		$zgw = $this->zgw(objects: $objects, scoped: false);
		$this->partsOf($zgw)->method('body')->willReturn([]);

		$response = $this->files(zgw: $zgw)->unlock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$detail = 'Forced unlocking is not allowed without the correct scope.';
		$this->assertSame(
			expected: ['detail' => $detail, 'invalidParams' => [['name' => 'nonFieldErrors', 'code' => 'incorrect-lock-id', 'reason' => $detail]]],
			actual: $response->getData()
		);
	}//end testAnUnlockWithoutLockIdOrForcingScopeIsRefused()

	/**
	 * A failing unlock whose mapping has gone answers 400 with the original cause.
	 *
	 * @return void
	 */
	public function testAFailingUnlockWithoutMappingForTheFallbackAnswersTheCause(): void {
		$objects = $this->objects(withLockInfo: true);
		$objects->method('getLockInfo')->willReturn(['lock_id' => 'L1']);
		$objects->expects($this->once())->method('unlockObject')
			->with($this->callback(callback: static fn (UnlockRequest $r): bool => $r->identifier === self::UUID))
			->willThrowException(new RuntimeException('no user session'));
		$objects->expects($this->never())->method('saveObject');
		$calls = 0;
		$zgw = $this->zgw(
			objects: $objects,
			mapping: static function () use (&$calls): ?array {
				$calls++;
				return match ($calls) {
					1 => self::MAPPING,
					default => null,
				};
			}
		);
		$this->partsOf($zgw)->method('body')->willReturn(['lock' => 'L1']);

		$response = $this->files(zgw: $zgw)->unlock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'no user session'], actual: $response->getData());
	}//end testAFailingUnlockWithoutMappingForTheFallbackAnswersTheCause()

	/**
	 * When the unlock fallback cannot read the document either, it is logged and answered 400.
	 *
	 * @return void
	 */
	public function testAFailingUnlockFallbackIsALogged400(): void {
		$objects = $this->objects(withLockInfo: true);
		$objects->method('getLockInfo')->willReturn(['lock_id' => 'L1']);
		$objects->method('unlockObject')->willThrowException(new RuntimeException('no user session'));
		$failure = new RuntimeException('document unreadable');
		$objects->method('find')->willThrowException($failure);
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->partsOf($zgw)->method('body')->willReturn(['lock' => 'L1']);
		$this->logger->expects($this->once())->method('error')
			->with('DRC unlock fallback error: document unreadable', ['exception' => $failure]);

		$response = $this->files(zgw: $zgw)->unlock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'document unreadable'], actual: $response->getData());
	}//end testAFailingUnlockFallbackIsALogged400()

	/**
	 * A lockId that cannot be cleared from the data blob is a warning, and the unlock still answers 204.
	 *
	 * @return void
	 */
	public function testALockIdThatCannotBeClearedIsAWarning(): void {
		$objects = $this->objects(withLockInfo: true);
		$objects->method('getLockInfo')->willReturn(['lock_id' => 'L1']);
		$objects->expects($this->once())->method('unlockObject');
		$objects->method('find')->willThrowException(new RuntimeException('document unreadable'));
		$objects->expects($this->never())->method('saveObject');
		$zgw = $this->zgw(objects: $objects);
		$this->partsOf($zgw)->method('body')->willReturn(['lock' => 'L1']);
		$this->logger->expects($this->once())->method('warning')
			->with('DRC: Failed to clear lockId in data blob: document unreadable');

		$response = $this->files(zgw: $zgw)->unlock(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testALockIdThatCannotBeClearedIsAWarning()

	// ------------------------------------------------------------------
	// Chunked upload
	// ------------------------------------------------------------------

	/**
	 * A failing chunk upload is logged and answered 400 with its message.
	 *
	 * @return void
	 */
	public function testAFailingChunkUploadIsALogged400(): void {
		$objects = $this->objects();
		$failure = new RuntimeException('document gone');
		$objects->method('find')->willThrowException($failure);
		$this->logger->expects($this->once())->method('error')
			->with('DRC chunk upload error: document gone', ['exception' => $failure]);

		$response = $this->files(zgw: $this->zgw(objects: $objects))->uploadChunk(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'document gone'], actual: $response->getData());
	}//end testAFailingChunkUploadIsALogged400()

	/**
	 * A pending upload of zero parts is an invalid chunk configuration.
	 *
	 * @return void
	 */
	public function testAPendingUploadOfZeroPartsIsRefused(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturn(['fileParts' => json_encode(['pending' => true, 'totalParts' => 0])]);
		$this->docs->expects($this->never())->method('storeChunk');

		$response = $this->files(zgw: $this->zgw(objects: $objects), params: ['sequenceNumber' => '1'])->uploadChunk(uuid: self::UUID);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Invalid chunk configuration.'], actual: $response->getData());
	}//end testAPendingUploadOfZeroPartsIsRefused()

	/**
	 * A chunk that is not the last is stored and answers its progress, merging nothing.
	 *
	 * @return void
	 */
	public function testAChunkThatIsNotTheLastAnswersItsProgress(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturn(['id' => self::UUID, 'fileParts' => ['pending' => true, 'totalParts' => 3]]);
		$objects->expects($this->never())->method('saveObject');
		$this->docs->expects($this->once())->method('storeChunk')->with(self::UUID, 2, 'chunk-two')->willReturn(9);
		$this->docs->expects($this->once())->method('getUploadedChunks')->with(self::UUID, 3)->willReturn([1, 2]);
		$this->docs->expects($this->never())->method('mergeChunks');
		$controller = $this->files(zgw: $this->zgw(objects: $objects), params: ['sequenceNumber' => '2']);

		$response = $this->withInput(body: 'chunk-two', call: static fn () => $controller->uploadChunk(uuid: self::UUID));

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['sequenceNumber' => 2, 'size' => 9, 'uploadComplete' => false, 'uploadedParts' => 2, 'totalParts' => 3],
			actual: $response->getData()
		);
	}//end testAChunkThatIsNotTheLastAnswersItsProgress()

	/**
	 * The last chunk merges the file and saves the whole object with its size and file id, chunk metadata cleared.
	 *
	 * @return void
	 */
	public function testTheLastChunkMergesTheFileAndStampsTheDocument(): void {
		$objects = $this->objects();
		$objects->method('find')->willReturn(
			[
				'id' => self::UUID,
				'@self' => ['id' => self::UUID],
				'organisation' => 'org',
				'title' => 'Groot',
				'fileName' => 'groot.bin',
				'fileParts' => ['pending' => true, 'totalParts' => 2],
			]
		);
		$objects->expects($this->once())->method('saveObject')
			->with(
				['title' => 'Groot', 'fileName' => 'groot.bin', 'fileParts' => '', 'fileSize' => 123, 'fileId' => 55],
				$this->callback(callback: static fn (ObjectSaveOptions $o): bool => $o->uuid === self::UUID && $o->target->register === '1')
			)
			->willReturnArgument(0);
		$this->docs->method('storeChunk')->willReturn(23);
		$this->docs->method('getUploadedChunks')->willReturn([1, 2]);
		$this->docs->expects($this->once())->method('mergeChunks')->with(self::UUID, 'groot.bin', 2)->willReturn(123);
		$this->docs->expects($this->once())->method('getFileId')->with(self::UUID, 'groot.bin')->willReturn(55);
		$controller = $this->files(zgw: $this->zgw(objects: $objects), params: ['sequenceNumber' => '2']);

		$response = $this->withInput(body: 'last', call: static fn () => $controller->uploadChunk(uuid: self::UUID));

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['sequenceNumber' => 2, 'size' => 23, 'uploadComplete' => true, 'bestandsomvang' => 123, 'uploadedParts' => 2, 'totalParts' => 2],
			actual: $response->getData()
		);
	}//end testTheLastChunkMergesTheFileAndStampsTheDocument()
}//end class
