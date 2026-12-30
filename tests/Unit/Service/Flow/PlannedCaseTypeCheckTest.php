<?php

/**
 * PlannedCaseTypeCheck unit tests.
 *
 * Pins which planned case types are refused: an empty id always, and one the
 * reader cannot find (no title and no initial status) when there is a reader.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Flow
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
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Flow;

use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Service\Flow\PlannedCaseTypeCheck;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A planned case type is refused when empty or unknown.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Flow\PlannedCaseTypeCheck::class)]
class PlannedCaseTypeCheckTest extends TestCase {

	/**
	 * A reader that knows the given case types by id, answering title and initial status.
	 *
	 * @param array<string, array{0: string, 1: string}> $known Title and initial status per id.
	 *
	 * @return CaseTypeReaderInterface
	 */
	private function reader(array $known): CaseTypeReaderInterface {
		$reader = $this->createMock(CaseTypeReaderInterface::class);
		$reader->method('read')->willReturnCallback(
			static fn (string $caseTypeId): array => [
				'title' => ($known[$caseTypeId][0] ?? ''),
				'initialStatus' => ($known[$caseTypeId][1] ?? ''),
			]
		);

		return $reader;
	}//end reader()

	/**
	 * Whether the check refuses the case type.
	 *
	 * @param PlannedCaseTypeCheck $check      The check.
	 * @param string               $caseTypeId The planned case type.
	 *
	 * @return bool
	 */
	private static function refuses(PlannedCaseTypeCheck $check, string $caseTypeId): bool {
		try {
			$check->check(caseTypeId: $caseTypeId);
		} catch (RuntimeException $e) {
			self::assertSame('invalid_case_type', $e->getMessage());
			return true;
		}

		return false;
	}//end refuses()

	/**
	 * An empty id is refused even without a reader; without one, any other id passes unread.
	 *
	 * @return void
	 */
	public function testWithoutAReaderOnlyAnEmptyIdIsRefused(): void {
		$check = new PlannedCaseTypeCheck();

		$this->assertTrue(self::refuses($check, ''));
		$this->assertTrue(self::refuses($check, "  \t"));
		$this->assertFalse(self::refuses($check, 'anything'));
	}//end testWithoutAReaderOnlyAnEmptyIdIsRefused()

	/**
	 * With a reader a case type with neither title nor initial status is refused; either one is enough to pass.
	 *
	 * @return void
	 */
	public function testWithAReaderAnUnknownCaseTypeIsRefused(): void {
		$reader = $this->reader(['titled' => ['Controle', ''], 'started' => ['', 'status-1']]);
		$reader->expects($this->exactly(3))->method('read');
		$check = new PlannedCaseTypeCheck(caseTypes: $reader);

		$this->assertTrue(self::refuses($check, ' '));
		$this->assertFalse(self::refuses($check, 'titled'));
		$this->assertFalse(self::refuses($check, 'started'));
		$this->assertTrue(self::refuses($check, 'no-such-type'));
	}//end testWithAReaderAnUnknownCaseTypeIsRefused()
}//end class
