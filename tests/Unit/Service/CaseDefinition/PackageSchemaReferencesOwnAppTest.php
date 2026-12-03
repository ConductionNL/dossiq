<?php

/**
 * A package seed naming one of this app's own schemas resolves while the app is still being installed.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\PackageSchemaReferences;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * On a fresh `occ app:enable` Nextcloud runs the install repair steps before
 * it records the app as installed, so the app manager says no app is there.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class PackageSchemaReferencesOwnAppTest extends TestCase {

	/**
	 * The references over an instance where the app manager knows no app yet
	 * and register `dossiq` holds schema 85 `lhsMatrixCell`.
	 *
	 * @return PackageSchemaReferences
	 */
	private function references(): PackageSchemaReferences {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(false);

		$registers = new class {
			/**
			 * @param string $slug The register slug.
			 *
			 * @return object The register.
			 */
			public function find(string $slug, bool $_rbac = true, bool $_multitenancy = true): object {
				if ($slug !== 'dossiq') {
					throw new RuntimeException('no register ' . $slug);
				}

				return new class {
					/**
					 * @return int
					 */
					public function getId(): int {
						return 7;
					}

					/**
					 * @return list<int>
					 */
					public function getSchemas(): array {
						return [85];
					}
				};
			}
		};
		$schemas = new class {
			/**
			 * @param string    $slug The schema slug.
			 * @param list<int> $ids  The register's schema ids.
			 *
			 * @return object|null The schema.
			 */
			public function findBySlugInIds(string $slug, array $ids): ?object {
				if ($slug !== 'lhsMatrixCell' || in_array(85, $ids, true) === false) {
					return null;
				}

				return new class {
					/**
					 * @return int
					 */
					public function getId(): int {
						return 85;
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match (true) {
				str_ends_with($id, 'RegisterMapper') => $registers,
				default => $schemas,
			}
		);

		return new PackageSchemaReferences(appManager: $apps, container: $container, logger: new NullLogger());
	}//end references()

	/**
	 * The lhs-matrix cells name dossiq's own `lhsMatrixCell`: they resolve on
	 * the first enable instead of being refused as "dossiq is not installed".
	 *
	 * @return void
	 */
	public function testThisAppsOwnSchemaResolvesDuringItsFirstInstall(): void {
		$group = $this->references()->seedGroup(
			seed: [
				'schema' => ['app' => 'dossiq', 'register' => ['dossiq', 'procest'], 'slug' => 'lhsMatrixCell'],
				'match' => ['behaviourRow', 'consequenceColumn'],
				'rows' => [['behaviourRow' => 'A', 'consequenceColumn' => '1']],
			]
		);

		$this->assertArrayNotHasKey('missing', $group);
		$this->assertSame('7', $group['register']);
		$this->assertSame('85', $group['schema']);
	}//end testThisAppsOwnSchemaResolvesDuringItsFirstInstall()

	/**
	 * Another app the app manager does not know is still not installed.
	 *
	 * @return void
	 */
	public function testAnotherAppThatIsNotInstalledIsStillRefused(): void {
		$found = $this->references()->locate(reference: ['app' => 'decidiq', 'registers' => ['dossiq'], 'slug' => 'lhsMatrixCell']);

		$this->assertNull($found['schema']);
		$this->assertSame("decidiq's schema 'lhsMatrixCell', and decidiq is not installed", $found['reason']);
	}//end testAnotherAppThatIsNotInstalledIsStillRefused()
}//end class
