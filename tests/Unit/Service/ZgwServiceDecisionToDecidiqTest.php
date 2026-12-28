<?php

/**
 * ZgwService writes a new besluit to decidiq when decidiq carries it.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\NotificatieService;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Tests\Support\PlainEntitiesFieldMapping;

/**
 * The create of a besluit goes to decidiq, fails closed, or stays local without decidiq.
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 */
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RuleFlags::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwNotifications::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteStore::class)]
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
final class ZgwServiceDecisionToDecidiqTest extends TestCase {

	/**
	 * Objects saved in the local schema.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Create a besluit with the given decidiq store and answer status and data.
	 *
	 * @param DecidiqDecisionStore $besluitStore The decidiq store double.
	 * @param string              $resource     The BRC resource.
	 *
	 * @return array{0: int, 1: mixed}
	 */
	private function create(DecidiqDecisionStore $besluitStore, string $resource = 'besluiten'): array {
		$objects = new class($this->saved) {
			/**
			 * @param array<int, array<string, mixed>> $saved The saved objects.
			 */
			public function __construct(private array &$saved) {
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The save options.
			 *
			 * @return array<string, mixed> The stored object.
			 */
			public function saveObject(array $object, mixed $options = null): array {
				$this->saved[] = $object;
				return array_merge(['id' => 'local-1'], $object);
			}
		};

		$mapper = new class {
			/**
			 * @param object $mapping The mapping.
			 * @param array  $input   The input.
			 *
			 * @return array The input.
			 */
			public function executeMapping(object $mapping, array $input): array {
				unset($input['_valueMappings'], $input['_baseUrl']);
				return $input;
			}
		};

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(['titel' => 'Vergunning', 'zgwApi' => 'besluiten', 'resource' => $resource]);
		$request->method('getRequestUri')->willReturn('/index.php/apps/dossiq/api/zgw/besluiten/v1/'.$resource);
		$request->method('getServerHost')->willReturn('host.example');
		$request->method('getServerProtocol')->willReturn('https');

		$mappings = $this->createMock(originalClassName: ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(
			['sourceRegister' => '5', 'sourceSchema' => '50', 'zgwResource' => 'besluit', 'propertyMapping' => [], 'reverseMapping' => []]
		);
		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturnCallback(ZgwWriteCheckArguments::spread(callback:
			static fn (string $zgwApi, string $resource, string $action, array $body): array => [
				'valid' => true,
				'status' => 200,
				'detail' => '',
				'enrichedBody' => $body,
			]
		));

		$service = (new \ReflectionClass(objectOrClass: ZgwServiceWithBareMappings::class))->newInstanceWithoutConstructor();
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$notifications = $this->createMock(originalClassName: NotificatieService::class);
		\Closure::bind(
			static function () use ($service, $objects, $logger, $mappings, $rules, $notifications, $mapper, $besluitStore): void {
				$service->logger               = $logger;
				$service->objectService        = $objects;
				$service->zgwMappingService    = $mappings;
				$service->operations = new \OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory(pagination: (new \ReflectionClass(objectOrClass: \OCA\Dossiq\Service\ZgwPaginationHelper::class))->newInstanceWithoutConstructor(), rules: $rules, logger: $logger, besluitStore: $besluitStore);
				$service->notifications        = new \OCA\Dossiq\Service\Zgw\ZgwNotifications(notificationService: $notifications, logger: $logger);
				$service->fieldMapping         = new ZgwFieldMapping(mappingService: $mapper);
			},
			null,
			ZgwService::class
		)();

		$response = $service->resources()->create($request, 'besluiten', $resource, caseClosed: null, hasForceer: true);

		return [$response->getStatus(), $response->getData()];
	}//end create()

	/**
	 * With decidiq carrying it, the besluit is stored there and nothing locally.
	 *
	 * @return void
	 */
	public function testANewBesluitIsStoredInDecidiq(): void {
		$store = $this->createMock(originalClassName: DecidiqDecisionStore::class);
		$store->method('receivesNewDecisions')->willReturn(true);
		$store->expects(self::once())->method('write')->willReturn(['id' => 'dec-1', 'title' => 'Vergunning', 'case' => 'case-1']);

		[$status, $data] = $this->create(besluitStore: $store);

		self::assertSame(expected: 201, actual: $status);
		self::assertSame(expected: 'dec-1', actual: $data['id']);
		self::assertSame(expected: [], actual: $this->saved, message: 'nothing may be written to the local schema');
	}//end testANewBesluitIsStoredInDecidiq()

	/**
	 * A refused delegation answers 503 and writes nothing locally (REQ-PDCD-002).
	 *
	 * @return void
	 */
	public function testARefusedDelegationAnswers503AndWritesNothing(): void {
		$store = $this->createMock(originalClassName: DecidiqDecisionStore::class);
		$store->method('receivesNewDecisions')->willReturn(true);
		$store->method('write')->willThrowException(new RuntimeException('decidesk did not handle the decision request'));

		[$status, $data] = $this->create(besluitStore: $store);

		self::assertSame(expected: 503, actual: $status);
		self::assertStringContainsString(needle: 'not stored', haystack: $data['detail']);
		self::assertSame(expected: [], actual: $this->saved);
	}//end testARefusedDelegationAnswers503AndWritesNothing()

	/**
	 * Without decidiq the besluit goes to the local schema, as before.
	 *
	 * @return void
	 */
	public function testWithoutDecidiqTheLocalSchemaIsUsed(): void {
		$store = $this->createMock(originalClassName: DecidiqDecisionStore::class);
		$store->method('receivesNewDecisions')->willReturn(false);
		$store->expects(self::never())->method('write');

		[$status] = $this->create(besluitStore: $store);

		self::assertSame(expected: 201, actual: $status);
		self::assertCount(expectedCount: 1, haystack: $this->saved);
	}//end testWithoutDecidiqTheLocalSchemaIsUsed()

	/**
	 * Another BRC resource never goes to decidiq.
	 *
	 * @return void
	 */
	public function testAnotherResourceStaysLocal(): void {
		$store = $this->createMock(originalClassName: DecidiqDecisionStore::class);
		$store->expects(self::never())->method('receivesNewDecisions');
		$store->expects(self::never())->method('write');

		[$status] = $this->create(besluitStore: $store, resource: 'besluitinformatieobjecten');

		self::assertSame(expected: 201, actual: $status);
		self::assertCount(expectedCount: 1, haystack: $this->saved);
	}//end testAnotherResourceStaysLocal()
}//end class

/**
 * ZgwService whose mappings are plain objects, so no OpenRegister Mapping is needed.
 */
class ZgwServiceWithBareMappings extends ZgwService {
	/**
	 * The field mapping with plain entities.
	 *
	 * @var ZgwFieldMapping|null
	 */
	private ?ZgwFieldMapping $plainMapping = null;

	/**
	 * @return ZgwFieldMapping The field mapping whose entities are plain objects.
	 */
	public function fieldMapping(): ZgwFieldMapping {
		return $this->plainMapping ??= new PlainEntitiesFieldMapping(
			inner: parent::fieldMapping(),
			outbound: fn (array $mappingConfig): object => (object)['name' => 'out', 'mapping' => []],
			inbound: fn (array $mappingConfig): object => (object)['name' => 'in', 'mapping' => []],
		);
	}
}//end class
