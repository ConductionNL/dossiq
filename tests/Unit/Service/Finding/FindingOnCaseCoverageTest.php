<?php

/**
 * Coverage tests for FindingOnCase: the missing case and the write path.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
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
 * @spec openspec/specs/complaint-reply-letter/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use OCA\Dossiq\Service\Finding\FindingOnCase;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A finding on a missing case is refused; writes are partial and must store something.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Finding\FindingOnCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseRegisterReads::class)]
class FindingOnCaseCoverageTest extends TestCase {

	/**
	 * The reader over a fake register whose find() and patchObject() answer from fixtures.
	 *
	 * @param array<string, array<string, mixed>> $byId    The stored objects by id.
	 * @param mixed                               $patched What patchObject() returns.
	 * @param object|null                         $spy     Receives the fake, to inspect calls.
	 *
	 * @return FindingOnCase
	 */
	private function reader(array $byId, mixed $patched = null, ?object &$spy = null): FindingOnCase {
		$objects = new class ($byId, $patched) {
			/** @var array<int, mixed> */
			public array $patches = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $byId    The objects.
			 * @param mixed                               $patched The patch result.
			 */
			public function __construct(public array $byId, public mixed $patched) {
			}

			/**
			 * Stand-in for find().
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, mixed $options = null): ?array {
				return $this->byId[$id] ?? null;
			}

			/**
			 * Stand-in for patchObject().
			 *
			 * @param mixed $patch The patch.
			 *
			 * @return mixed
			 */
			public function patchObject(mixed $patch): mixed {
				$this->patches[] = $patch;
				return $this->patched;
			}
		};
		$spy = $objects;
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnMap([['case_schema', '', 'case'], ['case_type_schema', '', 'caseType']]);

		return new FindingOnCase(settingsService: $settings);
	}

	/**
	 * A case that cannot be read is a runtime failure, checked before the finding.
	 *
	 * @return void
	 */
	public function testMissingCaseIsARuntimeFailure(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Case not found');
		$this->reader([])->read(caseId: 'case-1', findingId: 'finding-1');
	}

	/**
	 * The write sends only the changes, for the finding, and returns what was stored.
	 *
	 * @return void
	 */
	public function testWriteReturnsTheStoredFinding(): void {
		$spy    = null;
		$stored = $this->reader([], ['id' => 'finding-1', 'approved' => true], $spy)
			->write(findingId: 'finding-1', changes: ['approved' => true]);

		self::assertSame(['id' => 'finding-1', 'approved' => true], $stored);
		self::assertCount(1, $spy->patches);
		self::assertSame('finding-1', $spy->patches[0]->objectId);
		self::assertSame(['approved' => true], $spy->patches[0]->data);
	}

	/**
	 * A register that stores nothing is reported.
	 *
	 * @return void
	 */
	public function testWriteThatStoresNothingThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The register stored no finding.');
		$this->reader([], null)->write(findingId: 'finding-1', changes: ['approved' => true]);
	}
}
