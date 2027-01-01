<?php

/**
 * Unit tests for CaseOpeningDefaults: a case the system writes opens like a staff-created case.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-request-intake/spec.md#requirement-a-case-the-system-writes-opens-as-a-staff-created-case-does-req-wri-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use DateTimeImmutable;
use OCA\Dossiq\Service\Intake\CaseOpeningDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The case type fills what the case leaves empty; what the case already says is kept.
 */
#[CoversClass(CaseOpeningDefaults::class)]
class CaseOpeningDefaultsTest extends TestCase {

	private const NOW = '2026-12-31T10:00:00+00:00';

	/**
	 * Apply the defaults at a fixed moment.
	 *
	 * @param array<string, mixed> $case     The case as written.
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array<string, mixed>
	 */
	private function apply(array $case, array $caseType): array {
		return (new CaseOpeningDefaults())->apply($case, $caseType, new DateTimeImmutable(self::NOW));
	}//end apply()

	/**
	 * An empty case takes the type's status, handler, group and confidentiality, and stamps its first status.
	 *
	 * @return void
	 */
	public function testEmptyCaseTakesTheTypeDefaults(): void {
		$opened = $this->apply(
			['title' => 'Woo request'],
			['initialStatus' => 'received', 'defaultAssignee' => 'jan', 'confidentiality' => 'openbaar']
		);

		$this->assertSame('received', $opened['status']);
		$this->assertSame('jan', $opened['assignee']);
		$this->assertSame('openbaar', $opened['confidentiality']);
		$this->assertSame(self::NOW, $opened['currentStatusEnteredAt']);
		$this->assertSame('Woo request', $opened['title']);
	}//end testEmptyCaseTakesTheTypeDefaults()

	/**
	 * A value the case already carries is kept, and blank strings count as empty.
	 *
	 * @return void
	 */
	public function testExistingValuesAreKeptAndBlanksAreFilled(): void {
		$opened = $this->apply(
			['status' => 'in-review', 'assignee' => '   ', 'confidentiality' => 'vertrouwelijk', 'currentStatusEnteredAt' => '2026-01-01T00:00:00+00:00'],
			['initialStatus' => 'received', 'defaultAssignee' => 'jan', 'confidentiality' => 'openbaar']
		);

		$this->assertSame('in-review', $opened['status']);
		$this->assertSame('jan', $opened['assignee']);
		$this->assertSame('vertrouwelijk', $opened['confidentiality']);
		$this->assertSame('2026-01-01T00:00:00+00:00', $opened['currentStatusEnteredAt']);
	}//end testExistingValuesAreKeptAndBlanksAreFilled()

	/**
	 * A type without a confidentiality level still gives the case the closed fallback.
	 *
	 * @return void
	 */
	public function testMissingLevelFallsBackToClosed(): void {
		$opened = $this->apply([], []);

		$this->assertSame(CaseOpeningDefaults::FALLBACK_CONFIDENTIALITY, $opened['confidentiality']);
		$this->assertSame('zaakvertrouwelijk', $opened['confidentiality']);
	}//end testMissingLevelFallsBackToClosed()

	/**
	 * A case with no status gets no status-entered stamp, and empty type defaults add no keys.
	 *
	 * @return void
	 */
	public function testNoStatusMeansNoStamp(): void {
		$opened = $this->apply(['title' => 'x'], ['initialStatus' => '  ']);

		$this->assertArrayNotHasKey('status', $opened);
		$this->assertArrayNotHasKey('currentStatusEnteredAt', $opened);
		$this->assertArrayNotHasKey('assignee', $opened);
	}//end testNoStatusMeansNoStamp()

	/**
	 * Without a clock the stamp is the current time, in ISO 8601.
	 *
	 * @return void
	 */
	public function testStampUsesTheCurrentTimeWithoutAClock(): void {
		$before = new DateTimeImmutable();
		$opened = (new CaseOpeningDefaults())->apply(['status' => 'open'], []);
		$stamp  = new DateTimeImmutable($opened['currentStatusEnteredAt']);

		$this->assertGreaterThanOrEqual($before->getTimestamp(), $stamp->getTimestamp());
		$this->assertLessThanOrEqual(time(), $stamp->getTimestamp());
	}//end testStampUsesTheCurrentTimeWithoutAClock()
}//end class
