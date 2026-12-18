<?php

/**
 * Tests for the tender's calibration session (Consensusoverleg).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * REQ-EVA-004: a calibration session is a sub-case of the tender, and an agreed
 * one moves the tender's submitted evaluations to calibrated through their own
 * lifecycle, by a flow declared on the evaluation schema.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
class TenderCalibrationSessionTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../';

	/**
	 * A JSON file of the repository.
	 *
	 * @param string $path The path from the repository root.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private static function json(string $path): array {
		return json_decode((string)file_get_contents(self::ROOT . $path), true);
	}//end json()

	/**
	 * The package's case types by identifier.
	 *
	 * @return array<string, array<string, mixed>> The case types.
	 */
	private static function caseTypes(): array {
		return array_column(self::json(path: 'lib/Settings/packages/aanbesteding/case-type.json')['caseType'], null, 'identifier');
	}//end caseTypes()

	/**
	 * The calibration flow on the evaluation schema.
	 *
	 * @return array<string, mixed> The flow.
	 */
	private static function flow(): array {
		$schema = self::json(path: 'lib/Settings/register.d/99-evaluation-calibration-flow.json')['components']['schemas']['evaluation'];

		return $schema['configuration']['x-openregister-flows'][0];
	}//end flow()

	/**
	 * The tender allows the calibration session as its sub-case, and the
	 * session has a path to an agreed end and a way out without agreement.
	 *
	 * @return void
	 */
	public function testTheSessionIsASubCaseTypeOfTheTender(): void {
		$types = self::caseTypes();
		$this->assertSame([$types['tender-calibration']['id']], $types['aanbesteding']['subCaseTypes']);
		$this->assertSame('Consensusoverleg', $types['tender-calibration']['title']);

		$statuses = array_values(
			array_filter(
				self::json(path: 'lib/Settings/packages/aanbesteding/case-type.json')['statusTypes'],
				static fn (array $s): bool => $s['caseType'] === $types['tender-calibration']['id']
			)
		);
		$this->assertSame(['Gepland', 'Overleg', 'Overeenstemming bereikt', 'Geen overeenstemming'], array_column($statuses, 'name'));
		$this->assertSame($statuses[0]['id'], $types['tender-calibration']['initialStatus']);
		$this->assertSame([false, false, true, true], array_column($statuses, 'isFinal'));
		$this->assertTrue($statuses[3]['offPath']);
	}//end testTheSessionIsASubCaseTypeOfTheTender()

	/**
	 * The flow goes on only for a session at Overeenstemming bereikt, reads the
	 * submitted evaluations of the session's tender and calibrates them through
	 * the evaluation's own lifecycle, from submitted.
	 *
	 * @return void
	 */
	public function testAnAgreedSessionCalibratesTheTendersSubmittedEvaluations(): void {
		$agreed = array_values(
			array_filter(
				self::json(path: 'lib/Settings/packages/aanbesteding/case-type.json')['statusTypes'],
				static fn (array $s): bool => $s['name'] === 'Overeenstemming bereikt'
			)
		)[0];
		$nodes  = array_column(self::flow()['nodes'], null, 'id');

		$this->assertSame(['event' => 'object.updated', 'register' => 'dossiq', 'schema' => 'case', 'changedFields' => ['status']], $nodes['start']['config']);
		$this->assertSame(['id' => '{{id}}', 'status' => $agreed['id']], $nodes['session-agreed']['config']['filters']);
		$this->assertSame(['tender' => '{{parentCase}}', 'state' => 'submitted'], $nodes['submitted-evaluations']['config']['filters']);
		$this->assertTrue($nodes['submitted-evaluations']['config']['fanOut']);
		$this->assertSame('calibrate', $nodes['calibrate']['config']['action']);
		$this->assertSame('sync', self::flow()['executionMode']);

		$lifecycle = self::json(path: 'lib/Settings/register.d/88-tender-records.json')['components']['schemas']['evaluation']['configuration']['x-openregister-lifecycle'];
		$this->assertSame(['from' => ['submitted'], 'to' => 'calibrated'], array_intersect_key($lifecycle['transitions']['calibrate'], ['from' => 1, 'to' => 1]));

		$edges = array_map(static fn (array $e): string => $e['from'] . '>' . $e['to'], self::flow()['edges']);
		$this->assertSame(['start>session-agreed', 'session-agreed>submitted-evaluations', 'submitted-evaluations>calibrate', 'calibrate>end'], $edges);
	}//end testAnAgreedSessionCalibratesTheTendersSubmittedEvaluations()
}//end class
