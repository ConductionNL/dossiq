<?php

/**
 * RelatedCaseStarter refusals: no storage, an unreadable object, a refused or id-less write, entity rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Service\RelatedCaseStarter;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Each refusal is named by its code; entities are read through jsonSerialize().
 *
 */
#[CoversClass(\OCA\Dossiq\Service\RelatedCaseStarter::class)]
class RelatedCaseStarterCoverageTest extends TestCase {

	/**
	 * The starter over a scripted object service.
	 *
	 * @param object|null           $objects The object service, or null.
	 * @param array<string, string> $config  Config overrides.
	 * @param LoggerInterface|null  $logger  The logger.
	 *
	 * @return RelatedCaseStarter
	 */
	private function starter(?object $objects, array $config = [], ?LoggerInterface $logger = null): RelatedCaseStarter {
		$values = array_merge(['register' => 'dossiq', 'case_schema' => 'case', 'case_type_schema' => 'caseType'], $config);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		$relations = $this->createMock(originalClassName: CaseRelationServiceInterface::class);
		$relations->method('addRelation')->willReturn(['ok' => true]);

		return new RelatedCaseStarter($settings, $relations, $logger ?? $this->createMock(originalClassName: LoggerInterface::class));
	}//end starter()

	/**
	 * An object service whose find and saveObject run the given closures.
	 *
	 * @param callable $find The find behaviour.
	 * @param callable $save The saveObject behaviour.
	 *
	 * @return object
	 */
	private function objects(callable $find, callable $save): object {
		return new class($find, $save) {
			/** @var callable */
			private $find;
			/** @var callable */
			private $save;

			/**
			 * @param callable $find Find.
			 * @param callable $save Save.
			 */
			public function __construct(callable $find, callable $save) {
				$this->find = $find;
				$this->save = $save;
			}

			/**
			 * @param string                 $id      Id.
			 * @param ObjectFindOptions|null $options Options.
			 * @return mixed
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): mixed {
				return ($this->find)($id);
			}

			/**
			 * @param array<string, mixed> $object  Object.
			 * @param ObjectSaveOptions    $options Options.
			 * @return mixed
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): mixed {
				return ($this->save)($object);
			}
		};
	}//end objects()

	/**
	 * An entity serialising to the given value.
	 *
	 * @param mixed $data The serialised value.
	 *
	 * @return JsonSerializable
	 */
	private function entity(mixed $data): JsonSerializable {
		return new class($data) implements JsonSerializable {
			/**
			 * @param mixed $data Data.
			 */
			public function __construct(private mixed $data) {
			}

			/**
			 * @return mixed
			 */
			public function jsonSerialize(): mixed {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * Assert start() refuses with the given code.
	 *
	 * @param RelatedCaseStarter $starter The starter.
	 * @param string             $code    The expected code.
	 *
	 * @return RuntimeException
	 */
	private function refuses(RelatedCaseStarter $starter, string $code): RuntimeException {
		try {
			$starter->start('case-1', 'type-1');
		} catch (RuntimeException $e) {
			$this->assertSame($code, $e->getMessage());
			return $e;
		}

		$this->fail('Expected refusal ' . $code);
	}//end refuses()

	/**
	 * Without an object service there is no storage.
	 *
	 * @return void
	 */
	public function testNoObjectServiceIsStorageUnavailable(): void {
		$this->refuses($this->starter(objects: null), 'storage_unavailable');
	}//end testNoObjectServiceIsStorageUnavailable()

	/**
	 * Without a register there is no storage.
	 *
	 * @return void
	 */
	public function testNoRegisterIsStorageUnavailable(): void {
		$objects = $this->objects(find: static fn () => null, save: static fn () => null);
		$this->refuses($this->starter(objects: $objects, config: ['register' => '']), 'storage_unavailable');
	}//end testNoRegisterIsStorageUnavailable()

	/**
	 * An unconfigured case schema cannot find the source.
	 *
	 * @return void
	 */
	public function testUnconfiguredCaseSchemaIsCaseNotFound(): void {
		$objects = $this->objects(find: static fn () => ['id' => 'x'], save: static fn () => null);
		$this->refuses($this->starter(objects: $objects, config: ['case_schema' => '']), 'case_not_found');
	}//end testUnconfiguredCaseSchemaIsCaseNotFound()

	/**
	 * A find that throws is the missing code, chaining the cause.
	 *
	 * @return void
	 */
	public function testThrowingFindIsCaseNotFoundWithCause(): void {
		$objects = $this->objects(
			find: static function (): never {
				throw new \LogicException('db down');
			},
			save: static fn () => null
		);
		$e = $this->refuses($this->starter(objects: $objects), 'case_not_found');
		$this->assertInstanceOf(\LogicException::class, $e->getPrevious());
	}//end testThrowingFindIsCaseNotFoundWithCause()

	/**
	 * An entity serialising to a non-array reads as absent.
	 *
	 * @return void
	 */
	public function testEntityWithScalarSerialisationIsNotFound(): void {
		$objects = $this->objects(find: fn () => $this->entity('scalar'), save: static fn () => null);
		$e = $this->refuses($this->starter(objects: $objects), 'case_not_found');
		// Read as absent, not a failed read: no cause is chained.
		$this->assertNull($e->getPrevious());
	}//end testEntityWithScalarSerialisationIsNotFound()

	/**
	 * A refused write is logged and refused as start_failed.
	 *
	 * @return void
	 */
	public function testRefusedWriteIsStartFailed(): void {
		$objects = $this->objects(
			find: fn (string $id) => $this->entity(['id' => $id, 'title' => 'T']),
			save: static function (): never {
				throw new \LogicException('validation');
			}
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'RelatedCaseStarter: could not write the case',
			['exception' => 'validation']
		);
		$this->refuses($this->starter(objects: $objects, logger: $logger), 'start_failed');
	}//end testRefusedWriteIsStartFailed()

	/**
	 * A write that answers no id is refused as start_failed.
	 *
	 * @return void
	 */
	public function testWriteWithoutIdIsStartFailed(): void {
		$objects = $this->objects(
			find: static fn (string $id) => ['id' => $id],
			save: static fn (array $object) => $object
		);
		$this->refuses($this->starter(objects: $objects), 'start_failed');
	}//end testWriteWithoutIdIsStartFailed()

	/**
	 * Entities read through jsonSerialize() all the way to the written case.
	 *
	 * @return void
	 */
	public function testEntitiesAreReadThroughJsonSerialize(): void {
		$objects = $this->objects(
			find: fn (string $id) => $this->entity(['id' => $id, 'title' => 'Bron']),
			save: fn (array $object) => $this->entity($object + ['id' => 'new-1'])
		);
		$created = $this->starter(objects: $objects)->start('case-1', 'type-1');

		$this->assertSame('new-1', $created['id']);
		$this->assertSame('Bron', $created['title']);
		$this->assertSame('type-1', $created['caseType']);
		$this->assertTrue($created['linked']);
	}//end testEntitiesAreReadThroughJsonSerialize()
}//end class
