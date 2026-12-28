<?php

/**
 * Dossiq Demo Caseload Gateway Edges Test
 *
 * The gateway's lookups and writes when OpenRegister or the app configuration
 * cannot help: what it raises, what it logs, and what it answers instead.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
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
 * @spec openspec/specs/dossiq-app-scaffold/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DemoCaseloadGateway;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Demo caseload gateway edges.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DemoCaseloadGateway::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\NormalisesObjectRows::class)]
final class DemoCaseloadGatewayEdgesTest extends TestCase {

	/**
	 * The app configuration.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The DI container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The app manager.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager $appManager;

	/**
	 * The gateway under test.
	 *
	 * @var DemoCaseloadGateway
	 */
	private DemoCaseloadGateway $gateway;

	/**
	 * Build the gateway over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->appManager = $this->createMock(originalClassName: IAppManager::class);

		$this->gateway = new DemoCaseloadGateway(
			appConfig: $this->appConfig,
			container: $this->container,
			logger: $this->logger,
			appManager: $this->appManager,
		);
	}//end setUp()

	/**
	 * Configure the app with the given values; every other key is unset.
	 *
	 * @param array<string, string> $values The value per key.
	 *
	 * @return void
	 */
	private function configured(array $values): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			callback: static function (string $app, string $key, string $default) use ($values): string {
				if ($app !== 'dossiq') {
					return 'wrong-app';
				}

				return $values[$key] ?? $default;
			}
		);
	}//end configured()

	/**
	 * An object service whose findAll answers or throws what it is given.
	 *
	 * @param mixed $answer The answer, or a Throwable to throw.
	 *
	 * @return object The service; its public $calls holds every findAll argument.
	 */
	private static function finder(mixed $answer): object {
		return new class ($answer) {
			/**
			 * Every findAll argument, in order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $answer The answer, or a Throwable to throw.
			 */
			public function __construct(private readonly mixed $answer) {
			}//end __construct()

			/**
			 * Answer a lookup.
			 *
			 * @param array<string, mixed> $config The lookup.
			 *
			 * @return mixed The answer.
			 *
			 * @throws \Throwable The configured failure.
			 */
			public function findAll(array $config): mixed {
				$this->calls[] = $config;
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}//end findAll()
		};
	}//end finder()

	/**
	 * With every id configured the ids come back under their names.
	 *
	 * @return void
	 */
	public function testSchemaIdsAreReadFromTheAppConfig(): void {
		$this->configured(values: ['register' => '3', 'case_schema' => '11', 'case_type_schema' => '12', 'status_type_schema' => '13']);

		$this->assertSame(
			expected: ['register' => '3', 'case' => '11', 'caseType' => '12', 'statusType' => '13'],
			actual: $this->gateway->schemaIds()
		);
	}//end testSchemaIdsAreReadFromTheAppConfig()

	/**
	 * A missing id refuses, naming every missing one.
	 *
	 * @return void
	 */
	public function testAMissingIdRefusesNamingEveryMissingOne(): void {
		$this->configured(values: ['register' => '3', 'case_type_schema' => '12']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Dossiq is not configured against a register yet, missing: case, statusType');

		$this->gateway->schemaIds();
	}//end testAMissingIdRefusesNamingEveryMissingOne()

	/**
	 * Without OpenRegister installed the object service is refused, and the container is never asked.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheObjectServiceIsRefused(): void {
		$this->appManager->expects($this->once())->method('isInstalled')->with('openregister')->willReturn(false);
		$this->container->expects($this->never())->method('get');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo caseload needs OpenRegister, which is not installed.');

		$this->gateway->objectService();
	}//end testWithoutOpenRegisterTheObjectServiceIsRefused()

	/**
	 * With OpenRegister installed the object service comes from the container.
	 *
	 * @return void
	 */
	public function testTheObjectServiceComesFromTheContainer(): void {
		$service = new \stdClass();
		$this->appManager->method('isInstalled')->willReturn(true);
		$this->container->expects($this->once())->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')->willReturn($service);

		$this->assertSame(expected: $service, actual: $this->gateway->objectService());
	}//end testTheObjectServiceComesFromTheContainer()

	/**
	 * An installed OpenRegister whose service will not resolve is refused with the cause.
	 *
	 * @return void
	 */
	public function testAnUnresolvableObjectServiceIsRefusedWithTheCause(): void {
		$this->appManager->method('isInstalled')->willReturn(true);
		$this->container->method('get')->willThrowException(new RuntimeException('no such service'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is installed but its ObjectService could not be resolved: no such service');

		$this->gateway->objectService();
	}//end testAnUnresolvableObjectServiceIsRefusedWithTheCause()

	/**
	 * A failed create answers '' and logs the schema, title and cause.
	 *
	 * @return void
	 */
	public function testAFailedCreateIsLoggedAndAnswersNoId(): void {
		$service = new class {
			/**
			 * Refuse every save.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options Where.
			 *
			 * @return never
			 *
			 * @throws RuntimeException Always.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): never {
				throw new RuntimeException('validation failed');
			}//end saveObject()
		};
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: Demo seed could not create an object',
			['schema' => '11', 'title' => 'Bouwvergunning', 'exception' => 'validation failed']
		);

		$this->assertSame(expected: '', actual: $this->gateway->create(objectService: $service, registerId: '3', schemaId: '11', data: ['title' => 'Bouwvergunning']));
	}//end testAFailedCreateIsLoggedAndAnswersNoId()

	/**
	 * A create saves into the register and schema given and answers the new object's uuid.
	 *
	 * @return void
	 */
	public function testACreateAnswersTheNewUuid(): void {
		$service = new class {
			/**
			 * The options of the last save.
			 *
			 * @var ObjectSaveOptions|null
			 */
			public ?ObjectSaveOptions $options = null;

			/**
			 * Save and answer an entity with a uuid.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options Where.
			 *
			 * @return object The entity.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): object {
				$this->options = $options;

				return new class {
					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return 'uuid-1';
					}//end getUuid()
				};
			}//end saveObject()
		};

		$this->assertSame(expected: 'uuid-1', actual: $this->gateway->create(objectService: $service, registerId: '3', schemaId: '11', data: []));
		$this->assertSame(expected: '3', actual: $service->options->target->register);
		$this->assertSame(expected: '11', actual: $service->options->target->schema);
	}//end testACreateAnswersTheNewUuid()

	/**
	 * A failed lookup answers no rows and is logged at debug with the schema and cause.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsLoggedAndAnswersNothing(): void {
		$this->logger->expects($this->once())->method('debug')->with(
			'Dossiq: Demo caseload lookup failed',
			['schema' => '11', 'exception' => 'register down']
		);

		$this->assertSame(
			expected: [],
			actual: $this->gateway->findMany(objectService: self::finder(answer: new RuntimeException('register down')), registerId: '3', schemaId: '11', filters: [])
		);
	}//end testAFailedLookupIsLoggedAndAnswersNothing()

	/**
	 * A lookup filters on register and schema plus the given filters, and takes a list or a `results` page.
	 *
	 * @return void
	 */
	public function testALookupTakesBothAnswerShapes(): void {
		$list = self::finder(answer: ['a' => ['id' => 1], 'b' => ['id' => 2]]);
		$this->assertSame(
			expected: [['id' => 1], ['id' => 2]],
			actual: $this->gateway->findMany(objectService: $list, registerId: '3', schemaId: '11', filters: ['title' => 'x'], limit: 7)
		);
		$this->assertSame(
			expected: [['filters' => ['register' => '3', 'schema' => '11', 'title' => 'x'], 'limit' => 7]],
			actual: $list->calls
		);

		$page = self::finder(answer: ['results' => ['k' => ['id' => 3]], 'total' => 1]);
		$this->assertSame(expected: [['id' => 3]], actual: $this->gateway->findMany(objectService: $page, registerId: '3', schemaId: '11', filters: []));
		$this->assertSame(expected: 500, actual: $page->calls[0]['limit']);

		$count = self::finder(answer: 4);
		$this->assertSame(expected: [], actual: $this->gateway->findMany(objectService: $count, registerId: '3', schemaId: '11', filters: []));
	}//end testALookupTakesBothAnswerShapes()

	/**
	 * Exists asks for one match and answers whether there was one.
	 *
	 * @return void
	 */
	public function testExistsAsksForOneMatch(): void {
		$found = self::finder(answer: [['id' => 1]]);
		$this->assertTrue(condition: $this->gateway->exists(objectService: $found, registerId: '3', schemaId: '11', filters: ['title' => 'x']));
		$this->assertSame(expected: 1, actual: $found->calls[0]['limit']);

		$this->assertFalse(condition: $this->gateway->exists(objectService: self::finder(answer: []), registerId: '3', schemaId: '11', filters: []));
	}//end testExistsAsksForOneMatch()

	/**
	 * The id prefers a non-empty uuid, falls back to getId(), and is '' for an object with neither.
	 *
	 * @return void
	 */
	public function testIdOfPrefersTheUuidAndFallsBackToTheId(): void {
		$blankUuid = new class {
			/**
			 * An empty uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return '';
			}//end getUuid()

			/**
			 * The internal id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 42;
			}//end getId()
		};

		$this->assertSame(expected: '42', actual: $this->gateway->idOf(object: $blankUuid));
		$this->assertSame(expected: '', actual: $this->gateway->idOf(object: new \stdClass()));
	}//end testIdOfPrefersTheUuidAndFallsBackToTheId()

	/**
	 * An object is read as its array, its entity object or nothing.
	 *
	 * @return void
	 */
	public function testToArrayNormalisesTheObject(): void {
		$entity = new class {
			/**
			 * The object data.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['title' => 'Zaak'];
			}//end getObject()
		};

		$this->assertSame(expected: ['title' => 'Zaak'], actual: $this->gateway->toArray(object: $entity));
		$this->assertSame(expected: ['id' => 1], actual: $this->gateway->toArray(object: ['id' => 1]));
		$this->assertSame(expected: [], actual: $this->gateway->toArray(object: 'x'));
	}//end testToArrayNormalisesTheObject()

	/**
	 * Run as the system: the operation goes through runAsSystem and its answer comes back.
	 *
	 * @return void
	 */
	public function testAsSystemRunsThroughTheSystemScope(): void {
		$service = new class {
			/**
			 * How often the system scope was entered.
			 *
			 * @var int
			 */
			public int $entered = 0;

			/**
			 * Run as the system.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed Its answer.
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->entered++;

				return $operation();
			}//end runAsSystem()
		};

		$this->assertSame(expected: 'done', actual: $this->gateway->asSystem(objectService: $service, operation: static fn (): string => 'done'));
		$this->assertSame(expected: 1, actual: $service->entered);
	}//end testAsSystemRunsThroughTheSystemScope()
}//end class
