<?php

/**
 * Dossiq Linkable Object Types Test
 *
 * The Link object form offers every OpenRegister schema outside dossiq's own
 * register, by name, so an object type an administrator adds is offered.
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
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Catalogue;

use OCA\Dossiq\Service\Catalogue\LinkableObjectTypes;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;

/**
 * The object types a case can link.
 */
final class LinkableObjectTypesTest extends TestCase {
	/**
	 * A schema an administrator made is offered; dossiq's own record schemas,
	 * a schema an app ships and a mirror of Nextcloud data are not; each name
	 * once, sorted, a schema without a title by its slug.
	 *
	 * @return void
	 */
	public function testOffersTheSchemasOutsideDossiqsRegister(): void {
		$schemas = [
			self::schema(id: 1, title: 'Case', slug: 'case'),
			self::schema(id: 2, title: 'Task', slug: 'task'),
			self::schema(id: 7, title: 'Tree', slug: 'tree'),
			self::schema(id: 8, title: 'building', slug: 'building'),
			self::schema(id: 9, title: '', slug: 'vehicle'),
			self::schema(id: 10, title: 'Tree', slug: 'tree-2'),
			self::schema(id: 11, title: ' ', slug: ' '),
			self::schema(id: 12, title: 'Flow', slug: 'flow', application: 'openregister'),
			self::schema(id: 13, title: 'nc-contact', slug: 'nc-contact', configuration: ['x-openregister-object-source' => ['app' => 'contacts']]),
			self::schema(id: 14, title: 'Client', slug: 'client', application: 'pipelinq'),
		];

		$types = new LinkableObjectTypes($this->settings(register: 'dossiq', own: ['1', 2], schemas: $schemas));

		$this->assertSame(
			[
				['value' => 'building', 'label' => 'building'],
				['value' => 'Tree', 'label' => 'Tree'],
				['value' => 'vehicle', 'label' => 'vehicle'],
			],
			$types->list()
		);
	}

	/**
	 * A register that does not resolve leaves nothing out rather than failing.
	 *
	 * @return void
	 */
	public function testAnUnresolvedRegisterLeavesNothingOut(): void {
		$types = new LinkableObjectTypes($this->settings(register: 'dossiq', own: null, schemas: [self::schema(id: 1, title: 'Case', slug: 'case')]));

		$this->assertSame([['value' => 'Case', 'label' => 'Case']], $types->list());
	}

	/**
	 * With no register configured, no register is read and nothing is left out.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterLeavesNothingOut(): void {
		$types = new LinkableObjectTypes($this->settings(register: '', own: ['1'], schemas: [self::schema(id: 1, title: 'Case', slug: 'case')]));

		$this->assertSame([['value' => 'Case', 'label' => 'Case']], $types->list());
	}

	/**
	 * Without OpenRegister the read fails, so the caller answers 503.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheReadFails(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);

		$this->expectException(RuntimeException::class);
		(new LinkableObjectTypes($settings))->list();
	}

	/**
	 * Settings that hand out a schema mapper and a register mapper.
	 *
	 * @param string                  $register The configured register.
	 * @param array<int, mixed>|null  $own      The register's schema ids, null when it does not resolve.
	 * @param array<int, object>      $schemas  Every schema.
	 *
	 * @return SettingsService The settings.
	 */
	private function settings(string $register, ?array $own, array $schemas): SettingsService {
		$schemaMapper = new class($schemas) {
			/**
			 * @param array<int, object> $schemas Every schema.
			 */
			public function __construct(private array $schemas) {
			}

			/**
			 * @param \OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions $search The search conditions.
			 * @param \OCA\OpenRegister\Db\SchemaListing\SchemaPage             $page   The page.
			 *
			 * @return array<int, object> Every schema.
			 */
			public function listSchemas(\OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions $search, \OCA\OpenRegister\Db\SchemaListing\SchemaPage $page): array {
				return $this->schemas;
			}
		};
		$registerMapper = new class($own) {
			/**
			 * @param array<int, mixed>|null $own The schema ids.
			 */
			public function __construct(private ?array $own) {
			}

			/**
			 * @param mixed ...$args The register and flags.
			 *
			 * @return object The register.
			 */
			public function find(mixed ...$args): object {
				if ($this->own === null) {
					throw new DoesNotExistException('no such register');
				}
				$own = $this->own;
				return new class($own) {
					/**
					 * @param array<int, mixed> $own The schema ids.
					 */
					public function __construct(private array $own) {
					}

					/**
					 * @return array<int, mixed> The schema ids.
					 */
					public function getSchemas(): array {
						return $this->own;
					}
				};
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => $key === 'register' ? $register : '');
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static fn (string $class): ?object => str_ends_with($class, 'SchemaMapper') ? $schemaMapper : $registerMapper
		);

		return $settings;
	}

	/**
	 * A schema with an id, a title and a slug.
	 *
	 * @param int    $id    The id.
	 * @param string $title The title.
	 * @param string                    $slug          The slug.
	 * @param string|null               $application   The app that ships it.
	 * @param array<string, mixed>|null $configuration Its configuration.
	 *
	 * @return object The schema.
	 */
	private static function schema(int $id, string $title, string $slug, ?string $application = null, ?array $configuration = null): object {
		return new class($id, $title, $slug, $application, $configuration) {
			/**
			 * @param int                       $id            The id.
			 * @param string                    $title         The title.
			 * @param string                    $slug          The slug.
			 * @param string|null               $application   The app that ships it.
			 * @param array<string, mixed>|null $configuration Its configuration.
			 */
			public function __construct(private int $id, private string $title, private string $slug, private ?string $application, private ?array $configuration) {
			}

			/** @return string|null The app that ships it. */
			public function getApplication(): ?string {
				return $this->application;
			}

			/** @return array<string, mixed>|null Its configuration. */
			public function getConfiguration(): ?array {
				return $this->configuration;
			}

			/** @return int The id. */
			public function getId(): int {
				return $this->id;
			}

			/** @return string The title. */
			public function getTitle(): string {
				return $this->title;
			}

			/** @return string The slug. */
			public function getSlug(): string {
				return $this->slug;
			}
		};
	}
}
