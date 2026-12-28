<?php

/**
 * Tests for ObjectActionRight: both handler shapes, the object's own schema and owner, and failing closed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\ObjectActionRight;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * OpenRegister main's evaluator for ObjectActionRight: one PermissionAsk, recording it.
 */
class ActionRightAskHandlerDouble {

	/**
	 * The question last asked.
	 *
	 * @var PermissionAsk|null
	 */
	public ?PermissionAsk $asked = null;

	/**
	 * Whether RBAC applied to the last question.
	 *
	 * @var bool|null
	 */
	public ?bool $rbac = null;

	/**
	 * Constructor.
	 *
	 * @param mixed $answer What to answer.
	 */
	public function __construct(
		private readonly mixed $answer = true,
	) {
	}//end __construct()

	/**
	 * Answer a permission question.
	 *
	 * @param PermissionAsk $ask   The question.
	 * @param bool          $_rbac Whether RBAC applies.
	 *
	 * @return mixed The answer.
	 */
	public function hasPermission(PermissionAsk $ask, bool $_rbac = true): mixed {
		$this->asked = $ask;
		$this->rbac = $_rbac;
		return $this->answer;
	}//end hasPermission()
}//end class

/**
 * The older evaluator for ObjectActionRight: named arguments, recording them.
 */
class ActionRightNamedHandlerDouble {

	/**
	 * The named arguments of the last question.
	 *
	 * @var array<string, mixed>
	 */
	public array $asked = [];

	/**
	 * Constructor.
	 *
	 * @param mixed $answer What to answer.
	 */
	public function __construct(
		private readonly mixed $answer = true,
	) {
	}//end __construct()

	/**
	 * Answer a permission question.
	 *
	 * @param object      $schema      The schema.
	 * @param string      $action      The verb.
	 * @param string|null $userId      The user.
	 * @param string|null $objectOwner The owner.
	 * @param bool        $_rbac       Whether RBAC applies.
	 * @param object|null $object      The object.
	 *
	 * @return mixed The answer.
	 */
	public function hasPermission(object $schema, string $action, ?string $userId = null, ?string $objectOwner = null, bool $_rbac = true, ?object $object = null): mixed {
		$this->asked = ['schema' => $schema, 'action' => $action, 'userId' => $userId, 'objectOwner' => $objectOwner, '_rbac' => $_rbac, 'object' => $object];
		return $this->answer;
	}//end hasPermission()
}//end class

/**
 * The action right is OpenRegister's answer, in either handler shape, and no answer is a refusal.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Access\ObjectActionRight::class)]
class ObjectActionRightCoverageTest extends TestCase {

	/**
	 * The schema ids the lookup was asked for.
	 *
	 * @var array<int, string|int>
	 */
	private array $lookedUp = [];

	/**
	 * Build the right over a handler and a schema entity.
	 *
	 * @param object|null          $handler   The evaluator, or null when resolving it throws.
	 * @param object               $schema    The schema entity the lookup answers with.
	 * @param bool                 $installed Whether OpenRegister is installed.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return ObjectActionRight The right.
	 */
	private function right(?object $handler, object $schema, bool $installed = true, ?LoggerInterface $logger = null): ObjectActionRight {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->with('openregister')->willReturn($installed);

		$test = $this;
		$mapper = new class($schema, $test) {
			/**
			 * Constructor.
			 *
			 * @param object                        $schema The schema to answer with.
			 * @param ObjectActionRightCoverageTest $test   Collects the ids.
			 */
			public function __construct(private object $schema, private ObjectActionRightCoverageTest $test) {
			}//end __construct()

			/**
			 * Find a schema.
			 *
			 * @param string|int $id The id or slug.
			 *
			 * @return object The schema.
			 */
			public function find(string|int $id): object {
				$this->test->recordLookup(id: $id);
				return $this->schema;
			}//end find()
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $name) use ($handler, $mapper): object {
				if ($name === 'OCA\OpenRegister\Db\SchemaMapper') {
					return $mapper;
				}

				if ($handler === null) {
					throw new RuntimeException('no handler');
				}

				return $handler;
			}
		);

		return new ObjectActionRight(
			appManager: $apps,
			container: $container,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end right()

	/**
	 * Record a schema lookup.
	 *
	 * @param string|int $id The id looked up.
	 *
	 * @return void
	 */
	public function recordLookup(string|int $id): void {
		$this->lookedUp[] = $id;
	}//end recordLookup()

	/**
	 * An object naming an owner and a schema.
	 *
	 * @param mixed $owner  The owner it reports.
	 * @param mixed $schema The schema it reports.
	 *
	 * @return object The object.
	 */
	private function namedObject(mixed $owner, mixed $schema): object {
		return new class($owner, $schema) {
			/**
			 * Constructor.
			 *
			 * @param mixed $owner  The owner.
			 * @param mixed $schema The schema.
			 */
			public function __construct(private mixed $owner, private mixed $schema) {
			}//end __construct()

			/**
			 * The owner.
			 *
			 * @return mixed
			 */
			public function getOwner(): mixed {
				return $this->owner;
			}//end getOwner()

			/**
			 * The schema.
			 *
			 * @return mixed
			 */
			public function getSchema(): mixed {
				return $this->schema;
			}//end getSchema()
		};
	}//end namedObject()

	/**
	 * Without OpenRegister nothing is asked and the action is refused.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheActionIsRefused(): void {
		$handler = new ActionRightNamedHandlerDouble();
		$right = $this->right(handler: $handler, schema: new \stdClass(), installed: false);

		self::assertFalse(condition: $right->permits(object: new \stdClass(), schema: '5', action: 'read'));
		self::assertSame(expected: [], actual: $handler->asked);
		self::assertSame(expected: [], actual: $this->lookedUp);
	}//end testWithoutOpenRegisterTheActionIsRefused()

	/**
	 * A handler that cannot be resolved is logged and the action refused.
	 *
	 * @return void
	 */
	public function testAnUnresolvableHandlerIsLoggedAndRefused(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not say'),
			['exception' => 'no handler', 'schema' => '5', 'action' => 'handle']
		);

		$right = $this->right(handler: null, schema: new \stdClass(), logger: $logger);
		self::assertFalse(condition: $right->permits(object: new \stdClass(), schema: '5', action: 'handle'));
	}//end testAnUnresolvableHandlerIsLoggedAndRefused()

	/**
	 * A handler with no hasPermission() at all throws on the call, which is a refusal.
	 *
	 * @return void
	 */
	public function testAHandlerWithoutHasPermissionIsRefused(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$right = $this->right(handler: new \stdClass(), schema: new \stdClass(), logger: $logger);
		self::assertFalse(condition: $right->permits(object: new \stdClass(), schema: '5', action: 'read'));
	}//end testAHandlerWithoutHasPermissionIsRefused()

	/**
	 * The named-argument handler gets the object's own schema and owner, the verb and the user.
	 *
	 * @return void
	 */
	public function testTheNamedHandlerIsAskedAboutTheObjectsOwnSchemaAndOwner(): void {
		$handler = new ActionRightNamedHandlerDouble(answer: true);
		$schema = new \stdClass();
		$object = $this->namedObject(owner: 'anja', schema: 42);
		$right = $this->right(handler: $handler, schema: $schema);

		self::assertTrue(condition: $right->permits(object: $object, schema: 'fallback', action: 'claim', userId: 'pieter'));
		self::assertSame(expected: ['42'], actual: $this->lookedUp);
		self::assertSame(
			expected: ['schema' => $schema, 'action' => 'claim', 'userId' => 'pieter', 'objectOwner' => 'anja', '_rbac' => true, 'object' => $object],
			actual: $handler->asked
		);
	}//end testTheNamedHandlerIsAskedAboutTheObjectsOwnSchemaAndOwner()

	/**
	 * An empty schema and owner on the object fall back to the caller's schema and no owner.
	 *
	 * @return void
	 */
	public function testAnEmptySchemaAndOwnerFallBack(): void {
		$handler = new ActionRightNamedHandlerDouble(answer: true);
		$object = $this->namedObject(owner: '', schema: '');
		$right = $this->right(handler: $handler, schema: new \stdClass());

		self::assertTrue(condition: $right->permits(object: $object, schema: 'fallback', action: 'read'));
		self::assertSame(expected: ['fallback'], actual: $this->lookedUp);
		self::assertNull(actual: $handler->asked['objectOwner']);
		self::assertNull(actual: $handler->asked['userId']);
	}//end testAnEmptySchemaAndOwnerFallBack()

	/**
	 * Only a literal true is a grant: a truthy non-bool answer is a refusal.
	 *
	 * @return void
	 */
	public function testOnlyALiteralTrueGrants(): void {
		$right = $this->right(handler: new ActionRightNamedHandlerDouble(answer: 1), schema: new \stdClass());
		self::assertFalse(condition: $right->permits(object: new \stdClass(), schema: '5', action: 'read'));

		$right = $this->right(handler: new ActionRightNamedHandlerDouble(answer: false), schema: new \stdClass());
		self::assertFalse(condition: $right->permits(object: new \stdClass(), schema: '5', action: 'read'));
	}//end testOnlyALiteralTrueGrants()

	/**
	 * A handler taking one PermissionAsk gets the question in that shape.
	 *
	 * @return void
	 */
	public function testAHandlerTakingAPermissionAskIsAskedInThatShape(): void {
		$handler = new ActionRightAskHandlerDouble(answer: true);
		$schema = new Schema();
		$object = new class extends ObjectEntity {
			/**
			 * The owner.
			 *
			 * @return string|null
			 */
			public function getOwner(): ?string {
				return 'anja';
			}//end getOwner()
		};
		$object->setSchema('42');

		$right = $this->right(handler: $handler, schema: $schema);
		self::assertTrue(condition: $right->permits(object: $object, schema: 'caseType', action: 'handle', userId: 'pieter'));
		self::assertSame(expected: ['42'], actual: $this->lookedUp);
		self::assertSame(expected: $schema, actual: $handler->asked->schema);
		self::assertSame(expected: 'handle', actual: $handler->asked->action);
		self::assertSame(expected: 'pieter', actual: $handler->asked->userId);
		self::assertSame(expected: 'anja', actual: $handler->asked->objectOwner);
		self::assertSame(expected: $object, actual: $handler->asked->object);
		self::assertTrue(condition: $handler->rbac);
	}//end testAHandlerTakingAPermissionAskIsAskedInThatShape()

	/**
	 * The PermissionAsk handler's refusal is passed on.
	 *
	 * @return void
	 */
	public function testAPermissionAskRefusalIsPassedOn(): void {
		$object = new ObjectEntity();
		$object->setSchema('42');
		$right = $this->right(handler: new ActionRightAskHandlerDouble(answer: false), schema: new Schema());
		self::assertFalse(condition: $right->permits(object: $object, schema: 'caseType', action: 'handle'));
	}//end testAPermissionAskRefusalIsPassedOn()
}//end class
