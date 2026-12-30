<?php

/**
 * Example data for DqEnforcement: an LHS recommendation on Molenweg 4, made
 * by Lars de Koning against the shipped matrix, advising a penalty
 * order for a serious violation.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/example-set-lhs-molenweg-4/spec.md#requirement-molenweg-4-has-its-lhs-recommendation
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The LHS recommendation the enforcement board draws.
 *
 * @spec openspec/specs/example-set-lhs-molenweg-4/spec.md#requirement-molenweg-4-has-its-lhs-recommendation
 */
class ZuiddrechtLhsMolenweg4Test extends TestCase {

	/**
	 * On the Molenweg 4 case, by Lars, the shipped matrix, serious, a penalty order.
	 *
	 * @return void
	 */
	public function testMolenweg4HasItsRecommendation(): void {
		$set    = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json'), true);
		$advice = array_column($set['objects'], null, 'key')['lhs-advies-molenweg-4']['data'];

		$this->assertSame(expected: '{{object:kapvergunning-molenweg.id}}', actual: $advice['case']);
		$this->assertSame(expected: '{{cast:jamal.uid}}', actual: $advice['recommendedBy']);
		$this->assertSame(expected: [2, 'ernstig', 'last_under_penaltypayment'], actual: [$advice['matrixVersion'], $advice['severity'], $advice['recommendedIntervention']]);
	}//end testMolenweg4HasItsRecommendation()

	/**
	 * The board's cell is behaviour 2 by consequence C, and Anouk, as team
	 * lead, overrules the advice with a lighter warning letter and a reason.
	 *
	 * @return void
	 */
	public function testMolenweg4IsOverruledWithAWarning(): void {
		$set    = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json'), true);
		$advice = array_column($set['objects'], null, 'key')['lhs-advies-molenweg-4']['data'];

		$this->assertSame(expected: 'onverschillig', actual: $advice['behaviour']);
		$this->assertSame(
			expected: [true, 'warning', 'manager', '{{cast:anouk.uid}}'],
			actual: [$advice['override'], $advice['finalIntervention'], $advice['overrideAuthority'], $advice['overrideBy']]
		);
		$this->assertNotSame(expected: '', actual: $advice['overrideJustification']);
	}//end testMolenweg4IsOverruledWithAWarning()

	/**
	 * The advice finds its inspection through the case: Jamal's report on Molenweg 4, a building put up
	 * without a permit, is an `inspection` task on that case, and no retiring run schema is seeded.
	 *
	 * @return void
	 */
	public function testMolenweg4InspectionIsATaskOnItsCase(): void {
		$set     = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json'), true);
		$objects = array_column($set['objects'], null, 'key');
		$tasks   = array_column($set['tasks'], null, 'key');

		$advice = $objects['lhs-advies-molenweg-4']['data'];
		$this->assertArrayNotHasKey(key: 'inspection', array: $advice);
		$this->assertSame(expected: $advice['case'], actual: $tasks['inspectie-molenweg-4']['data']['objectUuid']);

		$task = $tasks['inspectie-molenweg-4']['data'];
		$this->assertSame(expected: 'inspection', actual: $task['kind']);
		$this->assertSame(expected: 'completed', actual: $task['state']);
		$this->assertSame(expected: '{{cast:jamal.uid}}', actual: $task['assignee']);
		$this->assertSame(expected: 'non_conform', actual: $task['outcome']);
		$this->assertSame(expected: 'Bouwen van een bijgebouw zonder vergunning', actual: $task['responses']['oplevering-1']['comment']);
		$this->assertSame(expected: 'Molenweg 4, 3312 KL Zuiddrecht', actual: $task['metadata']['location']['address']);

		$schemas = array_column($set['objects'], 'schema');
		$this->assertNotContains(needle: 'inspectionReport', haystack: $schemas);
		$this->assertNotContains(needle: 'inspectionChecklistRun', haystack: $schemas);
		$this->assertArrayNotHasKey(key: 'inspectierapport-molenweg-4', array: $objects);
	}//end testMolenweg4InspectionIsATaskOnItsCase()
}//end class
