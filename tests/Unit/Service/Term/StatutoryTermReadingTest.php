<?php

/**
 * Unit tests for reading the statutory term out of a case's term instances.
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

use OCA\Dossiq\Service\Term\StatutoryTermReading;
use PHPUnit\Framework\TestCase;

/**
 * Which term decides the case deadline, when the case already agrees with it, and how an incoming term replaces its stored version.
 *
 * @covers \OCA\Dossiq\Service\Term\StatutoryTermReading
 * @uses   \OCA\Dossiq\Service\TermKind
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class StatutoryTermReadingTest extends TestCase {

	/**
	 * Only statutory terms count, and a kind nobody knows counts as one.
	 *
	 * @return void
	 */
	public function testStatutoryKinds(): void {
		$reading = new StatutoryTermReading();

		$this->assertTrue($reading->isStatutory(['kind' => 'statutory']));
		$this->assertTrue($reading->isStatutory([]));
		$this->assertTrue($reading->isStatutory(['kind' => 'made-up']));
		$this->assertFalse($reading->isStatutory(['kind' => 'internal']));
		$this->assertFalse($reading->isStatutory(['kind' => 'planned']));
	}//end testStatutoryKinds()

	/**
	 * The end date is the current end before the calculated one, cut to the day.
	 *
	 * @return void
	 */
	public function testTheEndOfATerm(): void {
		$reading = new StatutoryTermReading();

		$this->assertSame('2026-03-01', $reading->endOf(['endDateCurrent' => ' 2026-03-01T10:00:00+00:00 ', 'endDateCalculated' => '2026-02-01']));
		$this->assertSame('2026-02-01', $reading->endOf(['endDateCalculated' => '2026-02-01T00:00:00Z']));
		$this->assertSame('', $reading->endOf([]));
	}//end testTheEndOfATerm()

	/**
	 * The first running statutory term with an end decides; without one the first completed term does.
	 *
	 * @return void
	 */
	public function testTheDecidingInstance(): void {
		$reading   = new StatutoryTermReading();
		$completed = ['id' => 'c1', 'status' => 'completed', 'endDateCurrent' => '2026-01-10'];
		$olderDone = ['id' => 'c2', 'status' => 'completed', 'endDateCurrent' => '2025-12-10'];
		$running   = ['id' => 'r1', 'status' => 'running', 'endDateCurrent' => '2026-02-10'];
		$internal  = ['id' => 'i1', 'status' => 'running', 'kind' => 'internal', 'endDateCurrent' => '2026-02-11'];
		$noEnd     = ['id' => 'n1', 'status' => 'running'];

		$this->assertSame($running, $reading->decidingInstance([$completed, $internal, $noEnd, $running, $olderDone]));
		$this->assertSame($completed, $reading->decidingInstance([$completed, $olderDone, $internal, $noEnd]));
		$this->assertNull($reading->decidingInstance([$internal, $noEnd]));
		$this->assertNull($reading->decidingInstance([]));
	}//end testTheDecidingInstance()

	/**
	 * A settled mark joins the uuid, kind, status, start and end, and is null without a uuid.
	 *
	 * @return void
	 */
	public function testTheSettledMark(): void {
		$reading = new StatutoryTermReading();

		$this->assertSame(
			"u1\nstatutory\nrunning\n2026-01-01\n2026-02-01",
			$reading->settledMark(['id' => 'u1', 'kind' => 'statutory', 'status' => 'running', 'startDate' => '2026-01-01', 'endDateCurrent' => '2026-02-01T09:00:00'])
		);
		$this->assertSame("u2\n\n\n\n", $reading->settledMark(['uuid' => ' u2 ']));
		$this->assertNull($reading->settledMark(['id' => '  ']));
		$this->assertNull($reading->settledMark([]));
	}//end testTheSettledMark()

	/**
	 * A case agrees only when both its deadline and its mirror hold the deadline, compared by day.
	 *
	 * @return void
	 */
	public function testACaseAgreesWhenBothFieldsHoldTheDeadline(): void {
		$reading = new StatutoryTermReading();

		$this->assertTrue($reading->agrees(['deadline' => '2026-02-01T00:00:00', 'statutoryDeadline' => '2026-02-01'], '2026-02-01'));
		$this->assertFalse($reading->agrees(['deadline' => '2026-02-01'], '2026-02-01'));
		$this->assertFalse($reading->agrees(['deadline' => '2026-02-02', 'statutoryDeadline' => '2026-02-01'], '2026-02-01'));
		$this->assertFalse($reading->agrees([], '2026-02-01'));
	}//end testACaseAgreesWhenBothFieldsHoldTheDeadline()

	/**
	 * The incoming term replaces its stored version by uuid, and the result is newest start first.
	 *
	 * @return void
	 */
	public function testTheIncomingTermReplacesItsStoredVersion(): void {
		$reading  = new StatutoryTermReading();
		$incoming = ['id' => 'a', 'startDate' => '2026-02-01', 'status' => 'completed'];
		$stored   = [
			['id' => 'a', 'startDate' => '2026-02-01', 'status' => 'running'],
			['uuid' => 'b', 'startDate' => '2026-03-01'],
			['id' => 'c', 'startDate' => '2026-01-01'],
		];

		$result = $reading->withIncoming($incoming, 'a', $stored);

		$this->assertSame(['b', 'a', 'c'], array_map(static fn (array $row): string => (string)($row['id'] ?? $row['uuid']), $result));
		$this->assertSame('completed', $result[1]['status']);
	}//end testTheIncomingTermReplacesItsStoredVersion()

	/**
	 * An incoming term without a uuid is added beside every stored term.
	 *
	 * @return void
	 */
	public function testAnIncomingTermWithoutAUuidIsAddedToAllStored(): void {
		$result = (new StatutoryTermReading())->withIncoming(['startDate' => '2026-01-15'], '', [['id' => 'a', 'startDate' => '2026-01-01'], ['id' => '', 'startDate' => '2026-02-01']]);

		$this->assertCount(3, $result);
		$this->assertSame('2026-02-01', $result[0]['startDate']);
		$this->assertSame('2026-01-15', $result[1]['startDate']);
	}//end testAnIncomingTermWithoutAUuidIsAddedToAllStored()
}//end class
