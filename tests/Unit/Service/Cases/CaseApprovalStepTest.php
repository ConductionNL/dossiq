<?php

/**
 * Unit tests for CaseSignOffStep: one row of a case's approval route.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Service\Cases\CaseSignOffStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Who a stage belongs to, and the state, signature and times its row shows.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Cases\CaseSignOffStep::class)]
class CaseApprovalStepTest extends TestCase {

	/**
	 * A decided stage belongs to who decided it; otherwise to who it is assigned to.
	 *
	 * @return void
	 */
	public function testThePersonOfAStage(): void {
		$step = new CaseSignOffStep();

		$this->assertSame('pieter', $step->personOf(['status' => 'decided', 'assignedPerson' => 'anna'], ['actor' => ' pieter ']));
		$this->assertSame('anna', $step->personOf(['status' => 'decided', 'assignedPerson' => ' anna '], ['actor' => '  ']));
		$this->assertSame('anna', $step->personOf(['status' => 'active', 'assignedPerson' => 'anna'], ['actor' => 'pieter']));
		$this->assertSame('', $step->personOf([], []));
	}//end testThePersonOfAStage()

	/**
	 * The active stage is the reader's own when it is assigned to the reader, and waits since the previous step.
	 *
	 * @return void
	 */
	public function testAnActiveStageIsTheReadersOwnOrJustActive(): void {
		$stage = ['sequence' => '2', 'label' => ' Teamleider ', 'status' => 'active', 'assignedPerson' => 'anna'];

		$mine = (new CaseSignOffStep())->row($stage, ['comment' => ' graag snel '], ['reader' => 'anna', 'person' => 'Anna de Vries'], '2026-11-01');
		$theirs = (new CaseSignOffStep())->row($stage, [], ['reader' => 'jan', 'person' => 'Anna de Vries'], '2026-11-01');

		$this->assertSame(
			['sequence' => 2, 'name' => 'Anna de Vries', 'role' => 'Teamleider', 'state' => 'yours', 'signed' => 'no', 'at' => '', 'waitingSince' => '2026-11-01', 'comment' => 'graag snel'],
			$mine
		);
		$this->assertSame('active', $theirs['state']);
	}//end testAnActiveStageIsTheReadersOwnOrJustActive()

	/**
	 * An unassigned stage is nobody's, even for a reader without a uid.
	 *
	 * @return void
	 */
	public function testAnUnassignedStageIsNobodysOwn(): void {
		$row = (new CaseSignOffStep())->row(['label' => 'Directeur', 'status' => 'active'], [], ['reader' => '', 'person' => ''], '');

		$this->assertSame(['active', 'Directeur', ''], [$row['state'], $row['name'], $row['role']]);
	}//end testAnUnassignedStageIsNobodysOwn()

	/**
	 * A decided stage is approved, approved with a remark, submitted (preparatory) or returned,
	 * and signed unless returned; its time is the last record's, else the stage's.
	 *
	 * @return void
	 */
	#[DataProvider('decidedStages')]
	public function testADecidedStage(array $stage, array $last, string $state, string $signed, string $at, string $comment): void {
		$row = (new CaseSignOffStep())->row(['status' => 'decided', 'label' => 'Jurist'] + $stage, $last, ['reader' => 'x', 'person' => 'P'], '2026-01-01');

		$this->assertSame([$state, $signed, $at, '', $comment], [$row['state'], $row['signed'], $row['at'], $row['waitingSince'], $row['comment']]);
	}//end testADecidedStage()

	/**
	 * The decided stages.
	 *
	 * @return array<string, array{0: array, 1: array, 2: string, 3: string, 4: string, 5: string}>
	 */
	public static function decidedStages(): array {
		return [
			'approved'              => [['decidedAt' => '2026-02-02'], [], 'approved', 'yes', '2026-02-02', ''],
			'approved with remark'  => [[], ['comment' => 'Akkoord, let op termijn', 'recordedAt' => '2026-02-03'], 'approvedWithRemark', 'yes', '2026-02-03', 'Akkoord, let op termijn'],
			'advice is the comment' => [[], ['advice' => 'Positief'], 'approved', 'yes', '', 'Positief'],
			'submitted'             => [['stageType' => 'preparatory'], [], 'submitted', 'yes', '', ''],
			'returned by action'    => [['stageType' => 'preparatory'], ['action' => 'returned', 'recordedAt' => 'r'], 'returned', 'no', 'r', ''],
			'returned by outcome'   => [['outcome' => 'returned', 'decidedAt' => 'd'], [], 'returned', 'no', 'd', ''],
		];
	}//end decidedStages()

	/**
	 * A skipped stage is skipped, any other status pending; neither is signed or waiting.
	 *
	 * @return void
	 */
	public function testSkippedAndPendingStages(): void {
		$step = new CaseSignOffStep();
		$names = ['reader' => 'anna', 'person' => 'Anna'];

		$skipped = $step->row(['status' => 'skipped', 'assignedPerson' => 'anna'], [], $names, '2026-01-01');
		$pending = $step->row(['assignedPerson' => 'anna'], [], $names, '2026-01-01');

		$this->assertSame(['skipped', 'no', '', ''], [$skipped['state'], $skipped['signed'], $skipped['at'], $skipped['waitingSince']]);
		$this->assertSame(['pending', 'no', '', '', 0], [$pending['state'], $pending['signed'], $pending['at'], $pending['waitingSince'], $pending['sequence']]);
	}//end testSkippedAndPendingStages()
}//end class
