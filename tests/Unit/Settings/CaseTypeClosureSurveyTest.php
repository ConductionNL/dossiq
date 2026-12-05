<?php

/**
 * A case type may ask a survey when its case closes; one shipped flow sends it through OpenRegister.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the fragment as OpenRegister imports it.
 */
class CaseTypeClosureSurveyTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/99-case-type-closure-survey.json';

	/**
	 * The fragment's schemas.
	 *
	 * @return array<string, mixed>
	 */
	private static function schemas(): array {
		return json_decode((string)file_get_contents(self::FRAGMENT), true)['components']['schemas'];
	}//end schemas()

	/**
	 * The shipped flow.
	 *
	 * @return array<string, mixed>
	 */
	private static function flow(): array {
		return self::schemas()['case']['configuration']['x-openregister-flows'][0];
	}//end flow()

	/**
	 * The case type declares the survey and its wait, and the case carries both from its type.
	 *
	 * @return void
	 */
	public function testTheCaseTypeDeclaresTheSurveyAndTheCaseCarriesIt(): void {
		$schemas = self::schemas();
		$this->assertSame(['closureSurvey', 'closureSurveyDelay'], array_keys($schemas['caseType']['properties']));
		$this->assertSame('3 days', $schemas['caseType']['properties']['closureSurveyDelay']['default']);

		$calculations = $schemas['case']['configuration']['x-openregister-calculations'];
		foreach (['closureSurvey', 'closureSurveyDelay'] as $key) {
			$this->assertTrue($schemas['case']['properties'][$key]['readOnly']);
			$this->assertTrue($calculations[$key]['materialise']);
			$this->assertSame(['prop' => '@ref.caseType.' . $key], $calculations[$key]['expression']);
		}
	}//end testTheCaseTypeDeclaresTheSurveyAndTheCaseCarriesIt()

	/**
	 * A status change reads the case again, goes on only for a closed case of a type with a survey and a portal resident, and invites through OpenRegister's step.
	 *
	 * @return void
	 */
	public function testAClosingCaseOfASurveyedTypeInvitesItsResident(): void {
		$nodes = array_column(self::flow()['nodes'], null, 'id');

		$this->assertSame(['event' => 'object.updated', 'register' => 'dossiq', 'schema' => 'case', 'changedFields' => ['status']], $nodes['start']['config']);
		$this->assertSame(['id' => '{{id}}', 'isFinalStatus' => true], $nodes['case-closed']['config']['filters']);
		$this->assertTrue($nodes['case-closed']['config']['fanOut']);
		$this->assertSame(
			['and' => [['!!' => [['var' => 'json.closureSurvey']]], ['!!' => [['var' => 'json.portalSubject']]]]],
			$nodes['survey-declared']['config']['condition']
		);
		$this->assertSame('openregister.survey-invite', $nodes['invite']['type']);
		$this->assertSame(
			['register' => 'surveys', 'survey' => '{{closureSurvey}}', 'respondent' => '{{portalSubject}}', 'delay' => '{{closureSurveyDelay}}'],
			$nodes['invite']['config']
		);

		$edges = array_map(static fn (array $e): string => $e['from'] . '>' . $e['to'], self::flow()['edges']);
		$this->assertSame(['start>case-closed', 'case-closed>survey-declared', 'survey-declared>invite', 'invite>end'], $edges);
	}//end testAClosingCaseOfASurveyedTypeInvitesItsResident()
}//end class
