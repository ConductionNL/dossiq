<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\MandateDelegationProjection;
use PHPUnit\Framework\TestCase;

/**
 * One mandate held through one assignment, as a decidiq delegation.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
final class MandateDelegationProjectionTest extends TestCase {

	/**
	 * The rows of one pair, overridable per kind.
	 *
	 * @param array<string, array<string, mixed>> $over Fields to replace, per kind.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function source(array $over = []): array {
		$source = [
			'decision'   => ['id' => 'b-1', 'decisionName' => 'Mandaatbesluit 2026', 'decisionNumber' => 'MB-2026', 'status' => 'determined', 'effectiveFrom' => '2026-01-01', 'decideskUuid' => '', 'legalBasis' => 'Awb 10:3'],
			'mandate'    => [
				'id'             => 'm-1',
				'mandateNumber'  => 'M-7',
				'description'    => 'Subsidies tot 15.000 euro',
				'competenceType' => 'volmacht',
				'mandateeRole'   => 'r-1',
				'status'         => 'active',
				'validFrom'      => '2026-02-01',
				'validUntil'     => '2027-12-31',
				'terms'          => ['plafondCents' => 1500000, 'subdelegatie' => true, 'decisionTypes' => ['subsidie', 'subsidie', ' ']],
			],
			'role'       => ['id' => 'r-1', 'roleName' => 'Teamleider Subsidies'],
			'assignment' => ['id' => 'a-1', 'userId' => 'lars', 'roleId' => 'r-1', 'allocationType' => 'tijdelijk', 'validFrom' => '2026-03-01', 'validUntil' => '2026-09-30'],
		];
		foreach ($over as $kind => $fields) {
			$source[$kind] = array_merge($source[$kind], $fields);
		}

		return $source;
	}//end source()

	/**
	 * A held mandate becomes one delegation naming the account, windows intersected, euro at the seam.
	 *
	 * @return void
	 */
	public function testProjectsOneDelegationPerAssignment(): void {
		$projected = (new MandateDelegationProjection())->project(source: self::source(), today: '2026-06-01');

		$this->assertSame(
			[
				'type'                  => 'power-of-attorney',
				'delegatingDescription' => 'Mandaatbesluit 2026',
				'delegateRole'          => 'Teamleider Subsidies',
				'delegateUser'          => 'lars',
				'subject'               => 'Subsidies tot 15.000 euro',
				'acts'                  => ['subsidie'],
				'subMandatePermitted'   => true,
				'decision'              => 'b-1',
				'validFrom'             => '2026-03-01',
				'status'                => 'effective',
				'migratedFromObject'    => 'dossiq:mandate/m-1/assignment/a-1',
				'financialCeiling'      => 15000,
				'validTo'               => '2026-09-30',
				'statutoryBasis'        => ['Awb 10:3'],
			],
			$projected['delegation']
		);
	}//end testProjectsOneDelegationPerAssignment()

	/**
	 * The decidiq decision id is preferred over the local besluit id, and an open-ended window stays open.
	 *
	 * @return void
	 */
	public function testPrefersTheDecidiqDecisionAndKeepsAnOpenEnd(): void {
		$source = self::source(
			over: [
				'decision'   => ['decideskUuid' => 'dq-9'],
				'mandate'    => ['validUntil' => null, 'competenceType' => 'mandate', 'terms' => ['decisionTypes' => ['vergunning']], 'legalBasis' => 'Mandaatregeling art. 4'],
				'assignment' => ['validUntil' => ''],
			]
		);

		$row = (new MandateDelegationProjection())->project(source: $source, today: '2026-06-01')['delegation'];

		$this->assertSame('dq-9', $row['decision']);
		// The mandate's own legal basis wins over the mandate decision's.
		$this->assertSame(['Mandaatregeling art. 4'], $row['statutoryBasis']);
		$this->assertSame('mandate', $row['type']);
		$this->assertArrayNotHasKey('validTo', $row);
		$this->assertArrayNotHasKey('financialCeiling', $row);
		$this->assertFalse($row['subMandatePermitted']);
	}//end testPrefersTheDecidiqDecisionAndKeepsAnOpenEnd()

	/**
	 * Windows that do not overlap, a window already closed, and an assignment without account write nothing.
	 *
	 * @return void
	 */
	public function testSkipsAnEmptyOrClosedWindowAndAMissingAccount(): void {
		$projection = new MandateDelegationProjection();

		$this->assertSame(
			['skip' => 'the mandate and assignment windows do not overlap'],
			$projection->project(source: self::source(over: ['assignment' => ['validFrom' => '2028-01-01', 'validUntil' => null]]), today: '2026-06-01')
		);
		$this->assertSame(['skip' => 'the window has already closed'], $projection->project(source: self::source(), today: '2026-10-01'));
		$this->assertSame(['skip' => 'the role assignment names no account'], $projection->project(source: self::source(over: ['assignment' => ['userId' => ' ']]), today: '2026-06-01'));
	}//end testSkipsAnEmptyOrClosedWindowAndAMissingAccount()

	/**
	 * Only an active mandate under a determined decision, never narrowed, with at least one act, is copied.
	 *
	 * @return void
	 */
	public function testRefusesWhatWouldBeWrongOrWiderInDecidiq(): void {
		$projection = new MandateDelegationProjection();
		$source     = self::source();

		$this->assertNull($projection->refusal(decision: $source['decision'], mandate: $source['mandate']));
		$this->assertSame('its mandate decision is not determined', $projection->refusal(decision: ['status' => 'draft'], mandate: $source['mandate']));
		$this->assertSame('its mandate decision is not determined', $projection->refusal(decision: [], mandate: $source['mandate']));
		$this->assertSame('the mandate is not active', $projection->refusal(decision: $source['decision'], mandate: ['status' => 'lapsed'] + $source['mandate']));

		foreach (['caseTypes', 'caseTypeGroups', 'confidentialityLevels'] as $axis) {
			$narrowed = $source['mandate'];
			$narrowed['terms'][$axis] = ['x'];
			$this->assertSame(
				'narrowed by case type or confidentiality, which a decidiq delegation cannot express',
				$projection->refusal(decision: $source['decision'], mandate: $narrowed),
				$axis
			);
		}

		$noActs = $source['mandate'];
		$noActs['terms']['decisionTypes'] = [];
		$this->assertSame('no decision types, so it would cover no act', $projection->refusal(decision: $source['decision'], mandate: $noActs));
	}//end testRefusesWhatWouldBeWrongOrWiderInDecidiq()
}//end class
