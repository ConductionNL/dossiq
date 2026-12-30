<?php

/**
 * CaseSplitProvenance unreadable-case tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Cases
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
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Service\Cases\CaseSplitProvenance;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Cases\CaseSplitProvenance::class)]
class CaseSplitProvenanceCoverageTest extends TestCase {

	/**
	 * The relation service stand-in, recording splits.
	 *
	 * @return object The stand-in.
	 */
	private function relations(): object {
		return new class {
			/**
			 * Splits recorded.
			 *
			 * @var integer
			 */
			public int $splits = 0;

			/**
			 * Records a split.
			 *
			 * @param object $source  The source.
			 * @param object $created The new case.
			 *
			 * @return void
			 */
			public function recordSplit(object $source, object $created): void {
				$this->splits++;
			}//end recordSplit()
		};
	}//end relations()

	/**
	 * Runs record() over the given object service and case schema, expecting the unreadable warning.
	 *
	 * @param object|null $objectService The object service.
	 * @param string      $caseSchema    The configured case schema.
	 *
	 * @return void
	 */
	private function assertUnreadable(?object $objectService, string $caseSchema): void {
		$relations = $this->relations();
		$settings  = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($relations);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq', 'case_schema' => $caseSchema][$key] ?? '')
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Dossiq split: a case could not be read, no provenance row', ['case' => 'c-1', 'into' => 'c-2']);

		$written = (new CaseSplitProvenance(settingsService: $settings, logger: $logger))->record(sourceId: 'c-1', newId: 'c-2');

		$this->assertFalse(condition: $written);
		$this->assertSame(expected: 0, actual: $relations->splits);
	}//end assertUnreadable()

	/**
	 * Without a configured case schema the cases cannot be read.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaWritesNoRow(): void {
		$objects = new class {
			/**
			 * Never reached.
			 *
			 * @return object Never.
			 */
			public function find(): object {
				throw new \LogicException('must not be asked');
			}//end find()
		};
		$this->assertUnreadable(objectService: $objects, caseSchema: '');
	}//end testUnconfiguredSchemaWritesNoRow()

	/**
	 * A find that answers no object writes no row.
	 *
	 * @return void
	 */
	public function testNonObjectAnswerWritesNoRow(): void {
		$objects = new class {
			/**
			 * An array instead of an entity.
			 *
			 * @param string $id      The id.
			 * @param object $options The options.
			 *
			 * @return array<string, string> The row.
			 */
			public function find(string $id, object $options): array {
				return ['id' => $id];
			}//end find()
		};
		$this->assertUnreadable(objectService: $objects, caseSchema: 'case');
	}//end testNonObjectAnswerWritesNoRow()
}//end class
