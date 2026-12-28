<?php

/**
 * A ZGW create cannot be pointed at a stored object through `_directFields`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ZgwNotifications;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * `_directFields` reach the stored payload unmapped. A create whose direct
 * fields name `id`, `uuid` or `@self` is written without them, so it cannot
 * become an update of the object they name.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RuleFlags::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteStore::class)]
class ZgwCreateDropsCallerIdentityTest extends TestCase {

	/**
	 * The payload handed to saveObject() and the uuid it was given.
	 *
	 * @return void
	 */
	public function testACreateDropsIdentityFieldsFromItsDirectFields(): void {
		$mappings = $this->createMock(originalClassName: ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(value: ['sourceRegister' => 'dossiq', 'sourceSchema' => 'caseType', 'propertyMapping' => []]);

		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturn(
			value: [
				'valid' => true,
				'enrichedBody' => [
					'omschrijving' => 'Nieuw zaaktype',
					'_directFields' => ['id' => 'victim-1', 'uuid' => 'victim-1', '@self' => ['id' => 'victim-1'], 'statusTypes' => ['st-1']],
				],
			]
		);

		$objects = new class () {
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/**
			 * Record the write, then stop the request.
			 *
			 * @param array<string, mixed> $object The payload.
			 * @param mixed                ...$rest Register, schema and uuid, by name.
			 *
			 * @return never
			 */
			public function saveObject(array $object, mixed ...$rest): never {
				$rest = LegacyObjectArgs::flatten(args: $rest);
				$this->saved[] = ['object' => $object, 'uuid' => ($rest['uuid'] ?? null)];
				throw new RuntimeException('stop after the write');
			}
		};
		$mapper = new class () {
			/**
			 * Map the inbound body as a passThrough-false mapping does: the declared field only.
			 *
			 * @param mixed                $mapping The mapping.
			 * @param array<string, mixed> $input   The body.
			 *
			 * @return array<string, mixed>
			 */
			public function executeMapping(mixed $mapping, array $input): array {
				return ['title' => (string)($input['omschrijving'] ?? '')];
			}
		};
		$service = new ZgwService(
			zgwMappingService: $mappings,
			notifications: $this->createMock(originalClassName: ZgwNotifications::class),
			operations: new ZgwResourceOperationsFactory(pagination: $this->createMock(originalClassName: ZgwPaginationHelper::class), rules: $rules, logger: new NullLogger()),
			callerAuth: $this->createMock(originalClassName: ZgwCallerAuth::class),
			logger: new NullLogger(),
			fieldMapping: new ZgwFieldMapping(mappingService: $mapper),
		);
		(new ReflectionProperty(class: ZgwService::class, property: 'objectService'))->setValue(objectOrValue: $service, value: $objects);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(value: ['omschrijving' => 'Nieuw zaaktype']);

		$service->resources()->create(request: $request, zgwApi: 'catalogi', resource: 'zaaktypen', caseClosed: null, hasForceer: true);

		$this->assertCount(expectedCount: 1, haystack: $objects->saved);
		$this->assertSame(expected: ['title' => 'Nieuw zaaktype', 'statusTypes' => ['st-1']], actual: $objects->saved[0]['object']);
		$this->assertNull(actual: $objects->saved[0]['uuid']);
	}//end testACreateDropsIdentityFieldsFromItsDirectFields()
}//end class
