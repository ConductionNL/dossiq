<?php

/**
 * OwningCaseResolver: the case a child object belongs to, directly or through an intermediate object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Any lookup that cannot be completed resolves to no case, so the access check that asks denies.
 */
#[CoversClass(OwningCaseResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
final class OwningCaseResolverTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	/**
	 * The finds the object service double received: [id, register, schema].
	 *
	 * @var array<int, array{0: string, 1: int, 2: int}>
	 */
	private array $finds = [];

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A resolver over an object service holding $objects, configured as given.
	 *
	 * @param array<string, mixed>  $objects Object id to stored value (a Throwable is thrown).
	 * @param array<string, string> $config  Config key to value.
	 * @param bool                  $openRegister Whether an object service exists.
	 *
	 * @return OwningCaseResolver
	 */
	private function resolver(array $objects, array $config = ['register' => '5', 'task_schema' => '20', 'step_schema' => '21'], bool $openRegister = true): OwningCaseResolver {
		$finds = &$this->finds;
		$service = new class($objects, $finds) {
			public function __construct(private array $objects, private array &$finds) {
			}

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$register = $options?->register ?? 0;
				$schema = $options?->schema ?? 0;
				$this->finds[] = [$id, $register, $schema];
				$value = ($this->objects[$id] ?? null);
				if ($value instanceof \Throwable) {
					throw $value;
				}

				return $value;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($openRegister === true ? $service : null);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new OwningCaseResolver($settings, $this->logger);
	}//end resolver()

	/**
	 * An entity-like value that serialises to $data.
	 *
	 * @param mixed $data The serialised value.
	 *
	 * @return object
	 */
	private static function entity(mixed $data): object {
		return new class($data) implements \JsonSerializable {
			public function __construct(private mixed $data) {
			}

			public function jsonSerialize(): mixed {
				return $this->data;
			}
		};
	}//end entity()

	public function testAChildNamesItsCaseInTheConfiguredRegisterAndSchema(): void {
		$resolver = $this->resolver(['t-1' => ['caseId' => 'case-1']]);

		$this->assertSame('case-1', $resolver->resolve('t-1', 'task_schema'));
		$this->assertSame([['t-1', 5, 20]], $this->finds);
	}//end testAChildNamesItsCaseInTheConfiguredRegisterAndSchema()

	public function testTheCaseFieldCanBeNamedAndEntitiesAreSerialised(): void {
		$resolver = $this->resolver(['t-1' => self::entity(['case' => 'case-2'])]);

		$this->assertSame('case-2', $resolver->resolve('t-1', 'task_schema', 'case'));
	}//end testTheCaseFieldCanBeNamedAndEntitiesAreSerialised()

	public function testAChildWithoutACaseOrThatCannotBeReadHasNone(): void {
		$resolver = $this->resolver([
			'empty' => ['caseId' => ''],
			'scalar' => 'not an object',
			'odd' => self::entity('not an array'),
			'plain' => new \stdClass(),
		]);

		$this->assertNull($resolver->resolve('empty', 'task_schema'));
		$this->assertNull($resolver->resolve('scalar', 'task_schema'));
		$this->assertNull($resolver->resolve('odd', 'task_schema'));
		$this->assertNull($resolver->resolve('plain', 'task_schema'));
		$this->assertNull($resolver->resolve('missing', 'task_schema'));
	}//end testAChildWithoutACaseOrThatCannotBeReadHasNone()

	public function testAFailedLookupIsLoggedAndDenied(): void {
		$this->logger->expects($this->once())
			->method('warning')
			->with('Dossiq: owning-case lookup failed — denying: gone');

		$this->assertNull($this->resolver(['t-1' => new RuntimeException('gone')])->resolve('t-1', 'task_schema'));
	}//end testAFailedLookupIsLoggedAndDenied()

	public function testNothingIsLookedUpWithoutAnIdOpenRegisterOrConfiguration(): void {
		$objects = ['t-1' => ['caseId' => 'case-1']];

		$this->assertNull($this->resolver($objects)->resolve('', 'task_schema'));
		$this->assertNull($this->resolver($objects, openRegister: false)->resolve('t-1', 'task_schema'));
		$this->assertNull($this->resolver($objects, ['task_schema' => '20'])->resolve('t-1', 'task_schema'));
		$this->assertNull($this->resolver($objects)->resolve('t-1', 'unconfigured_schema'));
		$this->assertSame([], $this->finds);
	}//end testNothingIsLookedUpWithoutAnIdOpenRegisterOrConfiguration()

	public function testAChildReachesItsCaseThroughTheLinkedObject(): void {
		$resolver = $this->resolver([
			'step-1' => ['task' => 't-1'],
			't-1' => ['case' => 'case-3'],
		]);

		$this->assertSame('case-3', $resolver->resolveVia('step-1', ['schemaKey' => 'step_schema', 'linkField' => 'task', 'viaSchemaKey' => 'task_schema']));
		$this->assertSame([['step-1', 5, 21], ['t-1', 5, 20]], $this->finds);
	}//end testAChildReachesItsCaseThroughTheLinkedObject()

	public function testABrokenLinkResolvesToNoCase(): void {
		$resolver = $this->resolver(['step-1' => ['task' => ''], 'step-2' => ['task' => 'missing']]);

		$this->assertNull($resolver->resolveVia('step-1', ['schemaKey' => 'step_schema', 'linkField' => 'task', 'viaSchemaKey' => 'task_schema']));
		$this->assertNull($resolver->resolveVia('step-2', ['schemaKey' => 'step_schema', 'linkField' => 'task', 'viaSchemaKey' => 'task_schema']));
		$this->assertNull($resolver->resolveVia('unknown', ['schemaKey' => 'step_schema', 'linkField' => 'task', 'viaSchemaKey' => 'task_schema']));
	}//end testABrokenLinkResolvesToNoCase()

	/**
	 * A chain of links of any length reaches its case; a broken or missing link reaches none.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 *
	 * @return void
	 */
	public function testAChainOfAnyLengthReachesItsCase(): void {
		$config = ['register' => '5', 'a_schema' => '30', 'b_schema' => '31', 'c_schema' => '32'];
		$resolver = $this->resolver(
			objects: [
				'a-1' => ['toB' => 'b-1'],
				'b-1' => ['toC' => ['id' => 'c-1']],
				'c-1' => ['case' => 'case-9'],
				'a-2' => ['toB' => 'b-2'],
				'b-2' => ['toC' => ''],
				'a-3' => ['toB' => 'b-3'],
				'b-3' => ['toC' => 'c-3'],
				'c-3' => ['title' => 'names no case'],
			],
			config: $config
		);
		$hops = [['schema' => 'a_schema', 'link' => 'toB'], ['schema' => 'b_schema', 'link' => 'toC']];

		$this->assertSame(expected: 'case-9', actual: $resolver->resolveAlong(objectId: 'a-1', hops: $hops, schemaKey: 'c_schema'));
		$this->assertSame(expected: [['a-1', 5, 30], ['b-1', 5, 31], ['c-1', 5, 32]], actual: $this->finds);
		$this->assertNull(actual: $resolver->resolveAlong(objectId: 'a-2', hops: $hops, schemaKey: 'c_schema'));
		$this->assertNull(actual: $resolver->resolveAlong(objectId: 'missing', hops: $hops, schemaKey: 'c_schema'));
		// The last object is found but names no case: no case, not an empty id.
		$this->assertNull(actual: $resolver->resolveAlong(objectId: 'a-3', hops: $hops, schemaKey: 'c_schema'));
	}//end testAChainOfAnyLengthReachesItsCase()
}//end class
