<?php

/**
 * CaseSplitProvenance Unit Tests
 *
 * A split leaves a typed row in OpenRegister's relation graph, from the new
 * case to the one it came from. The relation double carries the signature of
 * `ObjectRelationService::recordSplit()` on openregister main
 * (`ObjectEntity $source, ObjectEntity $created, ?ProvenanceLink $link`), so a
 * renamed argument shows up here as an error rather than as silence.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Cases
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
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Service\Cases\CaseSplitProvenance;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for CaseSplitProvenance.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Cases\CaseSplitProvenance::class)]
class CaseSplitProvenanceTest extends TestCase {

	/**
	 * The calls the relation double received.
	 *
	 * @var array<int, array{source: object, created: object}>
	 */
	public array $calls = [];

	/**
	 * A provenance recorder over the given relation double and readable cases.
	 *
	 * @param object|null          $relations The relation service double, or null for an absent OpenRegister.
	 * @param array<string, mixed> $cases     Readable cases by id.
	 *
	 * @return CaseSplitProvenance
	 */
	private function provenance(?object $relations, array $cases): CaseSplitProvenance {
		$objects = new class($cases) {
			/**
			 * @param array<string, mixed> $cases Readable cases by id.
			 */
			public function __construct(private array $cases) {
			}//end __construct()

			/**
			 * The case, as ObjectServiceInterface::find() answers it.
			 *
			 * @param string            $id      The case id.
			 * @param ObjectFindOptions $options Where to read.
			 *
			 * @return object|null
			 */
			public function find(string $id, ObjectFindOptions $options): ?object {
				if (array_key_exists(key: $id, array: $this->cases) === false) {
					throw new RuntimeException('not found');
				}

				return $this->cases[$id];
			}//end find()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($relations);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => $default,
			}
		);

		return new CaseSplitProvenance(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end provenance()

	/**
	 * A relation service double that records what it was asked.
	 *
	 * @param bool $refuse Whether recordSplit() throws.
	 *
	 * @return object
	 */
	private function relations(bool $refuse = false): object {
		return new class($this, $refuse) {
			/**
			 * @param CaseSplitProvenanceTest $test   Where the calls are kept.
			 * @param bool                    $refuse Whether to throw.
			 */
			public function __construct(private CaseSplitProvenanceTest $test, private bool $refuse) {
			}//end __construct()

			/**
			 * Same named arguments as ObjectRelationService::recordSplit().
			 *
			 * @param object      $source  The case that was split.
			 * @param object      $created The case the split opened.
			 * @param object|null $link    The provenance link.
			 *
			 * @return object
			 */
			public function recordSplit(object $source, object $created, ?object $link = null): object {
				if ($this->refuse === true) {
					throw new RuntimeException('refused');
				}

				$this->test->calls[] = ['source' => $source, 'created' => $created];
				return new \stdClass();
			}//end recordSplit()
		};
	}//end relations()

	/**
	 * The row points from the new case to the case it was split from.
	 *
	 * @return void
	 */
	public function testTheRowRunsFromTheNewCaseToTheOriginal(): void {
		$original = new \stdClass();
		$new      = new \stdClass();

		$written = $this->provenance(relations: $this->relations(), cases: ['case-1' => $original, 'case-2' => $new])
			->record(sourceId: 'case-1', newId: 'case-2');

		$this->assertTrue(condition: $written);
		$this->assertCount(expectedCount: 1, haystack: $this->calls);
		$this->assertSame(expected: $original, actual: $this->calls[0]['source']);
		$this->assertSame(expected: $new, actual: $this->calls[0]['created']);
	}//end testTheRowRunsFromTheNewCaseToTheOriginal()

	/**
	 * Without OpenRegister's relation service nothing is written and nothing fails.
	 *
	 * @return void
	 */
	public function testAnAbsentRelationServiceWritesNothing(): void {
		$written = $this->provenance(relations: null, cases: ['case-1' => new \stdClass(), 'case-2' => new \stdClass()])
			->record(sourceId: 'case-1', newId: 'case-2');

		$this->assertFalse(condition: $written);
	}//end testAnAbsentRelationServiceWritesNothing()

	/**
	 * An unreadable case writes no half row.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseWritesNoRow(): void {
		$written = $this->provenance(relations: $this->relations(), cases: ['case-1' => new \stdClass()])
			->record(sourceId: 'case-1', newId: 'case-2');

		$this->assertFalse(condition: $written);
		$this->assertSame(expected: [], actual: $this->calls);
	}//end testAnUnreadableCaseWritesNoRow()

	/**
	 * A refused row leaves the finished split standing.
	 *
	 * @return void
	 */
	public function testARefusedRowDoesNotThrow(): void {
		$written = $this->provenance(relations: $this->relations(refuse: true), cases: ['case-1' => new \stdClass(), 'case-2' => new \stdClass()])
			->record(sourceId: 'case-1', newId: 'case-2');

		$this->assertFalse(condition: $written);
	}//end testARefusedRowDoesNotThrow()
}//end class
