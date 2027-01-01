<?php

/**
 * The Woo request portal form declaration is internally consistent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Portal
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\DisclosureRequestPortalForm as Form;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A field the form asks but does not map is lost on submit; a choices field
 * without options renders empty in portaliq; a field in no step is never asked.
 */
#[CoversClass(\OCA\Dossiq\Portal\DisclosureRequestPortalForm::class)]
class DisclosureRequestPortalFormTest extends TestCase {

	/**
	 * Every field is mapped onto the case and configured, and nothing else is.
	 *
	 * @return void
	 */
	public function testEveryFieldIsMappedAndConfigured(): void {
		$this->assertSame(Form::FIELDS, array_keys(Form::FIELD_MAP));
		$this->assertSame(Form::FIELDS, array_keys(Form::FIELD_CONFIGS));
		foreach (Form::FIELD_CONFIGS as $field => $config) {
			$this->assertNotSame('', trim((string)($config['label'] ?? '')), $field.' has a label');
		}
	}

	/**
	 * Every field is asked in exactly one step, and the last step is the review.
	 *
	 * @return void
	 */
	public function testEveryFieldIsAskedInExactlyOneStep(): void {
		$asked = [];
		foreach (Form::STEPS as $step) {
			array_push($asked, ...($step['fields'] ?? []));
		}

		sort($asked);
		$fields = Form::FIELDS;
		sort($fields);
		$this->assertSame($fields, $asked);
		$steps = Form::STEPS;
		$this->assertTrue(end($steps)['review'] ?? false);
	}

	/**
	 * Every choices field has static options with a value and a label, and only choices fields have options.
	 *
	 * @return void
	 */
	public function testChoicesFieldsHaveTheirOptions(): void {
		$choices = array_keys(array_filter(Form::FIELD_CONFIGS, static fn (array $config): bool => ($config['widget'] ?? '') === 'choices'));
		$this->assertSame($choices, array_keys(Form::OPTIONS));
		foreach (Form::OPTIONS as $field => $provider) {
			$this->assertSame('static', $provider['type'], $field);
			$this->assertNotEmpty($provider['options'], $field);
			foreach ($provider['options'] as $option) {
				$this->assertNotSame('', $option['value'] ?? '', $field);
				$this->assertNotSame('', $option['label'] ?? '', $field);
			}
		}
	}

	/**
	 * The request period is asked as dates, and the confirmation names the case and its deadline.
	 *
	 * @return void
	 */
	public function testDatesAndConfirmation(): void {
		$this->assertSame('date', Form::FIELD_CONFIGS['periodeVan']['input']);
		$this->assertSame('date', Form::FIELD_CONFIGS['periodeTot']['input']);
		$this->assertStringContainsString('{identifier}', Form::CONFIRMATION['body']);
		$this->assertStringContainsString('{deadlineDay}', Form::CONFIRMATION['body']);
	}
}
