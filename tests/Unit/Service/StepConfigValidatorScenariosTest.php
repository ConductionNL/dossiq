<?php


/**
 * The step config validator, the scenarios of its spec one by one
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\StepConfigValidator;
use PHPUnit\Framework\TestCase;

/**
 * Each scenario of the validation requirement, asserted on its Then.
 *
 * @covers \OCA\Dossiq\Service\StepConfigValidator
 * @uses \OCA\Dossiq\Service\StepConfig\EscalationRuleValidator
 *
 * @spec openspec/specs/process-step-configuration/spec.md
 */
final class StepConfigValidatorScenariosTest extends TestCase {
	/**
	 * The paths of a validator answer.
	 *
	 * @param array $errors The validator's answer.
	 *
	 * @return array<int, string>
	 */
	private static function paths(array $errors): array {
		return array_column(array: $errors, column_key: 'path');
	}//end paths()

	/**
	 * A step with only a business-days SLA passes.
	 *
	 * @return void
	 */
	public function testAValidStepPasses(): void {
		$step = ['config' => ['sla' => ['unit' => 'businessDays', 'value' => 5]]];

		$this->assertSame(expected: [], actual: StepConfigValidator::validate(step: $step));
	}//end testAValidStepPasses()

	/**
	 * An unknown SLA unit is refused at the step's own path.
	 *
	 * @return void
	 */
	public function testAnInvalidSlaUnitFailsWithItsPath(): void {
		$step   = ['config' => ['sla' => ['unit' => 'weeks', 'value' => 5]]];
		$errors = StepConfigValidator::validate(step: $step, stepIndex: 2);

		$this->assertSame(expected: ['steps[2].config.sla.unit'], actual: self::paths(errors: $errors));
		$this->assertSame(expected: 'unknown_sla_unit', actual: $errors[0]['code']);
	}//end testAnInvalidSlaUnitFailsWithItsPath()

	/**
	 * An SLA value above the maximum is refused on the value.
	 *
	 * @return void
	 */
	public function testASlaValueAboveTheMaximumFails(): void {
		$step   = ['config' => ['sla' => ['unit' => 'hours', 'value' => StepConfigValidator::SLA_VALUE_MAX + 1]]];
		$errors = StepConfigValidator::validate(step: $step);

		$this->assertSame(expected: ['steps[0].config.sla.value'], actual: self::paths(errors: $errors));
		$this->assertSame(expected: 'out_of_range', actual: $errors[0]['code']);
		$atMax = ['config' => ['sla' => ['unit' => 'hours', 'value' => StepConfigValidator::SLA_VALUE_MAX]]];
		$this->assertSame(expected: [], actual: StepConfigValidator::validate(step: $atMax));
	}//end testASlaValueAboveTheMaximumFails()

	/**
	 * Required fields are not checked when there is no schema to check against.
	 *
	 * @return void
	 */
	public function testTheRequiredFieldCheckIsSkippedOnAnEmptySchema(): void {
		$step = ['config' => ['requiredFields' => ['foo', 'bar']]];

		$this->assertSame(expected: [], actual: StepConfigValidator::validate(step: $step, caseTypeSchema: []));
		$this->assertSame(
			expected: ['steps[0].config.requiredFields[0]', 'steps[0].config.requiredFields[1]'],
			actual: self::paths(errors: StepConfigValidator::validate(step: $step, caseTypeSchema: ['properties' => ['title' => []]]))
		);
	}//end testTheRequiredFieldCheckIsSkippedOnAnEmptySchema()

	/**
	 * An auto-action outside the default catalogue is refused on its key.
	 *
	 * @return void
	 */
	public function testAnAutoActionOutsideTheCatalogueFails(): void {
		$step   = ['config' => ['autoActions' => [['key' => 'launchMissiles']]]];
		$errors = StepConfigValidator::validate(step: $step);

		$this->assertSame(expected: ['steps[0].config.autoActions[0].key'], actual: self::paths(errors: $errors));
		$this->assertSame(expected: 'unknown_action_key', actual: $errors[0]['code']);
		$inCatalogue = ['config' => ['autoActions' => [['key' => StepConfigValidator::DEFAULT_ACTION_CATALOG[0]]]]];
		$this->assertSame(expected: [], actual: StepConfigValidator::validate(step: $inCatalogue));
	}//end testAnAutoActionOutsideTheCatalogueFails()

	/**
	 * An escalation trigger outside the enum is refused at the trigger's path.
	 *
	 * @return void
	 */
	public function testAnEscalationTriggerOutsideTheEnumFails(): void {
		$step   = ['config' => ['escalationRule' => ['offsetUnit' => 'hours', 'trigger' => 'whenever']]];
		$errors = StepConfigValidator::validate(step: $step);

		$this->assertContains(needle: 'steps[0].config.escalationRule.trigger', haystack: self::paths(errors: $errors));
		$codes = array_column(array: $errors, column_key: 'code', index_key: 'path');
		$this->assertSame(expected: 'unknown_trigger', actual: $codes['steps[0].config.escalationRule.trigger']);
	}//end testAnEscalationTriggerOutsideTheEnumFails()
}//end class
