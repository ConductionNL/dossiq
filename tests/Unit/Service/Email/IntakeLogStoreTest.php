<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mail intake log's register target and its reads and writes.
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\Email\IntakeLogStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Email\IntakeLogStore
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 */
class IntakeLogStoreTest extends TestCase {

	/**
	 * Settings that answer the register and schema configuration.
	 *
	 * @param object|null $objects The object service.
	 * @param string $register The register.
	 * @param string $schema The schema.
	 *
	 * @return SettingsService The settings double.
	 */
	private function settings(?object $objects, string $register, string $schema): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === IntakeLog::SCHEMA_KEY ? $schema : $register)
		);

		return $settings;
	}//end settings()

	/**
	 * An object service that records what it was asked and answers fixed rows.
	 *
	 * @return object The fake object service.
	 */
	private function objects(): object {
		return new class {
			public array $saved = [];

			public function find(string|int $id, mixed $options = null): array {
				return ['id' => $id];
			}

			public function saveObject(array $object, mixed $options = null): array {
				$this->saved[] = $object;
				return ($object + ['id' => 'new']);
			}

			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				return [['register' => $register, 'schema' => $schema, 'filters' => $filters]];
			}
		};
	}//end objects()

	/**
	 * Without an object service, register or schema there is no target.
	 *
	 * @return void
	 */
	public function testTargetIsNullWhenNotConfigured(): void {
		$this->assertNull((new IntakeLogStore($this->settings(null, 'r', 's')))->target());
		$this->assertNull((new IntakeLogStore($this->settings($this->objects(), '', 's')))->target());
		$this->assertNull((new IntakeLogStore($this->settings($this->objects(), 'r', '')))->target());
	}//end testTargetIsNullWhenNotConfigured()

	/**
	 * A configured store hands out its object service, register and schema.
	 *
	 * @return void
	 */
	public function testTargetCarriesTheConfiguration(): void {
		$objects = $this->objects();
		$target = (new IntakeLogStore($this->settings($objects, 'reg', 'sch')))->target();

		$this->assertSame($objects, $target['objectService']);
		$this->assertSame('reg', $target['register']);
		$this->assertSame('sch', $target['schema']);
	}//end testTargetCarriesTheConfiguration()

	/**
	 * Find, search and save go through the target's object service.
	 *
	 * @return void
	 */
	public function testFindSearchAndSaveUseTheTarget(): void {
		$store = new IntakeLogStore($this->settings($this->objects(), 'reg', 'sch'));
		$target = $store->target();

		$this->assertSame(['id' => 'e1'], $store->findIn($target, 'e1'));
		$this->assertSame('sch', $store->searchIn($target, ['status' => 'new'])[0]['schema']);

		$saved = $store->saveIn($target + ['object' => ['subject' => 'Hello']]);
		$this->assertSame('Hello', $saved['subject']);
		$this->assertSame([['subject' => 'Hello']], $target['objectService']->saved);
	}//end testFindSearchAndSaveUseTheTarget()
}//end class
