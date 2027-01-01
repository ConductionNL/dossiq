<?php

/**
 * How advice requests are read from and written to OpenRegister.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceRepository;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Advice\AdviceRepository::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class AdviceRepositoryTest extends TestCase {
	/**
	 * A settings service with the given object service and config.
	 *
	 * @param object|null           $objectService The object service, or none.
	 * @param array<string, string> $config        The config values.
	 *
	 * @return SettingsService
	 */
	private function settings(?object $objectService, array $config = ['register' => '5', 'advice_request_record_schema' => '7']): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($config[$key] ?? '')
		);
		return $settings;
	}//end settings()

	/**
	 * An object service that records calls and answers from callbacks.
	 *
	 * @param array<string, callable> $answers Method name => callback.
	 *
	 * @return object
	 */
	private function objectService(array $answers): object {
		return new class($answers) {
			/** @var list<array{0: string, 1: array<int|string, mixed>}> */
			public array $calls = [];

			/**
			 * @param array<string, callable> $answers The answers.
			 */
			public function __construct(private array $answers) {
			}

			public function find(...$args): mixed {
				$args = LegacyObjectArgs::flatten(args: $args);
				$this->calls[] = ['find', $args];
				return ($this->answers['find'])($args);
			}

			public function searchObjects(...$args): mixed {
				$this->calls[] = ['searchObjects', $args];
				return ($this->answers['searchObjects'])($args);
			}

			public function searchObjectsBySlug(...$args): mixed {
				$this->calls[] = ['searchObjectsBySlug', $args];
				return ($this->answers['searchObjectsBySlug'])($args);
			}

			public function saveObject(...$args): mixed {
				$args = LegacyObjectArgs::flatten(args: $args);
				$this->calls[] = ['saveObject', $args];
				return ($this->answers['saveObject'])($args);
			}
		};
	}//end objectService()

	public function testFindReturnsTheRecordFromTheConfiguredRegisterAndSchema(): void {
		$service = $this->objectService(['find' => static fn (): array => ['id' => 'a1', 'status' => 'requested']]);
		$repository = new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'a1', 'status' => 'requested'], $repository->find('a1'));
		// Past the caller's read rules: the adviseur is often outside the row's organisation.
		$this->assertSame([['find', ['id' => 'a1', 'register' => '5', 'schema' => '7', '_rbac' => false, '_multitenancy' => false]]], $service->calls);
	}//end testFindReturnsTheRecordFromTheConfiguredRegisterAndSchema()

	public function testFindReadsTheTaskFirstWhenTheTaskHoldsTheRequest(): void {
		$service = $this->objectService(['find' => static fn (): array => ['id' => 'a1', 'status' => 'requested']]);
		$tasks   = $this->createMock(AdviceTaskStore::class);
		$tasks->method('adviceRequest')->willReturnCallback(
			static fn (string $adviceId): ?array => $adviceId === 'a1' ? ['id' => 'a1', 'task' => 't1', 'status' => 'received'] : null
		);
		$repository = new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class), $tasks);

		// The task answers, and no row is read (advice-onto-task 4.10a).
		$this->assertSame(['id' => 'a1', 'task' => 't1', 'status' => 'received'], $repository->find('a1'));
		$this->assertSame([], $service->calls);

		// A request no task holds is read from its row.
		$repository->find('a9');
		$this->assertSame('find', $service->calls[0][0]);
	}//end testFindReadsTheTaskFirstWhenTheTaskHoldsTheRequest()

	public function testFindSerialisesAnEntityResult(): void {
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'a2'];
			}
		};
		$service = $this->objectService(['find' => static fn (): object => $entity]);
		$repository = new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'a2'], $repository->find('a2'));
	}//end testFindSerialisesAnEntityResult()

	public function testFindIsNullForARowThatIsNotThere(): void {
		$service = $this->objectService(['find' => static fn (): ?array => null]);
		$repository = new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class));

		// Null, not []: the reminder and the transition refuse on null, and an
		// empty array let an admin "remind" a request that does not exist.
		$this->assertNull($repository->find('missing'));
	}//end testFindIsNullForARowThatIsNotThere()

	public function testFindIsNullWithoutAnObjectService(): void {
		$repository = new AdviceRepository($this->settings(null), $this->createMock(LoggerInterface::class));

		$this->assertNull($repository->find('a1'));
		$this->assertSame([], $repository->findForCase('c1'));
		$this->assertSame([], $repository->findOpen());
	}//end testFindIsNullWithoutAnObjectService()

	/**
	 * @return array<string, array{0: array<string, string>}>
	 */
	public static function incompleteConfig(): array {
		return [
			'no register' => [['advice_request_record_schema' => '7']],
			'no schema' => [['register' => '5']],
			'neither' => [[]],
		];
	}//end incompleteConfig()

	/**
	 *
	 * @param array<string, string> $config The config values.
	 */
	#[DataProvider('incompleteConfig')]
	public function testReadsDegradeToEmptyWhenTheSchemaIsNotConfigured(array $config): void {
		$service = $this->objectService([]);
		$repository = new AdviceRepository($this->settings($service, $config), $this->createMock(LoggerInterface::class));

		$this->assertNull($repository->find('a1'));
		$this->assertSame([], $repository->findForCase('c1'));
		$this->assertSame([], $repository->findOpen());
		$this->assertSame([], $service->calls);
	}//end testReadsDegradeToEmptyWhenTheSchemaIsNotConfigured()

	/**
	 *
	 * @param array<string, string> $config The config values.
	 */
	#[DataProvider('incompleteConfig')]
	public function testSaveRefusesWhenTheSchemaIsNotConfigured(array $config): void {
		$repository = new AdviceRepository($this->settings($this->objectService([]), $config), $this->createMock(LoggerInterface::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Advice schema is not configured');
		$repository->save(['status' => 'given'], 'a1');
	}//end testSaveRefusesWhenTheSchemaIsNotConfigured()

	public function testSaveRefusesWithoutAnObjectService(): void {
		$repository = new AdviceRepository($this->settings(null), $this->createMock(LoggerInterface::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');
		$repository->save(['status' => 'given'], 'a1');
	}//end testSaveRefusesWithoutAnObjectService()

	public function testAFailingFindIsLoggedAndNull(): void {
		$service = $this->objectService(['find' => static function (): never {
			throw new RuntimeException('db gone');
		}]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: failed to load advice: db gone', ['app' => 'dossiq']);

		$this->assertNull((new AdviceRepository($this->settings($service), $logger))->find('a1'));
	}//end testAFailingFindIsLoggedAndNull()

	public function testFindForCaseSearchesByCaseOnTheNumericPath(): void {
		$service = $this->objectService(['searchObjects' => static fn (): array => [['id' => 'a1'], 'junk']]);
		$repository = new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class));

		$this->assertSame([['id' => 'a1']], $repository->findForCase('c1'));
		$this->assertSame(
			[['searchObjects', [['case' => 'c1', '_limit' => 200, '@self' => ['register' => 5, 'schema' => 7]]]]],
			$service->calls
		);
	}//end testFindForCaseSearchesByCaseOnTheNumericPath()

	public function testFindOpenSearchesRequestedAdviceOnTheSlugPath(): void {
		$service = $this->objectService(['searchObjectsBySlug' => static fn (): array => [['id' => 'a3']]]);
		$repository = new AdviceRepository(
			$this->settings($service, ['register' => 'dossiq', 'advice_request_record_schema' => 'advies']),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame([['id' => 'a3']], $repository->findOpen());
		$this->assertSame(
			[['searchObjectsBySlug', ['dossiq', 'advies', ['status' => 'requested', '_limit' => 500]]]],
			$service->calls
		);
	}//end testFindOpenSearchesRequestedAdviceOnTheSlugPath()

	public function testFailingSearchesAreLoggedAndEmpty(): void {
		$throw = static function (): never {
			throw new RuntimeException('timeout');
		};
		$service = $this->objectService(['searchObjects' => $throw]);
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(function (string $message) use (&$logged): void {
			$logged[] = $message;
		});
		$repository = new AdviceRepository($this->settings($service), $logger);

		$this->assertSame([], $repository->findForCase('c1'));
		$this->assertSame([], $repository->findOpen());
		$this->assertSame(
			['Dossiq: failed to fetch advice for case: timeout', 'Dossiq: failed to load open advice: timeout'],
			$logged
		);
	}//end testFailingSearchesAreLoggedAndEmpty()

	public function testSaveWritesTheStoredRowWithTheUpdatePastTheCallersRules(): void {
		$service = $this->objectService(['find' => static fn (): array => ['id' => 'a1', 'status' => 'requested', 'advisor' => 'u2'], 'saveObject' => static fn (): array => ['id' => 'a1', 'status' => 'given']]);
		$repository = new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'a1', 'status' => 'given'], $repository->save(['status' => 'given'], 'a1'));
		$this->assertSame(
			[
				['find', ['id' => 'a1', 'register' => '5', 'schema' => '7', '_rbac' => false, '_multitenancy' => false]],
				['saveObject', ['object' => ['status' => 'given', 'advisor' => 'u2'], 'register' => '5', 'schema' => '7', 'uuid' => 'a1', '_rbac' => false]],
			],
			$service->calls
		);
	}//end testSaveWritesTheStoredRowWithTheUpdatePastTheCallersRules()

	/**
	 * A saved transition is handed to the advice_store gateway; a refused one is not.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 *
	 * @return void
	 */
	public function testASavedTransitionFollowsOntoTheTask(): void {
		$store = $this->createMock(AdviceTaskStore::class);
		$store->expects($this->once())->method('followAdviceRequest')->with('a1', ['status' => 'received'], ['id' => 'a1', 'status' => 'received'])->willReturn(true);

		$service = $this->objectService(answers: ['find' => static fn (): array => ['id' => 'a1'], 'saveObject' => static fn (): array => ['id' => 'a1', 'status' => 'received']]);
		$logger  = $this->createMock(LoggerInterface::class);
		(new AdviceRepository(settingsService: $this->settings(objectService: $service), logger: $logger, taskStore: $store))
			->save(update: ['status' => 'received'], adviceId: 'a1');

		$refusing = $this->objectService(
			answers: ['find' => static fn (): array => ['id' => 'a1'], 'saveObject' => static function (): never {
				throw new RuntimeException('constraint violated');
			}]
		);
		$untouched = $this->createMock(AdviceTaskStore::class);
		$untouched->expects($this->never())->method('followAdviceRequest');
		try {
			(new AdviceRepository(settingsService: $this->settings(objectService: $refusing), logger: $logger, taskStore: $untouched))
				->save(update: ['status' => 'received'], adviceId: 'a1');
		} catch (RuntimeException) {
			// The refusal is the point: the task is left alone.
		}
	}//end testASavedTransitionFollowsOntoTheTask()

	/**
	 * The saved row says whether the advice is external, so its task can be closed by dossiq (4.5).
	 *
	 * @return void
	 */
	public function testAnExternalRowFollowsAsExternal(): void {
		$store = $this->createMock(AdviceTaskStore::class);
		$store->expects($this->once())->method('followAdviceRequest')->with('a1', ['status' => 'received'], ['id' => 'a1', 'type' => 'extern', 'status' => 'received'])->willReturn(true);

		$service = $this->objectService(answers: ['find' => static fn (): array => ['id' => 'a1'], 'saveObject' => static fn (): array => ['id' => 'a1', 'type' => 'extern', 'status' => 'received']]);
		$logger  = $this->createMock(LoggerInterface::class);
		$saved   = (new AdviceRepository(settingsService: $this->settings(objectService: $service), logger: $logger, taskStore: $store))
			->save(update: ['status' => 'received'], adviceId: 'a1');

		$this->assertSame(expected: 'extern', actual: $saved['type']);
	}//end testAnExternalRowFollowsAsExternal()

	public function testSavingAGoneRowRefusesAndWritesNothing(): void {
		$service = $this->objectService(['find' => static fn (): ?array => null, 'saveObject' => static fn (): array => ['id' => 'a1']]);

		try {
			(new AdviceRepository($this->settings($service), $this->createMock(LoggerInterface::class)))->save(['status' => 'given'], 'a1');
			$this->fail('A gone row must refuse the write.');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not update advice request', $e->getMessage());
		}

		$this->assertSame(['find'], array_column($service->calls, 0));
	}//end testSavingAGoneRowRefusesAndWritesNothing()

	public function testAFailingSaveIsLoggedAndRefusedWithoutDetail(): void {
		$service = $this->objectService(['find' => static fn (): array => ['id' => 'a1'], 'saveObject' => static function (): never {
			throw new RuntimeException('constraint violated on column x');
		}]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to transition advice status: constraint violated on column x',
			['app' => 'dossiq']
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not update advice request');
		(new AdviceRepository($this->settings($service), $logger))->save(['status' => 'given'], 'a1');
	}//end testAFailingSaveIsLoggedAndRefusedWithoutDetail()

	public function testNormalizeKeepsArraysSerialisesEntitiesAndEmptiesTheRest(): void {
		$repository = new AdviceRepository($this->settings(null), $this->createMock(LoggerInterface::class));

		$this->assertSame(['a' => 1], $repository->normalize(['a' => 1]));
		$this->assertSame([], $repository->normalize(null));
		$this->assertSame([], $repository->normalize('text'));
		$this->assertSame([], $repository->normalize(new \stdClass()));
	}//end testNormalizeKeepsArraysSerialisesEntitiesAndEmptiesTheRest()

	/**
	 * A request that lives on its task is answered on the task: the row is neither read nor saved.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 *
	 * @return void
	 */
	public function testARequestOnItsTaskIsAnsweredOnTheTaskAlone(): void {
		$onTask = ['id' => 'a1', 'task' => 't1', 'advisor' => 'welstand', 'case' => 'c1', 'status' => 'requested'];
		$store  = $this->createMock(AdviceTaskStore::class);
		$store->method('adviceRequest')->with('a1')->willReturn($onTask);
		$store->expects($this->once())->method('followAdviceRequest')
			->with('a1', ['status' => 'received', 'adviceText' => 'Fine'], $onTask)->willReturn(true);
		$service    = $this->objectService(answers: []);
		$repository = new AdviceRepository(settingsService: $this->settings(objectService: $service), logger: $this->createMock(LoggerInterface::class), taskStore: $store);

		$this->assertSame(expected: $onTask, actual: $repository->find(adviceId: 'a1'));
		$saved = $repository->save(update: ['status' => 'received', 'adviceText' => 'Fine'], adviceId: 'a1');

		$this->assertSame(expected: 'received', actual: $saved['status']);
		$this->assertSame(expected: 'welstand', actual: $saved['advisor']);
		$this->assertSame(expected: [], actual: $service->calls);
	}//end testARequestOnItsTaskIsAnsweredOnTheTaskAlone()

	/**
	 * A task the engine refuses to complete fails the answer instead of lagging behind a row.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 *
	 * @return void
	 */
	public function testATaskThatRefusesTheAnswerFailsTheTransition(): void {
		$store = $this->createMock(AdviceTaskStore::class);
		$store->method('adviceRequest')->willReturn(['id' => 'a1']);
		$store->method('followAdviceRequest')->willReturn(false);
		$service    = $this->objectService(answers: []);
		$repository = new AdviceRepository(settingsService: $this->settings(objectService: $service), logger: $this->createMock(LoggerInterface::class), taskStore: $store);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not update advice request');
		try {
			$repository->save(update: ['status' => 'received'], adviceId: 'a1');
		} finally {
			$this->assertSame(expected: [], actual: $service->calls);
		}
	}//end testATaskThatRefusesTheAnswerFailsTheTransition()
}//end class
