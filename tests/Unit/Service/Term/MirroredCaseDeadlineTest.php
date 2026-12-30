<?php

/**
 * Unit tests for the mirrored case deadline store.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\MirroredCaseDeadline;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The stored case is read, and its deadline mirror is written only when the case store is configured; a failed write is logged, not thrown.
 *
 * @covers \OCA\Dossiq\Service\Term\MirroredCaseDeadline
 * @uses   \OCA\Dossiq\Service\Support\SearchesObjects
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class MirroredCaseDeadlineTest extends TestCase {

	/**
	 * A store over the given object service and configuration.
	 *
	 * @param object|null           $objects The object service, null for none.
	 * @param array<string, string> $config  The configuration values.
	 * @param LoggerInterface       $logger  The logger.
	 *
	 * @return MirroredCaseDeadline
	 */
	private function store(?object $objects, array $config, LoggerInterface $logger): MirroredCaseDeadline {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new MirroredCaseDeadline($settings, $logger);
	}//end store()

	/**
	 * An object service that records patches, answers a find, or throws.
	 *
	 * @param bool $fail Whether a patch throws.
	 *
	 * @return object
	 */
	private function objects(bool $fail = false): object {
		return new class ($fail) {

			/**
			 * @var array<int, mixed>
			 */
			public array $patches = [];

			/**
			 * @param bool $fail Whether a patch throws.
			 */
			public function __construct(private bool $fail) {
			}//end __construct()

			/**
			 * @param mixed $patch The patch.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws RuntimeException When told to fail.
			 */
			public function patchObject(mixed $patch): array {
				if ($this->fail === true) {
					throw new RuntimeException('register offline');
				}

				$this->patches[] = $patch;

				return ['ok' => true];
			}//end patchObject()

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, mixed $options = null): array {
				return ['id' => $id, 'deadline' => '2026-02-01'];
			}//end find()
		};
	}//end objects()

	/**
	 * The stored case is read by id.
	 *
	 * @return void
	 */
	public function testTheStoredCaseIsRead(): void {
		$store = $this->store($this->objects(), ['register' => 'r', 'case_schema' => 's'], $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'c1', 'deadline' => '2026-02-01'], $store->stored('c1'));
	}//end testTheStoredCaseIsRead()

	/**
	 * Without a register, a case schema or an object service nothing is read or written.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredStoreReadsAndWritesNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		foreach ([[$this->objects(), ['case_schema' => 's']], [$this->objects(), ['register' => 'r']], [null, ['register' => 'r', 'case_schema' => 's']]] as [$objects, $config]) {
			$store = $this->store($objects, $config, $logger);

			$this->assertNull($store->stored('c1'));
			$this->assertFalse($store->writeDeadline('c1', '2026-03-01'));
		}
	}//end testAnUnconfiguredStoreReadsAndWritesNothing()

	/**
	 * A deadline is patched onto the case alone.
	 *
	 * @return void
	 */
	public function testTheDeadlineIsPatchedOntoTheCase(): void {
		$objects = $this->objects();
		$store   = $this->store($objects, ['register' => 'r', 'case_schema' => 's'], $this->createMock(LoggerInterface::class));

		$this->assertTrue($store->writeDeadline('c1', '2026-03-01'));
		$this->assertCount(1, $objects->patches);
		$this->assertSame(['statutoryDeadline' => '2026-03-01'], $objects->patches[0]->data);
		$this->assertSame('c1', $objects->patches[0]->objectId);
	}//end testTheDeadlineIsPatchedOntoTheCase()

	/**
	 * A failing patch is logged as a warning and reported as not written.
	 *
	 * @return void
	 */
	public function testAFailingPatchIsLoggedAndReported(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not follow its statutory term'),
			['case' => 'c1', 'deadline' => '2026-03-01', 'error' => 'register offline']
		);
		$store = $this->store($this->objects(fail: true), ['register' => 'r', 'case_schema' => 's'], $logger);

		$this->assertFalse($store->writeDeadline('c1', '2026-03-01'));
	}//end testAFailingPatchIsLoggedAndReported()
}//end class
