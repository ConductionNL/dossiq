<?php

/**
 * RetentionTemplateFiguresTest checks the retention figures read from the engine's json render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Archival;

use OCA\Dossiq\Service\Archival\RetentionTemplateFigures;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Archival\RetentionTemplateFigures
 */
class RetentionTemplateFiguresTest extends TestCase {

	public function testTheYearsFiguresComeFromTheCountedAndListedSections(): void {
		$render = [
			'sections' => [
				['key' => 'toDestroy', 'type' => 'total', 'groups' => [['key' => 'Total', 'value' => 2]]],
				['key' => 'toTransfer', 'type' => 'total', 'groups' => [['key' => 'Total', 'value' => 1]]],
				[
					'key' => 'cases',
					'type' => 'rows',
					'table' => [
						'columns' => ['id', 'identifier', 'title', 'archiveNomination', 'archiveActionDate', 'archiveStatus'],
						'rows' => [
							['mar', 'Z-1', ' March case ', 'vernietigen', '2026-03-01', 'archived'],
							['jun', 'Z-2', 'June case', 'vernietigen', '2026-06-01T00:00:00+00:00', 'archived'],
							['sep', 'Z-3', 'Sept case', 'blijvend_bewaren', '2026-09-01', 'nog_te_archiveren'],
						],
					],
				],
			],
		];

		$figures = (new RetentionTemplateFigures())->year(render: $render, year: 2026);

		$this->assertSame(expected: [2026, 2, 1], actual: [$figures['year'], $figures['toDestroy'], $figures['toTransfer']]);
		$this->assertSame(expected: ['mar', 'jun', 'sep'], actual: array_column($figures['cases'], 'id'));
		$this->assertSame(expected: 'March case', actual: $figures['cases'][0]['title']);
		$this->assertSame(expected: '2026-06-01', actual: $figures['cases'][1]['archiveActionDate']);
		$this->assertSame(expected: ['CaseDetail', 'mar'], actual: [$figures['cases'][0]['routeName'], $figures['cases'][0]['routeId']]);
	}//end testTheYearsFiguresComeFromTheCountedAndListedSections()

	public function testARenderWithoutSectionsGivesZeroFiguresAndNoCases(): void {
		$figures = (new RetentionTemplateFigures())->year(render: [], year: 2031);

		$this->assertSame(expected: ['year' => 2031, 'toDestroy' => 0, 'toTransfer' => 0, 'cases' => []], actual: $figures);
	}//end testARenderWithoutSectionsGivesZeroFiguresAndNoCases()

	public function testTheOverdueCountIsTheValueOfItsSection(): void {
		$render = ['sections' => [['key' => 'overdue', 'type' => 'total', 'groups' => [['key' => 'Total', 'value' => 2.0]]]]];

		$this->assertSame(expected: 2, actual: (new RetentionTemplateFigures())->overdue(render: $render));
		$this->assertSame(expected: 0, actual: (new RetentionTemplateFigures())->overdue(render: ['sections' => []]));
	}//end testTheOverdueCountIsTheValueOfItsSection()
}//end class
