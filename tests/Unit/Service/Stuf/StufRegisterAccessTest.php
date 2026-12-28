<?php

/**
 * Unit tests for StufRegisterAccess.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Stuf
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Stuf;

use OCA\Dossiq\Service\Stuf\StufRegisterAccess;
use OCP\App\IAppManager;
use OCP\AppFramework\IAppContainer;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

#[CoversClass(\OCA\Dossiq\Service\Stuf\StufRegisterAccess::class)]
class StufRegisterAccessTest extends TestCase {
	/** @var list<array<int|string, mixed>> */
	public array $calls = [];

	/**
	 * The (rbac, multitenancy) flags of each findAll call.
	 *
	 * @var list<array{0: bool, 1: bool}>
	 */
	public array $scopes = [];

	private function access(?object $service, bool $installed = true, ?LoggerInterface $logger = null): StufRegisterAccess {
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(static function (string $id) use ($service): object {
			if ($service === null) {
				throw new \RuntimeException('no ObjectService');
			}
			return $service;
		});
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $app === 'dossiq' && $key === 'register' ? 'reg-7' : $default);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('openregister')->willReturn($installed);

		return new StufRegisterAccess($container, $config, $logger ?? $this->createMock(LoggerInterface::class), $apps);
	}

	/**
	 * A stand-in ObjectService recording its calls.
	 *
	 * @param mixed $answer What find/findAll/saveObject return, or a Throwable to throw.
	 */
	private function objectService(mixed $answer): object {
		return new class($this, $answer) {
			public function __construct(private StufRegisterAccessTest $test, private mixed $answer) {
			}

			private function answer(string $method, array $arguments): mixed {
				$this->test->calls[] = [$method, $arguments];
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}
				return $this->answer;
			}

			public function saveObject(array $data, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed {
				$extend = $options->extend;
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				return $this->answer('saveObject', [$data, $extend, $register, $schema, $uuid]);
			}

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$register = $options?->register;
				$schema = $options?->schema;
				return $this->answer('find', [$id, $register, $schema]);
			}

			/**
			 * Record the scope and answer.
			 *
			 * @param array $config        The query.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether the organisation filter applies.
			 *
			 * @return mixed The answer.
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$this->test->scopes[] = [$_rbac, $_multitenancy];
				return $this->answer('findAll', [$config]);
			}
		};
	}

	private static function entity(array $data): object {
		return new class($data) implements \JsonSerializable {
			public function __construct(private array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}

	public function testSavingWritesIntoTheConfiguredRegister(): void {
		$access = $this->access($this->objectService(self::entity(['id' => 'm-1', 'status' => 'queued'])));

		$this->assertSame(['id' => 'm-1', 'status' => 'queued'], $access->saveObject(StufRegisterAccess::SCHEMA_MESSAGE, ['status' => 'queued']));
		$this->assertSame([['saveObject', [['status' => 'queued'], [], 'reg-7', 'stufMessage', null]]], $this->calls);
	}

	public function testSavingWithoutOpenRegisterThrows(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Dossiq StUF: OpenRegister is not installed; the StUF register is unavailable.');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cannot save StUF object: OpenRegister is unavailable.');

		$this->access($this->objectService([]), false, $logger)->saveObject('stufMessage', []);
	}

	public function testFindingByIdReturnsTheSerialisedObject(): void {
		$access = $this->access($this->objectService(self::entity(['id' => 'e-1', 'endpointUrl' => 'https://zs'])));

		$this->assertSame(['id' => 'e-1', 'endpointUrl' => 'https://zs'], $access->findById(StufRegisterAccess::SCHEMA_ENDPOINT, 'e-1'));
		$this->assertSame([['find', ['e-1', 'reg-7', 'stufEndpoint']]], $this->calls);
	}

	/** @return array<string, array{mixed}> */
	public static function nothingFound(): array {
		return [
			'null' => [null],
			'empty array' => [[]],
			'not serialisable' => [new \stdClass()],
		];
	}

	#[DataProvider('nothingFound')]
	public function testFindingByIdReadsAnEmptyAnswerAsNotFound(mixed $answer): void {
		$this->assertNull($this->access($this->objectService($answer))->findById('stufEndpoint', 'e-1'));
	}

	public function testAnEmptyIdIsNotLookedUp(): void {
		$access = $this->access($this->objectService(['id' => 'x']));

		$this->assertNull($access->findById('stufEndpoint', ''));
		$this->assertSame([], $this->calls);
	}

	public function testAFailingLookupIsLoggedAndReadsAsNotFound(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with(
			$this->logicalOr('StUF register findById failed: {err}', 'StUF register findAll failed: {err}'),
			['err' => 'db gone', 'schema' => 'stufEndpoint']
		);
		$access = $this->access($this->objectService(new \RuntimeException('db gone')), true, $logger);

		$this->assertNull($access->findById('stufEndpoint', 'e-1'));
		$this->assertSame([], $access->findAll('stufEndpoint'));
	}

	public function testFindAllFiltersOnRegisterAndSchema(): void {
		$access = $this->access($this->objectService([self::entity(['id' => 'a']), ['id' => 'b']]));

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $access->findAll('zaaksysteemMapping', ['zaaktype' => 'zt-1'], 20));
		$this->assertSame([['findAll', [['filters' => ['register' => 'reg-7', 'schema' => 'zaaksysteemMapping', 'zaaktype' => 'zt-1'], 'limit' => 20]]]], $this->calls);
	}

	public function testFindOneAsksForOneAndReturnsTheFirst(): void {
		$access = $this->access($this->objectService([['id' => 'a']]));

		$this->assertSame(['id' => 'a'], $access->findOne('stufEndpoint', ['name' => 'x']));
		$this->assertSame(1, $this->calls[0][1][0]['limit']);
		$this->assertNull($this->access($this->objectService([]))->findOne('stufEndpoint', []));
	}

	/**
	 * A StUF sender is not a Nextcloud user: its endpoint is read as configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-stuf-writes-through-integriq/specs/stuf-integration/spec.md#requirement-a-write-over-stuf-arrives-through-integriq-only
	 */
	public function testTheEndpointOfASourceIsReadWithoutRbacOrTheOrganisationFilter(): void {
		$endpoint = ['id' => 'ep-1', 'integriqSource' => 'src-9'];
		$access   = $this->access(service: $this->objectService(answer: [self::entity(data: $endpoint)]));

		$this->assertSame(expected: $endpoint, actual: $access->endpointOfSource(sourceId: 'src-9'));
		$query = ['filters' => ['register' => 'reg-7', 'schema' => 'stufEndpoint', 'integriqSource' => 'src-9'], 'limit' => 1];
		$this->assertSame(expected: [['findAll', [$query]]], actual: $this->calls);
		$this->assertSame(expected: [[false, false]], actual: $this->scopes);
	}//end testTheEndpointOfASourceIsReadWithoutRbacOrTheOrganisationFilter()

	/**
	 * Other reads keep RBAC and the organisation filter.
	 *
	 * @return void
	 */
	public function testOtherReadsKeepRbacAndTheOrganisationFilter(): void {
		$this->access(service: $this->objectService(answer: []))->findOne(schema: 'stufEndpoint', filters: ['name' => 'x']);

		$this->assertSame(expected: [[true, true]], actual: $this->scopes);
	}//end testOtherReadsKeepRbacAndTheOrganisationFilter()

	/**
	 * No source asks nothing; an unknown source or a failing read is no endpoint.
	 *
	 * @return void
	 */
	public function testNoSourceOrAFailingReadIsNoEndpoint(): void {
		$this->assertNull(actual: $this->access(service: $this->objectService(answer: []))->endpointOfSource(sourceId: ''));
		$this->assertSame(expected: [], actual: $this->calls);
		$this->assertNull(actual: $this->access(service: $this->objectService(answer: []))->endpointOfSource(sourceId: 'src-0'));
		$failing = $this->objectService(answer: new \RuntimeException('down'));
		$this->assertNull(actual: $this->access(service: $failing)->endpointOfSource(sourceId: 'src-9'));
		$this->assertNull(actual: $this->access(service: $this->objectService(answer: 'rows'))->endpointOfSource(sourceId: 'src-9'));
	}//end testNoSourceOrAFailingReadIsNoEndpoint()

	/**
	 * Without OpenRegister's ObjectService a source has no endpoint, and the
	 * only thing logged is that the service could not be resolved.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceASourceHasNoEndpoint(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Dossiq StUF: could not resolve OpenRegister ObjectService: no ObjectService');

		$this->assertNull(actual: $this->access(service: null, logger: $logger)->endpointOfSource(sourceId: 'src-9'));
	}//end testWithoutAnObjectServiceASourceHasNoEndpoint()

	/**
	 * A list read that throws is logged with its schema and reads as empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAFailingListReadIsLoggedAndReadsAsEmpty(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'StUF register findAll failed: {err}',
			['err' => 'down', 'schema' => 'zaaksysteemMapping']
		);

		$failing = $this->objectService(answer: new \RuntimeException('down'));
		$this->assertSame(expected: [], actual: $this->access(service: $failing, logger: $logger)->findAll(schema: 'zaaksysteemMapping'));
	}//end testAFailingListReadIsLoggedAndReadsAsEmpty()

	public function testANonListAnswerReadsAsEmpty(): void {
		$this->assertSame([], $this->access($this->objectService('rows'))->findAll('stufEndpoint'));
	}

	public function testAnUnresolvableObjectServiceReadsAsEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Dossiq StUF: could not resolve OpenRegister ObjectService: no ObjectService');

		$this->assertSame([], $this->access(null, true, $logger)->findAll('stufEndpoint'));
	}
}
