<?php

/**
 * ObjectActionRight reads the schema definition without tenant or RBAC scoping.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\ObjectActionRight;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A handler whose active organisation does not own the case schema is still asked.
 *
 * Seen live (5 Dec 2026, Zuiddrecht set): the case schema belongs to the
 * Default organisation, the handler's active organisation is Gemeente
 * Zuiddrecht, and a scoped SchemaMapper::find threw "Schema not found", so
 * every action (handle, read, update, claim) was refused to the assignee
 * and GET /api/access-links/case/{id} answered 403.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Access\ObjectActionRight::class)]
class ObjectActionRightSchemaScopeTest extends TestCase {

	/**
	 * The schema is looked up with RBAC and multitenancy off, and the handler's answer is returned.
	 *
	 * @return void
	 */
	public function testTheSchemaIsReadUnscoped(): void {
		$mapper = new class {

			/**
			 * The arguments of each lookup.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Finds the schema only when asked unscoped, as for a caller whose organisation does not own it.
			 *
			 * @param string|int     $id            The schema id.
			 * @param array|null     $_extend       Extensions.
			 * @param boolean        $_rbac         Whether RBAC applies.
			 * @param boolean        $_multitenancy Whether tenancy applies.
			 *
			 * @return object The schema stand-in.
			 */
			public function find(string|int $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true): object {
				$this->calls[] = [$id, $_rbac, $_multitenancy];
				if ($_rbac === true || $_multitenancy === true) {
					throw new RuntimeException("Schema not found (id='" . $id . "', multitenancy=true, rbac=true)");
				}

				return new \stdClass();
			}//end find()
		};

		$handler = new class {

			/**
			 * Grants every question.
			 *
			 * @param mixed ...$args The question.
			 *
			 * @return boolean Always true.
			 */
			public function hasPermission(mixed ...$args): bool {
				return true;
			}//end hasPermission()
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				['OCA\OpenRegister\Service\Object\PermissionHandler', $handler],
				['OCA\OpenRegister\Db\SchemaMapper', $mapper],
			]
		);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);

		$right = new ObjectActionRight(
			appManager: $apps,
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		self::assertTrue(
			condition: $right->permits(object: new \stdClass(), schema: '229', action: 'handle', userId: 'pieter'),
			message: 'a schema the caller\'s organisation does not own refused the action'
		);
		self::assertSame(expected: [['229', false, false]], actual: $mapper->calls);
	}//end testTheSchemaIsReadUnscoped()
}//end class
