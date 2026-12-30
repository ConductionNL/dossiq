<?php

/**
 * Dossiq Launchpad Report Templates Test
 *
 * The two case reports launchpad computed itself become report templates
 * that dossiq ships (register.d/40-launchpad-report-templates.json). The
 * expected values are launchpad's own definitions from its
 * lib/Settings/reports.json, written out here because that file lives in
 * another repository.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/report-templates-from-launchpad/specs/case-reports/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * The report templates that replace launchpad's case report definitions.
 */
final class LaunchpadReportTemplatesTest extends TestCase {

	/**
	 * The report templates in the merged configuration, by slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $templates = [];

	/**
	 * Merge the base register with its fragments and keep the report templates.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$root = dirname(path: __DIR__, levels: 3);
		$raw = (string)file_get_contents(filename: $root . '/lib/Settings/dossiq_register.json');
		$base = json_decode(json: $raw, associative: true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root . '/lib/Settings/register.d');

		foreach ($merged['components']['objects'] as $object) {
			if (($object['@self']['register'] ?? null) === 'report-templates') {
				$this->templates[(string)$object['slug']] = $object;
			}
		}
	}//end setUp()

	/**
	 * Open cases by handler: cases without a final status, counted per assignee, of any age.
	 *
	 * @return void
	 */
	public function testOpenCasesByHandlerMatchesLaunchpadsDefinition(): void {
		$this->assertArrayHasKey(key: 'dossiq-open-cases-by-handler', array: $this->templates);
		$template = $this->templates['dossiq-open-cases-by-handler'];

		$this->assertSame(expected: 'Open cases by handler', actual: $template['name']);
		$this->assertSame(
			expected: 'How many cases that have not reached a final status each handler holds.',
			actual: $template['description']
		);
		$source = ['register' => 'dossiq', 'schema' => 'case', 'filters' => ['isFinalStatus' => false]];
		$this->assertSame(expected: $source, actual: $template['dataSource']);
		$this->assertArrayNotHasKey(key: 'dateField', array: $template);

		$section = [
			'key'        => 'openCasesByHandler',
			'title'      => 'Open cases by handler',
			'type'       => 'grouped',
			'groupBy'    => 'assignee',
			'metric'     => 'count',
			'emptyLabel' => 'Unassigned',
		];
		$this->assertSame(expected: [$section], actual: $template['sections']);
	}//end testOpenCasesByHandlerMatchesLaunchpadsDefinition()

	/**
	 * Cases per area: the cases started in the period, in total and per district.
	 *
	 * @return void
	 */
	public function testCasesPerAreaMatchesLaunchpadsDefinition(): void {
		$this->assertArrayHasKey(key: 'dossiq-cases-per-area', array: $this->templates);
		$template = $this->templates['dossiq-cases-per-area'];

		$this->assertSame(expected: 'Cases per area', actual: $template['name']);
		$this->assertSame(expected: ['register' => 'dossiq', 'schema' => 'case'], actual: $template['dataSource']);
		$this->assertSame(expected: 'startDate', actual: $template['dateField']);

		$sections = array_column(array: $template['sections'], column_key: null, index_key: 'key');
		$this->assertSame(expected: ['casesStarted', 'casesPerArea'], actual: array_keys(array: $sections));
		$this->assertSame(expected: 'total', actual: $sections['casesStarted']['type']);
		$this->assertSame(expected: 'count', actual: $sections['casesStarted']['metric']);
		$this->assertSame(expected: 'grouped', actual: $sections['casesPerArea']['type']);
		$this->assertSame(expected: 'district', actual: $sections['casesPerArea']['groupBy']);
		$this->assertSame(expected: 'count', actual: $sections['casesPerArea']['metric']);
		$this->assertSame(expected: 'No location', actual: $sections['casesPerArea']['emptyLabel']);
		$this->assertTrue(condition: $sections['casesPerArea']['share']);
	}//end testCasesPerAreaMatchesLaunchpadsDefinition()
}//end class
