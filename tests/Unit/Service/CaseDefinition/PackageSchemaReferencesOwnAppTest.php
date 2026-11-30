<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A package seed that names dossiq's own schema resolves while dossiq is
 * still installing: on the first `occ app:enable dossiq` IAppManager answers
 * that dossiq is not installed (installed_version is written after the
 * install repair steps), and lhs-matrix's cells were refused.
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-default-lhs-matrix-ships-as-a-case-definition-package
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\PackageSchemaReferences;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Own-app schema references on a first install.
 */
class PackageSchemaReferencesOwnAppTest extends TestCase {
	/**
	 * A container whose register holds one schema, `lhsMatrixCell`, as id 7.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerWithCellSchema(): ContainerInterface {
		$register = new class {
			/**
			 * @return int The register id.
			 */
			public function getId(): int {
				return 3;
			}

			/**
			 * @return array<int, int> The schema ids it holds.
			 */
			public function getSchemas(): array {
				return [7];
			}
		};
		$registerMapper = new class($register) {
			/**
			 * @param object $register The register every slug answers with.
			 */
			public function __construct(private object $register) {
			}

			/**
			 * @param string $slug The register slug.
			 * @return object The register.
			 */
			public function find(string $slug, bool $rbac = true, bool $multitenancy = true): object {
				return $this->register;
			}
		};
		$schemaMapper = new class {
			/**
			 * @param string          $slug The schema slug.
			 * @param array<int, int> $ids  The schema ids to look in.
			 * @return object|null The schema, or null.
			 */
			public function findBySlugInIds(string $slug, array $ids): ?object {
				if ($slug !== 'lhsMatrixCell') {
					return null;
				}

				return new class {
					/**
					 * @return int The schema id.
					 */
					public function getId(): int {
						return 7;
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => str_ends_with($id, 'RegisterMapper') === true ? $registerMapper : $schemaMapper
		);

		return $container;
	}//end containerWithCellSchema()

	/**
	 * Dossiq's own schema is found although the app manager says dossiq is not installed yet.
	 *
	 * @return void
	 */
	public function testOwnSchemaResolvesWhileDossiqIsInstalling(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(false);
		$references = new PackageSchemaReferences(
			appManager: $appManager,
			container: $this->containerWithCellSchema(),
			logger: $this->createMock(LoggerInterface::class),
		);

		$found = $references->locate(reference: ['app' => 'dossiq', 'registers' => ['dossiq', 'procest'], 'slug' => 'lhsMatrixCell']);

		$this->assertSame(['register' => '3', 'schema' => '7', 'reason' => ''], $found);
	}//end testOwnSchemaResolvesWhileDossiqIsInstalling()

	/**
	 * Another app's schema still needs that app installed, and says so.
	 *
	 * @return void
	 */
	public function testAnotherAppsSchemaStillNeedsThatApp(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(false);
		$references = new PackageSchemaReferences(
			appManager: $appManager,
			container: $this->containerWithCellSchema(),
			logger: $this->createMock(LoggerInterface::class),
		);

		$found = $references->locate(reference: ['app' => 'integriq', 'registers' => ['integriq'], 'slug' => 'lhsMatrixCell']);

		$this->assertNull($found['schema']);
		$this->assertStringContainsString('integriq is not installed', $found['reason']);
	}//end testAnotherAppsSchemaStillNeedsThatApp()
}//end class
