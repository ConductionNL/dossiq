<?php

/**
 * The marks a session leaves on its case: which field, which value, and a refused write.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use DateTimeImmutable;
use OCA\Dossiq\Service\Session\CaseSessionMarks;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Session\CaseSessionMarks::class)]
final class CaseSessionMarksTest extends TestCase {

	/**
	 * A store that keeps what it is asked to patch, or refuses.
	 *
	 * @param bool $refuses Whether every patch throws.
	 *
	 * @return object The fake.
	 */
	private function store(bool $refuses = false): object {
		return new class($refuses) {
			/**
			 * @var array<int, array{schema: string, id: string, data: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * @param bool $refuses Whether every patch throws.
			 */
			public function __construct(private bool $refuses) {
			}

			/**
			 * @param ObjectPatch $patch The patch.
			 * @param bool        $_rbac Ignored.
			 * @param bool        $_multitenancy Ignored.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws RuntimeException When told to refuse.
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->refuses === true) {
					throw new RuntimeException('store refused');
				}

				$this->patches[] = ['schema' => (string)$patch->target->schema, 'id' => $patch->objectId, 'data' => $patch->data];

				return ['id' => $patch->objectId] + $patch->data;
			}
		};
	}//end store()

	/**
	 * The marks over a store, on register 23 and case schema 5, at 2026-11-05 10:30 UTC.
	 *
	 * @param object          $store  The fake store.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return CaseSessionMarks
	 */
	private function marks(object $store, ?LoggerInterface $logger = null): CaseSessionMarks {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => '23', 'case_schema' => '5'][$key] ?? $default
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-11-05T10:30:00+00:00'));

		return new CaseSessionMarks($settings, $time, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end marks()

	/**
	 * Planning writes when the session takes place; minutes write when they were recorded.
	 *
	 * @return void
	 */
	public function testEachActWritesItsOwnField(): void {
		$store = $this->store();
		$marks = $this->marks(store: $store);

		$this->assertTrue(condition: $marks->planned(caseId: ' case-1 ', scheduled: new DateTimeImmutable('2026-11-05T10:00:00+01:00')));
		$this->assertTrue(condition: $marks->minutesRecorded(caseId: 'case-1'));
		$this->assertSame(
			expected: [
				['schema' => '5', 'id' => 'case-1', 'data' => ['sessionPlannedFor' => '2026-11-05T10:00:00+01:00']],
				['schema' => '5', 'id' => 'case-1', 'data' => ['sessionMinutesAt' => '2026-11-05T10:30:00+00:00']],
			],
			actual: $store->patches
		);
	}//end testEachActWritesItsOwnField()

	/**
	 * A refused write is logged and answered false; the session act goes on.
	 *
	 * @return void
	 */
	public function testARefusedMarkIsLoggedNotThrown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertFalse(condition: $this->marks(store: $this->store(refuses: true), logger: $logger)->minutesRecorded(caseId: 'case-1'));
	}//end testARefusedMarkIsLoggedNotThrown()

	/**
	 * No case id, no write.
	 *
	 * @return void
	 */
	public function testWithoutACaseNothingIsWritten(): void {
		$store = $this->store();

		$this->assertFalse(condition: $this->marks(store: $store)->minutesRecorded(caseId: ' '));
		$this->assertSame(expected: [], actual: $store->patches);
	}//end testWithoutACaseNothingIsWritten()
}//end class
