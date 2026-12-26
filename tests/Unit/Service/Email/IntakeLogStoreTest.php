<?php

/**
 * Dossiq IntakeLogStoreTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\Email\IntakeLogStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Where the intake log's entries are stored.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
#[CoversClass(IntakeLogStore::class)]
class IntakeLogStoreTest extends TestCase {

	/**
	 * A store over a settings service that answers the given config.
	 *
	 * @param object|null          $objectService The object service.
	 * @param array<string,string> $config        The config values by key.
	 *
	 * @return IntakeLogStore
	 */
	private function store(?object $objectService, array $config): IntakeLogStore {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new IntakeLogStore(settingsService: $settings);
	}//end store()

	/**
	 * A provisioned log names its object service, register and schema.
	 *
	 * @return void
	 */
	public function testTargetOfAProvisionedLog(): void {
		$service = new stdClass();
		$store   = $this->store(objectService: $service, config: ['register' => 'reg', IntakeLog::SCHEMA_KEY => 'sch']);

		$this->assertSame(expected: ['objectService' => $service, 'register' => 'reg', 'schema' => 'sch'], actual: $store->target());
	}//end testTargetOfAProvisionedLog()

	/**
	 * Any missing part means the log is not provisioned.
	 *
	 * @return void
	 */
	public function testTargetIsNullWhenAPartIsMissing(): void {
		$this->assertNull(actual: $this->store(objectService: null, config: ['register' => 'reg', IntakeLog::SCHEMA_KEY => 'sch'])->target());
		$this->assertNull(actual: $this->store(objectService: new stdClass(), config: [IntakeLog::SCHEMA_KEY => 'sch'])->target());
		$this->assertNull(actual: $this->store(objectService: new stdClass(), config: ['register' => 'reg'])->target());
	}//end testTargetIsNullWhenAPartIsMissing()
}//end class
