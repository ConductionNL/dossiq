<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The listener's edges: an unreadable case, the property entries an intake
 * asks for (read, missing service, failed read), a case of another schema or
 * without a case type, a case type given as an object, and a stored case that
 * names no subject.
 *
 * @spec openspec/specs/case-intake-destination/spec.md#requirement-a-case-type-may-say-what-its-intake-does-to-a-received-case
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CaseTypeIntakeListener;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Intake\CollectionLinkQueue;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge coverage for the case type intake listener.
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseTypeIntakeListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseTypeIntake::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseTypeProperties::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\ReceiptMoment::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class CaseTypeIntakeListenerCoverageTest extends TestCase {

	private const CASE_SCHEMA = 'case-schema-id';

	/**
	 * Links queued: register, case, dossier, subject.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $queued = [];

	/**
	 * Case type ids the resolver was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $resolved = [];

	/**
	 * The listener over a case type whose intake writes property entries.
	 *
	 * @param object|null          $objectService The object service, or null.
	 * @param LoggerInterface|null $logger        The logger.
	 * @param string               $register      The register config value.
	 *
	 * @return CaseTypeIntakeListener
	 */
	private function listener(?object $objectService = null, ?LoggerInterface $logger = null, string $register = 'dossiq'): CaseTypeIntakeListener {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => [
				'case_schema' => self::CASE_SCHEMA,
				'register' => $register,
				'property_definition_schema' => 'property-definition',
			][$key] ?? ''
		);
		$settings->method('getObjectService')->willReturn($objectService);

		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$types->method('effectiveCaseType')->willReturnCallback(
			function (string $caseTypeId): array {
				$this->resolved[] = $caseTypeId;
				return ['portalIntake' => ['answersAt' => 'answers', 'properties' => true, 'dossierAnswer' => 'collectionId']];
			}
		);

		$queue = $this->createMock(originalClassName: CollectionLinkQueue::class);
		$queue->method('queue')->willReturnCallback(
			function (string $register, string $caseId, string $collectionId, string $subjectRef): void {
				$this->queued[] = [$register, $caseId, $collectionId, $subjectRef];
			}
		);

		return new CaseTypeIntakeListener(
			settingsService: $settings,
			caseTypeResolver: $types,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			linkQueue: $queue
		);
	}//end listener()

	/**
	 * A case entity.
	 *
	 * @param array<string, mixed> $payload The case fields.
	 * @param string               $schema  Its schema.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = self::CASE_SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('case-1');

		return $entity;
	}//end entity()

	/**
	 * An object service whose slug search answers the given rows, or throws.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The rows, null to throw.
	 *
	 * @return object
	 */
	private function objectService(?array $rows): object {
		return new class($rows) {
			/**
			 * Filters the search was called with.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>>|null $rows The rows.
			 */
			public function __construct(private readonly ?array $rows) {
			}

			/**
			 * Slug search.
			 *
			 * @param string               $register      Register.
			 * @param string               $schema        Schema.
			 * @param array<string, mixed> $filters       Filters.
			 * @param bool                 $_rbac         RBAC.
			 * @param bool                 $_multitenancy Tenancy.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = $filters;
				if ($this->rows === null) {
					throw new RuntimeException('register down');
				}

				return $this->rows;
			}
		};
	}//end objectService()

	/**
	 * A case whose serialisation throws is left alone and the failure logged.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseIsLoggedAndLeftAlone(): void {
		$entity = new class extends ObjectEntity {
			/**
			 * Throws.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				throw new RuntimeException('broken');
			}
		};
		$entity->setObject(['caseType' => 'ct-1']);
		$before = $entity->getObject();

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Dossiq intake: a received case could not be read',
			['exception' => 'broken']
		);

		$this->listener(logger: $logger)->handle(new ObjectCreatingEvent($entity));

		$this->assertSame(expected: $before, actual: $entity->getObject());
		$this->assertSame(expected: [], actual: $this->resolved);
	}//end testAnUnreadableCaseIsLoggedAndLeftAlone()

	/**
	 * The answers' property entries are read and added to the case.
	 *
	 * @return void
	 */
	public function testPropertyEntriesAreAddedFromTheDefinitions(): void {
		$service = $this->objectService(rows: [['name' => 'kenmerk', 'id' => 'pd-1'], ['name' => 'other', 'id' => 'pd-2']]);
		$entity  = $this->entity(payload: ['caseType' => ['id' => ' ct-1 '], 'answers' => ['kenmerk' => 'K-9']]);

		$this->listener(objectService: $service)->handle(new ObjectCreatingEvent($entity));

		$this->assertSame(
			expected: [['propertyDefinition' => 'pd-1', 'name' => 'kenmerk', 'value' => 'K-9']],
			actual: $entity->getObject()['properties']
		);
		$this->assertSame(expected: [['caseType' => 'ct-1']], actual: $service->calls);
		$this->assertSame(expected: ['ct-1'], actual: $this->resolved);
	}//end testPropertyEntriesAreAddedFromTheDefinitions()

	/**
	 * A case type given as an object by its `@self` id resolves too.
	 *
	 * @return void
	 */
	public function testACaseTypeObjectIsReadByItsSelfId(): void {
		$service = $this->objectService(rows: [['name' => 'kenmerk', 'id' => 'pd-1']]);
		$entity  = $this->entity(payload: ['caseType' => ['@self' => ['id' => 'ct-self']], 'answers' => ['kenmerk' => 'K-9']]);

		$this->listener(objectService: $service)->handle(new ObjectCreatingEvent($entity));

		$this->assertSame(expected: ['ct-self'], actual: $this->resolved);
		$this->assertSame(expected: [['caseType' => 'ct-self']], actual: $service->calls);
	}//end testACaseTypeObjectIsReadByItsSelfId()

	/**
	 * Without an object service, or without a register, no entries are read.
	 *
	 * @return void
	 */
	public function testNoServiceOrNoRegisterAddsNoEntries(): void {
		$entity = $this->entity(payload: ['caseType' => 'ct-1', 'answers' => ['kenmerk' => 'K-9']]);
		$this->listener()->handle(new ObjectCreatingEvent($entity));
		$this->assertArrayNotHasKey(key: 'properties', array: $entity->getObject());

		$service = $this->objectService(rows: [['name' => 'kenmerk', 'id' => 'pd-1']]);
		$second  = $this->entity(payload: ['caseType' => 'ct-1', 'answers' => ['kenmerk' => 'K-9']]);
		$this->listener(objectService: $service, register: '')->handle(new ObjectCreatingEvent($second));
		$this->assertArrayNotHasKey(key: 'properties', array: $second->getObject());
		$this->assertSame(expected: [], actual: $service->calls);
	}//end testNoServiceOrNoRegisterAddsNoEntries()

	/**
	 * A failed definitions read is logged and the case kept without entries.
	 *
	 * @return void
	 */
	public function testAFailedDefinitionsReadIsLoggedAndSkipped(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq intake: the case type property definitions could not be read',
			['caseType' => 'ct-1', 'error' => 'register down']
		);

		$entity = $this->entity(payload: ['caseType' => 'ct-1', 'answers' => ['kenmerk' => 'K-9']]);
		$this->listener(objectService: $this->objectService(rows: null), logger: $logger)->handle(new ObjectCreatingEvent($entity));

		$this->assertArrayNotHasKey(key: 'properties', array: $entity->getObject());
		$this->assertSame(expected: ['kenmerk' => 'K-9'], actual: $entity->getObject()['answers']);
	}//end testAFailedDefinitionsReadIsLoggedAndSkipped()

	/**
	 * A case of another schema, or without a case type, never reaches the resolver.
	 *
	 * @return void
	 */
	public function testAnotherSchemaOrNoCaseTypeIsLeftAlone(): void {
		$service = $this->objectService(rows: [['name' => 'kenmerk', 'id' => 'pd-1']]);
		$other   = $this->entity(payload: ['caseType' => 'ct-1', 'answers' => ['kenmerk' => 'K-9']], schema: 'other-schema');
		$untyped = $this->entity(payload: ['caseType' => '  ', 'answers' => ['kenmerk' => 'K-9']]);

		$listener = $this->listener(objectService: $service);
		$listener->handle(new ObjectCreatingEvent($other));
		$listener->handle(new ObjectCreatingEvent($untyped));

		$this->assertSame(expected: [], actual: $this->resolved);
		$this->assertArrayNotHasKey(key: 'properties', array: $other->getObject());
		$this->assertArrayNotHasKey(key: 'properties', array: $untyped->getObject());
	}//end testAnotherSchemaOrNoCaseTypeIsLeftAlone()

	/**
	 * A schema given as a path ending in the case schema still counts.
	 *
	 * @return void
	 */
	public function testASchemaPathEndingInTheCaseSchemaCounts(): void {
		$entity = $this->entity(payload: ['caseType' => 'ct-1', 'portalSubject' => 'sanne', 'answers' => ['collectionId' => 'd-1']], schema: 'schemas/' . self::CASE_SCHEMA);

		$this->listener()->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: [['dossiq', 'case-1', 'd-1', 'sanne']], actual: $this->queued);
	}//end testASchemaPathEndingInTheCaseSchemaCounts()

	/**
	 * A stored case without a subject queues no link.
	 *
	 * @return void
	 */
	public function testAStoredCaseWithoutASubjectQueuesNothing(): void {
		$entity = $this->entity(payload: ['caseType' => 'ct-1', 'answers' => ['collectionId' => 'd-1']]);

		$this->listener()->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: [], actual: $this->queued);
		$this->assertSame(expected: ['ct-1'], actual: $this->resolved);
	}//end testAStoredCaseWithoutASubjectQueuesNothing()
}//end class
