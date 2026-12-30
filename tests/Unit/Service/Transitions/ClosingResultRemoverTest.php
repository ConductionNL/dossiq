<?php

/**
 * Unit tests for ClosingResultRemover.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\ClosingResultRemover;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The remover deletes one result from the configured result schema, and nothing without a store.
 *
 * @spec openspec/specs/status-transition-engine/spec.md#REQ-STE-12
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\ClosingResultRemover::class)]
class ClosingResultRemoverTest extends TestCase {

	/**
	 * Build the remover over a settings double.
	 *
	 * @param object|null $objectService The object service, or null when OpenRegister is absent.
	 *
	 * @return ClosingResultRemover
	 */
	private function remover(?object $objectService): ClosingResultRemover {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'result_schema' => 'result',
				default => '',
			}
		);

		return new ClosingResultRemover(settingsService: $settings);
	}//end remover()

	/**
	 * The result is deleted from the register's result schema.
	 *
	 * @return void
	 */
	public function testItDeletesTheResultFromTheResultSchema(): void {
		$objects = new class {
			/**
			 * The deletions seen.
			 *
			 * @var array<int, ObjectDeletion>
			 */
			public array $deleted = [];

			/**
			 * Record a deletion.
			 *
			 * @param ObjectDeletion $deletion What to delete.
			 *
			 * @return bool
			 */
			public function deleteObject(ObjectDeletion $deletion): bool {
				$this->deleted[] = $deletion;
				return true;
			}//end deleteObject()
		};

		$this->remover(objectService: $objects)->remove(resultId: 'result-9');

		self::assertCount(expectedCount: 1, haystack: $objects->deleted);
		self::assertSame(expected: 'result-9', actual: $objects->deleted[0]->uuid);
		self::assertSame(expected: 'dossiq', actual: $objects->deleted[0]->target?->register);
		self::assertSame(expected: 'result', actual: $objects->deleted[0]->target?->schema);
	}//end testItDeletesTheResultFromTheResultSchema()

	/**
	 * Without OpenRegister there is nothing to delete, and nothing fails.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingHappens(): void {
		$this->remover(objectService: null)->remove(resultId: 'result-9');

		self::assertTrue(condition: true);
	}//end testWithoutOpenRegisterNothingHappens()
}//end class
