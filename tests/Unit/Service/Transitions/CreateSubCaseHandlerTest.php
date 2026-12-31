<?php

/**
 * CreateSubCaseHandler Unit Tests
 *
 * Verifies the createSubCase action handler creates a deelzaak linked to its
 * parent via `hoofdzaak`, surfaces storage/config errors, and swallows
 * exceptions per the spec contract.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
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
 * @spec openspec/changes/workflow-engine-enhancement/tasks.md#W-20
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\CreateSubCaseHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Transitions\CreateSubCaseHandler::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActionResult::class)]
class CreateSubCaseHandlerTest extends TestCase {
	/**
	 * @return void
	 */
	public function testFailsWhenObjectServiceUnavailable(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);

		$handler = new CreateSubCaseHandler($settings, new NullLogger());

		$result = $handler->handle(
			actionConfig: ['type' => 'createSubCase', 'caseType' => 'ct-2'],
			case: ['id' => 'parent-1'],
			transitionContext: [],
		);

		self::assertFalse($result->succeeded);
		self::assertSame('storage_unavailable', $result->error);
	}//end testFailsWhenObjectServiceUnavailable()

	/**
	 * @return void
	 */
	public function testFailsWhenCaseSchemaNotConfigured(): void {
		$objectService = new class {
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				return ['id' => 'unreachable'];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturn('');

		$handler = new CreateSubCaseHandler($settings, new NullLogger());

		$result = $handler->handle(
			actionConfig: ['type' => 'createSubCase'],
			case: ['id' => 'parent'],
			transitionContext: [],
		);

		self::assertFalse($result->succeeded);
		self::assertSame('case_schema_not_configured', $result->error);
	}//end testFailsWhenCaseSchemaNotConfigured()

	/**
	 * @return void
	 */
	public function testLinksSubCaseToParentViaHoofdzaak(): void {
		$recorded = null;
		$objectService = new class($recorded) {
			/** @var mixed */
			public $recorded;

			public function __construct(&$recorded) {
				$this->recorded = &$recorded;
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->recorded = $object;
				return ['id' => 'sub-uuid'];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			function (string $key): string {
				return [
					'register' => 'reg-1',
					'case_schema' => 'case-schema',
				][$key] ?? '';
			}
		);

		$handler = new CreateSubCaseHandler($settings, new NullLogger());

		$result = $handler->handle(
			actionConfig: ['type' => 'createSubCase', 'caseType' => 'ct-9', 'title' => 'Onderzoek BAG'],
			case: ['id' => 'parent-42'],
			transitionContext: ['transitionLabel' => 'In Behandeling'],
		);

		self::assertTrue($result->succeeded);
		self::assertSame('sub-uuid', $result->data['subCaseId']);
		self::assertSame('parent-42', $recorded['hoofdzaak']);
		self::assertSame('ct-9', $recorded['caseType']);
		self::assertSame('Onderzoek BAG', $recorded['title']);
	}//end testLinksSubCaseToParentViaHoofdzaak()

	/**
	 * Without a configured title the sub-case is named after the transition that fired.
	 *
	 * @return void
	 */
	public function testTitlesTheSubCaseAfterTheTransitionWhenNoTitleIsConfigured(): void {
		$recorded = null;
		$objectService = new class($recorded) {
			/** @var mixed */
			public $recorded;

			public function __construct(&$recorded) {
				$this->recorded = &$recorded;
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->recorded = $object;
				return ['id' => 'sub-uuid'];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'reg-1', 'case_schema' => 'case-schema'][$key] ?? ''
		);

		$handler = new CreateSubCaseHandler($settings, new NullLogger());
		$handler->handle(
			actionConfig: ['type' => 'createSubCase', 'caseType' => 'ct-9'],
			case: ['id' => 'parent-42'],
			transitionContext: ['transitionLabel' => 'In Behandeling'],
		);

		self::assertSame(expected: 'Deelzaak na In Behandeling', actual: $recorded['title']);
	}//end testTitlesTheSubCaseAfterTheTransitionWhenNoTitleIsConfigured()

	/**
	 * A recurring follow-up's series lands on the sub-case as its
	 * provenance, trimmed, alongside the parent link.
	 *
	 * @return void
	 */
	public function testWritesTheHandoffSourceOntoTheSubCase(): void {
		$recorded = null;
		$objectService = new class($recorded) {
			/** @var mixed */
			public $recorded;

			/** @var array<int, string> */
			public array $targets = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $recorded The recorded.
			 */
			public function __construct(&$recorded) {
				$this->recorded = &$recorded;
			}

			/**
			 * Stand-in for saveObject().
			 *
			 * @param array $object The object.
			 * @param ObjectSaveOptions $options The options.
			 * @param bool $_rbac The rbac.
			 * @param bool $_multitenancy The multitenancy.
			 *
			 * @return array
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$this->targets = [$options->target->register, $options->target->schema];
				$this->recorded = $object;
				return ['id' => 'sub-7'];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			function (string $key): string {
				return [
					'register' => 'reg-1',
					'case_schema' => 'case-schema',
				][$key] ?? '';
			}
		);

		$handler = new CreateSubCaseHandler(settingsService: $settings, logger: new NullLogger());

		$result = $handler->handle(
			actionConfig: ['type' => 'createSubCase', 'caseType' => 'ct-3', 'title' => 'Controle', 'handoffSource' => '  series-12  '],
			case: ['uuid' => 'parent-uuid'],
			transitionContext: [],
		);

		self::assertTrue(condition: $result->succeeded);
		self::assertSame(expected: ['subCaseId' => 'sub-7'], actual: $result->data);
		self::assertSame(expected: ['reg-1', 'case-schema'], actual: $objectService->targets);
		self::assertSame(
			expected: ['title' => 'Controle', 'caseType' => 'ct-3', 'hoofdzaak' => 'parent-uuid', 'handoffSource' => 'series-12'],
			actual: $recorded
		);
	}//end testWritesTheHandoffSourceOntoTheSubCase()

	/**
	 * @return void
	 */
	public function testCatchesExceptionFromObjectService(): void {
		$objectService = new class {
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				throw new RuntimeException('boom');
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			function (string $key): string {
				return [
					'register' => 'reg-1',
					'case_schema' => 'case-schema',
				][$key] ?? '';
			}
		);

		$handler = new CreateSubCaseHandler($settings, new NullLogger());

		$result = $handler->handle(
			actionConfig: ['type' => 'createSubCase'],
			case: ['id' => 'p'],
			transitionContext: [],
		);

		self::assertFalse($result->succeeded);
		self::assertSame('create_sub_case_failed', $result->error);
	}//end testCatchesExceptionFromObjectService()
}//end class
