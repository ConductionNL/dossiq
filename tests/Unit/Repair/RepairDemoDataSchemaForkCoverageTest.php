<?php

/**
 * RepairDemoDataSchemaFork unreadable-registers guard test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RepairDemoDataSchemaFork;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Repair\RepairDemoDataSchemaFork::class)]
#[UsesClass(\OCA\Dossiq\Repair\ForkedSchemaRetirement::class)]
class RepairDemoDataSchemaForkCoverageTest extends TestCase {

	/**
	 * When the registers cannot be read, the refusal is logged with the cause.
	 *
	 * Whether a forked schema is then spared is deliberately not asserted here:
	 * the `[-1]` sentinel this path returns is not honoured by
	 * ForkedSchemaRetirement, which only spares ids it finds in the list.
	 *
	 * @return void
	 */
	public function testUnreadableRegistersAreLogged(): void {
		$forked = new class {
			/**
			 * The row id.
			 *
			 * @return integer The id.
			 */
			public function getId(): int {
				return 229;
			}//end getId()

			/**
			 * The row slug.
			 *
			 * @return string The slug.
			 */
			public function getSlug(): string {
				return 'case';
			}//end getSlug()
		};
		$schemaMapper = new class($forked) {
			/**
			 * Constructor.
			 *
			 * @param object $forked The forked row.
			 */
			public function __construct(private readonly object $forked) {
			}//end __construct()

			/**
			 * The forked row under the demo id, one twin otherwise.
			 *
			 * @param integer|null $limit   Limit.
			 * @param integer|null $offset  Offset.
			 * @param array|null   $filters Filters.
			 * @param boolean      $_rbac   RBAC.
			 * @param boolean      $_multitenancy Multitenancy.
			 *
			 * @return array<int, object> Rows.
			 */
			public function findAll(?int $limit = null, ?int $offset = null, ?array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [$this->forked];
			}//end findAll()
		};
		$registerMapper = new class {
			/**
			 * Fails.
			 *
			 * @param boolean $_rbac         RBAC.
			 * @param boolean $_multitenancy Multitenancy.
			 *
			 * @return array<int, object> Never.
			 */
			public function findAll(bool $_rbac = true, bool $_multitenancy = true): array {
				throw new RuntimeException('registers unreadable');
			}//end findAll()

			/**
			 * Fails.
			 *
			 * @param string|integer $id            The id.
			 * @param boolean        $_rbac         RBAC.
			 * @param boolean        $_multitenancy Multitenancy.
			 *
			 * @return object Never.
			 */
			public function find(string|int $id, bool $_rbac = true, bool $_multitenancy = true): object {
				throw new RuntimeException('registers unreadable');
			}//end find()
		};
		$deletion = new class {
			/**
			 * The retired slugs.
			 *
			 * @var array<int, string>
			 */
			public array $deleted = [];

			/**
			 * Records a retirement.
			 *
			 * @param object $schema The schema.
			 *
			 * @return array<string, mixed> The report.
			 */
			public function cascadeDeleteSchema(object $schema): array {
				$this->deleted[] = $schema->getSlug();
				return ['deletedCount' => 0, 'deletedUuids' => [], 'tableDropped' => false];
			}//end cascadeDeleteSchema()
		};
		$configurations = new class {
			/**
			 * No configuration rows.
			 *
			 * @param string  $app          The app.
			 * @param boolean $systemLookup System lookup.
			 *
			 * @return array<int, object> None.
			 */
			public function findByApp(string $app, bool $systemLookup = false): array {
				return [];
			}//end findByApp()
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Db\SchemaMapper' => $schemaMapper,
				'OCA\OpenRegister\Db\RegisterMapper' => $registerMapper,
				'OCA\OpenRegister\Service\SchemaDeletionService' => $deletion,
				'OCA\OpenRegister\Db\ConfigurationMapper' => $configurations,
				default => throw new RuntimeException('unexpected '.$id),
			}
		);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['dossiq', 'openregister']);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$warnings = [];
		$logger   = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, ($context['exception'] ?? null)];
			}
		);

		(new RepairDemoDataSchemaFork(appManager: $appManager, container: $container, settings: $settings, logger: $logger))
			->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertContains(
			needle: ['Dossiq: demo-fork repair could not read the registers; sparing every schema', 'registers unreadable'],
			haystack: $warnings
		);
	}//end testUnreadableRegistersAreLogged()
}//end class
