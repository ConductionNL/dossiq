<?php

/**
 * Enforcement letter templates test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/template-library/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The warning and pre-announcement letters an LHS recommendation opens the composer on (dossiq#6062).
 */
class EnforcementLetterTemplatesTest extends TestCase {

	/**
	 * Both letters ship as document templates, each filed under its document type.
	 *
	 * @return void
	 */
	public function testTheEnforcementLettersAreShipped(): void {
		$dir = __DIR__.'/../../../lib/Settings/templates/';
		$letters = [
			'handhaving-waarschuwing' => ['Waarschuwingsbrief', 'Waarschuwing'],
			'handhaving-vooraankondiging' => ['Vooraankondigingsbrief', 'zienswijze'],
		];
		foreach ($letters as $id => [$documentType, $phrase]) {
			$template = json_decode(json: (string) file_get_contents(filename: $dir.$id.'.json'), associative: true);
			$this->assertSame(
				expected: [$id, 'document', '1.0.0', $documentType],
				actual: [$template['id'], $template['category'], $template['version'], $template['documentType']]
			);
			$this->assertStringContainsString(needle: $phrase, haystack: $template['body']);
			$this->assertStringContainsString(needle: '{{case.identifier}}', haystack: $template['body']);
		}
	}//end testTheEnforcementLettersAreShipped()

	/**
	 * Each What now? button of the recommendation opens the composer on its own letter.
	 *
	 * @return void
	 */
	public function testTheRecommendationOpensTheMatchingLetter(): void {
		$manifest = json_decode(json: (string) file_get_contents(filename: __DIR__.'/../../../src/manifest.json'), associative: true);
		$pages = array_filter(array: $manifest['pages'], callback: static fn (array $page): bool => $page['id'] === 'LhsRecommendationDetail');
		$page = array_values(array: $pages)[0];

		$byStage = [];
		foreach ($page['config']['primaryActionByStage'] as $stage => $action) {
			$byStage[$stage] = $action['props']['template'];
		}

		$this->assertSame(
			expected: [
				'warning' => 'handhaving-waarschuwing',
				'herstelactie' => 'handhaving-waarschuwing',
				'last_under_penaltypayment' => 'handhaving-vooraankondiging',
				'last_plus_pv' => 'handhaving-vooraankondiging',
				'bestuursdwang' => 'handhaving-vooraankondiging',
				'pv_plus_bestuursdwang' => 'handhaving-vooraankondiging',
			],
			actual: $byStage
		);
	}//end testTheRecommendationOpensTheMatchingLetter()
}//end class
