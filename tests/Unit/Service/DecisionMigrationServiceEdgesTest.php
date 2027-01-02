<?php

/**
 * DecisionMigrationService edge-case unit tests
 *
 * The paths the happy-path suite does not walk: an unavailable OpenRegister or
 * an unresolvable decidiq schema, a register mapper or a search that throws, a
 * write that fails, a `runAsSystem` that answers something other than rows, and
 * date values the widening must leave alone.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-brc/spec.md#requirement-besluiten-move-onto-decidiq-only-when-asked-req-brc-021
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DecisionMigrationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of DecisionMigrationService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionMigrationService::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionMigrationRun::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
class DecisionMigrationServiceEdgesTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * Log lines written during a run, as [level, message, context].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $logged = [];

	/**
	 * Keys deleted from app config during a run.
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/**
	 * Objects handed to saveObject during a run.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * Build the service.
	 *
	 * @param object|null $objectService The object service, or null for an unavailable OpenRegister.
	 * @param callable    $schemaFinder  Answers findByApplicationAndSlug(slug, app).
	 * @param callable    $registerFind  Answers find(slug) with a register id, or throws.
	 *
	 * @return DecisionMigrationService The service under test.
	 */
	private function service(?object $objectService, callable $schemaFinder, callable $registerFind): DecisionMigrationService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'decision_schema' ? '166' : $default)
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				$this->deleted[] = $app . '/' . $key;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('decidiq')->willReturn(true);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($schemaFinder, $registerFind): object {
				if ($id === 'OCA\OpenRegister\Db\SchemaMapper') {
					return new class($schemaFinder) {
						/**
						 * @param callable $finder The answer.
						 */
						public function __construct(private $finder) {
						}

						/**
						 * @param string $slug        The slug.
						 * @param string $application The owning app.
						 *
						 * @return object|null The schema.
						 */
						public function findByApplicationAndSlug(string $slug, string $application): ?object {
							return ($this->finder)($slug, $application);
						}
					};
				}

				return new class($registerFind) {
					/**
					 * @param callable $finder The answer.
					 */
					public function __construct(private $finder) {
					}

					/**
					 * @param string $slug          The register slug.
					 * @param bool   $_rbac         Whether RBAC applies.
					 * @param bool   $_multitenancy Whether tenancy applies.
					 *
					 * @return object The register.
					 */
					public function find(string $slug, bool $_rbac = true, bool $_multitenancy = true): object {
						$id = ($this->finder)($slug);

						return new class($id) {
							/**
							 * @param int $id The id.
							 */
							public function __construct(private int $id) {
							}

							/**
							 * @return int The id.
							 */
							public function getId(): int {
								return $this->id;
							}
						};
					}
				};
			}
		);

		$test = $this;
		$logger = new class($test) extends AbstractLogger {
			/**
			 * @param DecisionMigrationServiceEdgesTest $test The collector.
			 */
			public function __construct(private DecisionMigrationServiceEdgesTest $test) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|Stringable    $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->test->collectLog(level: (string)$level, message: (string)$message, context: $context);
			}
		};

		return new DecisionMigrationService($appConfig, $appManager, $container, $settings, $logger, $this->caseDates());
	}//end service()

	/**
	 * Collect one log line.
	 *
	 * @param string               $level   The level.
	 * @param string               $message The message.
	 * @param array<string, mixed> $context The context.
	 *
	 * @return void
	 */
	public function collectLog(string $level, string $message, array $context): void {
		$this->logged[] = [$level, $message, $context];
	}//end collectLog()

	/**
	 * Collect one written object.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return void
	 */
	public function collectWrite(array $object): void {
		$this->written[] = $object;
	}//end collectWrite()

	/**
	 * A schema finder answering decidiq's decision schema as 339.
	 *
	 * @return callable The finder.
	 */
	private static function decidiqSchema(): callable {
		return static fn (string $slug, string $application): ?object => ($slug === 'decision' && $application === 'decidiq')
			? new class {
				/**
				 * @return int The id.
				 */
				public function getId(): int {
					return 339;
				}
			}
			: null;
	}//end decidiqSchema()

	/**
	 * A register finder answering dossiq as 10 and decidiq as 20.
	 *
	 * @return callable The finder.
	 */
	private static function registers(): callable {
		return static fn (string $slug): int => ($slug === 'decidiq' ? 20 : 10);
	}//end registers()

	/**
	 * An object service whose source schema (166) holds the given rows and
	 * whose save behaviour is configurable.
	 *
	 * @param list<array<string, mixed>> $sources The source rows.
	 * @param callable|null              $onSave  Called with the object; may throw.
	 * @param callable|null              $onRead  Replaces the search; may throw.
	 *
	 * @return object The object service.
	 */
	private function objectService(array $sources, ?callable $onSave = null, ?callable $onRead = null): object {
		return new class($this, $sources, $onSave, $onRead) {
			/**
			 * Queries seen.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Save targets seen, as [register, schema, uuid].
			 *
			 * @var list<array{0: int|string, 1: int|string, 2: string|null}>
			 */
			public array $targets = [];

			/**
			 * @param DecisionMigrationServiceEdgesTest $test    The collector.
			 * @param list<array<string, mixed>>       $sources The source rows.
			 * @param callable|null                    $onSave  Save hook.
			 * @param callable|null                    $onRead  Read hook.
			 */
			public function __construct(
				private DecisionMigrationServiceEdgesTest $test,
				private array $sources,
				private $onSave,
				private $onRead,
			) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;
				if ($this->onRead !== null) {
					return ($this->onRead)($query);
				}

				return ((int)$query['@self']['schema'] === 166 ? $this->sources : []);
			}

			/**
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       Where to.
			 * @param bool                 $_rbac         RBAC.
			 * @param bool                 $_multitenancy Tenancy.
			 *
			 * @return array<string, mixed> The stored object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->targets[] = [$options->target->register, $options->target->schema, $options->uuid];
				if ($this->onSave !== null) {
					($this->onSave)($object);
				}

				$this->test->collectWrite(object: $object);
				return $object;
			}
		};
	}//end objectService()

	/**
	 * Without an object service the run is blocked with the unavailable message,
	 * before any schema id is resolved into a run.
	 *
	 * @return void
	 */
	public function testAnUnavailableObjectServiceBlocksTheRun(): void {
		$summary = $this->service(null, self::decidiqSchema(), self::registers())->migrate(commit: true);

		$this->assertSame(
			[
				'status' => 'blocked',
				'total' => 0,
				'migrated' => 0,
				'skipped' => 0,
				'failed' => 0,
				'detached' => false,
				'message' => 'OpenRegister is unavailable, or one of the two decision schemas could not be resolved.',
			],
			$summary
		);
		$this->assertSame([], $this->deleted);
	}//end testAnUnavailableObjectServiceBlocksTheRun()

	/**
	 * When decidiq has no decision schema the run is blocked and nothing is read.
	 *
	 * @return void
	 */
	public function testAMissingDecidiqSchemaBlocksTheRun(): void {
		$objectService = $this->objectService([['id' => 'a']]);

		$summary = $this->service($objectService, static fn (): ?object => null, self::registers())->migrate(commit: true);

		$this->assertSame('blocked', $summary['status']);
		$this->assertSame('OpenRegister is unavailable, or one of the two decision schemas could not be resolved.', $summary['message']);
		$this->assertSame([], $objectService->queries);
		$this->assertSame([], $this->logged, 'a schema that is simply absent is not a warning');
	}//end testAMissingDecidiqSchemaBlocksTheRun()

	/**
	 * A schema mapper that throws is logged as a warning and blocks the run.
	 *
	 * @return void
	 */
	public function testAThrowingSchemaMapperIsLoggedAndBlocks(): void {
		$finder = static function (): ?object {
			throw new RuntimeException('schema table gone');
		};

		$summary = $this->service($this->objectService([]), $finder, self::registers())->migrate(commit: true);

		$this->assertSame('blocked', $summary['status']);
		$this->assertSame(
			[['warning', 'Dossiq: could not resolve decidiq\'s decision schema', ['exception' => 'schema table gone']]],
			$this->logged
		);
	}//end testAThrowingSchemaMapperIsLoggedAndBlocks()

	/**
	 * A search that throws blocks the run with the reason in the message, and
	 * nothing is written or detached.
	 *
	 * @return void
	 */
	public function testAFailingReadBlocksWithTheReason(): void {
		$read = static function (array $query): array {
			throw new RuntimeException('index offline');
		};
		$objectService = $this->objectService([], null, $read);

		$summary = $this->service($objectService, self::decidiqSchema(), self::registers())->migrate(commit: true);

		$this->assertSame('blocked', $summary['status']);
		$this->assertSame('Could not read the decision rows: index offline', $summary['message']);
		$this->assertSame(0, $summary['total']);
		$this->assertSame([], $this->written);
		$this->assertSame([], $this->deleted);
		// The source read goes to register 10, schema 166, capped at 5000 rows.
		$this->assertSame(['_limit' => 5000, '@self' => ['register' => 10, 'schema' => 166]], $objectService->queries[0]);
	}//end testAFailingReadBlocksWithTheReason()

	/**
	 * When decidiq's register cannot be resolved the target side reads as empty,
	 * every write fails, the failures hold back the detach, and each lookup is
	 * logged as a warning.
	 *
	 * @return void
	 */
	public function testAnUnresolvableTargetRegisterFailsEveryWrite(): void {
		$registers = static function (string $slug): int {
			if ($slug === 'decidiq') {
				throw new RuntimeException('no such register');
			}

			return 10;
		};
		$objectService = $this->objectService([['id' => 'a'], ['uuid' => 'b']]);

		$summary = $this->service($objectService, self::decidiqSchema(), $registers)->migrate(commit: true);

		$this->assertSame(
			['status' => 'ok', 'total' => 2, 'migrated' => 0, 'skipped' => 0, 'failed' => 2, 'detached' => false, 'message' => ''],
			$summary
		);
		$this->assertSame([], $this->written);
		$this->assertSame([], $this->deleted);
		// Only the source schema was searched: the target read stopped at the register.
		$this->assertCount(1, $objectService->queries);

		$warning = ['warning', 'Dossiq: could not resolve the `decidiq` register', ['exception' => 'no such register']];
		$this->assertSame([$warning, $warning, $warning], array_slice($this->logged, 0, 3));
		$this->assertSame(['info', 'Dossiq: besluit migration finished', $summary], $this->logged[3]);
	}//end testAnUnresolvableTargetRegisterFailsEveryWrite()

	/**
	 * An unresolvable source register reads as no rows; a commit over nothing
	 * left to move detaches.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSourceRegisterReadsAsEmpty(): void {
		$registers = static function (string $slug): int {
			if ($slug === 'dossiq') {
				throw new RuntimeException('gone');
			}

			return 20;
		};
		$objectService = $this->objectService([['id' => 'a']]);

		$summary = $this->service($objectService, self::decidiqSchema(), $registers)->migrate(commit: true);

		$this->assertSame(0, $summary['total']);
		$this->assertTrue($summary['detached']);
		$this->assertSame(['dossiq/decision_schema'], $this->deleted);
		$this->assertSame(['warning', 'Dossiq: could not resolve the `dossiq` register', ['exception' => 'gone']], $this->logged[0]);
		// The only search was the target side (register 20, schema 339).
		$this->assertSame([['_limit' => 5000, '@self' => ['register' => 20, 'schema' => 339]]], $objectService->queries);
	}//end testAnUnresolvableSourceRegisterReadsAsEmpty()

	/**
	 * A save that throws is logged with the source id and counts as failed; the
	 * other row still moves, and the failure holds back the detach.
	 *
	 * @return void
	 */
	public function testAThrowingSaveIsLoggedAndCountsAsFailed(): void {
		$save = static function (array $object): void {
			if ($object['externalReference'] === 'dossiq:a') {
				throw new RuntimeException('disk full');
			}
		};
		$objectService = $this->objectService([['id' => 'a', 'title' => 'A'], ['id' => 'b', 'title' => 'B']], $save);

		$summary = $this->service($objectService, self::decidiqSchema(), self::registers())->migrate(commit: true);

		$this->assertSame(1, $summary['failed']);
		$this->assertSame(1, $summary['migrated']);
		$this->assertFalse($summary['detached']);
		$this->assertSame([], $this->deleted);
		$this->assertSame(['B'], array_column($this->written, 'title'));
		$this->assertSame([[20, 339, null], [20, 339, null]], $objectService->targets, 'writes go to decidiq register 20, schema 339, as creates');
		$this->assertSame(
			['error', 'Dossiq: could not migrate a besluit onto decidiq', ['source' => 'a', 'exception' => 'disk full']],
			$this->logged[0]
		);
	}//end testAThrowingSaveIsLoggedAndCountsAsFailed()

	/**
	 * A `runAsSystem` seam is used for the reads, and an answer that is not a
	 * list of rows reads as nothing.
	 *
	 * @return void
	 */
	public function testANonArrayAnswerFromRunAsSystemReadsAsNoRows(): void {
		$objectService = new class {
			/**
			 * Times runAsSystem was called.
			 *
			 * @var int
			 */
			public int $calls = 0;

			/**
			 * @param callable $operation The operation.
			 *
			 * @return mixed Never the rows.
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->calls++;

				return null;
			}
		};

		$summary = $this->service($objectService, self::decidiqSchema(), self::registers())->migrate(commit: false);

		$this->assertSame(
			['status' => 'ok', 'total' => 0, 'migrated' => 0, 'skipped' => 0, 'failed' => 0, 'detached' => false, 'message' => ''],
			$summary
		);
		$this->assertSame(2, $objectService->calls, 'both the source and the target read go through runAsSystem');
		$this->assertSame([], $this->deleted, 'a dry run never detaches');
	}//end testANonArrayAnswerFromRunAsSystemReadsAsNoRows()

	/**
	 * Only a bare `Y-m-d` string is widened. A non-string, a date-time already
	 * and free text are carried across untouched; empty values are left out.
	 *
	 * @return void
	 */
	public function testOnlyABareDateIsWidened(): void {
		$rows = [
			['id' => 'a', 'decisionDate' => 20260901, 'title' => ''],
			['id' => 'b', 'decisionDate' => '2026-09-01T10:00:00+02:00', 'case' => '   '],
			['id' => 'c', 'decisionDate' => '1 september 2026'],
		];

		$this->service($this->objectService($rows), self::decidiqSchema(), self::registers())->migrate(commit: true);

		$this->assertSame([20260901, '2026-09-01T10:00:00+02:00', '1 september 2026'], array_column($this->written, 'decisionDate'));
		$this->assertArrayNotHasKey('title', $this->written[0], 'an empty value is not carried');
		$this->assertArrayNotHasKey('subjectId', $this->written[1], 'a blank case links nothing');
		$this->assertSame(
			['externalReference' => 'dossiq:c', 'decisionType' => 'zgw-besluit', 'lifecycle' => 'decided', 'outcome' => 'adopted', 'decisionDate' => '1 september 2026'],
			$this->written[2]
		);
	}//end testOnlyABareDateIsWidened()
}//end class
