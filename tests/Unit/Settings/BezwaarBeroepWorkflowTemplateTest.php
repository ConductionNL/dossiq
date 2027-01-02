<?php

/**
 * Unit tests for the shipped Bezwaar and Beroep workflow templates.
 *
 * The bezwaar-beroep package writes these two templates on install (the setup
 * action seed, or occ dossiq:package:install bezwaar-beroep), so they are data
 * the procedure starts from: these tests read the shipped flow files and check
 * what the workflow-definition-model spec says each template holds.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/workflow-definition-model/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The two templates of the bezwaar-beroep package.
 *
 * @coversNothing
 */
class BezwaarBeroepWorkflowTemplateTest extends TestCase {
	/**
	 * The package directory.
	 *
	 * @var string
	 */
	private const PACKAGE = __DIR__.'/../../../lib/Settings/packages/bezwaar-beroep/';

	/**
	 * Read one shipped JSON file of the package.
	 *
	 * @param string $file The file, relative to the package.
	 *
	 * @return array<string, mixed>
	 */
	private static function read(string $file): array {
		$decoded = json_decode(json: (string) file_get_contents(filename: self::PACKAGE.$file), associative: true, flags: JSON_THROW_ON_ERROR);
		self::assertIsArray(actual: $decoded);

		return $decoded;
	}//end read()

	/**
	 * A flow template with its steps and transitions decoded.
	 *
	 * @param string $name bezwaar or beroep.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(string $name): array {
		$template = self::read(file: "flows/{$name}.json");
		foreach (['steps', 'transitions'] as $key) {
			$template[$key] = json_decode(json: $template[$key], associative: true, flags: JSON_THROW_ON_ERROR);
		}

		return $template;
	}//end template()

	/**
	 * The guard types of the first transition with a Dutch label.
	 *
	 * @param array<int, array<string, mixed>> $transitions The template's transitions.
	 * @param string                           $label       The Dutch label.
	 *
	 * @return array<int, string>
	 */
	private static function guardsOf(array $transitions, string $label): array {
		foreach ($transitions as $transition) {
			if (($transition['label']['nl'] ?? null) === $label) {
				return array_column(array: ($transition['guards'] ?? []), column_key: 'type');
			}
		}

		self::fail(message: "no transition labelled {$label}");
	}//end guardsOf()

	/**
	 * Assert a template is published, on its case type, and moves only between that case type's statuses.
	 *
	 * @param array<string, mixed> $template   The template.
	 * @param string               $identifier The case type's identifier.
	 *
	 * @return void
	 */
	private static function assertPublishedOnItsOwnStatuses(array $template, string $identifier): void {
		$package  = self::read(file: 'case-type.json');
		$matching = array_filter(array: $package['caseType'], callback: static fn (array $row): bool => $row['identifier'] === $identifier);
		$caseType = array_values(array: $matching)[0];
		$statuses = array_column(
			array: array_filter(array: $package['statusTypes'], callback: static fn (array $row): bool => $row['caseType'] === $caseType['id']),
			column_key: 'id'
		);

		self::assertSame(expected: $caseType['id'], actual: $template['caseType']);
		self::assertSame(expected: 'published', actual: $template['lifecycleStatus']);
		self::assertFalse(condition: $template['isDraft']);
		self::assertTrue(condition: $template['isActive']);
		foreach ($template['transitions'] as $transition) {
			self::assertContains(needle: $transition['fromStatus'], haystack: $statuses, message: 'from a status of another case type');
			self::assertContains(needle: $transition['toStatus'], haystack: $statuses, message: 'to a status of another case type');
		}

		foreach ($template['steps'] as $step) {
			self::assertContains(needle: $step['status'], haystack: $statuses, message: "step {$step['title']} on a status of another case type");
		}
	}//end assertPublishedOnItsOwnStatuses()

	/**
	 * The Bezwaar template is published with every step and guarded transition the spec lists.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md#scenario-bezwaar-workflow-template-is-seeded-after-repair
	 *
	 * @return void
	 */
	public function testTheBezwaarTemplateIsShippedPublishedWithItsStepsAndGuards(): void {
		$template = self::template(name: 'bezwaar');
		self::assertPublishedOnItsOwnStatuses(template: $template, identifier: 'bezwaar');

		$this->assertSame(
			expected: [
				'Registreer bezwaarschrift', 'Controleer volledigheid', 'Bevestig ontvangst',
				'Toets termijn', 'Toets belanghebbendheid', 'Toets besluit-karakter',
				'Stel dossier samen', 'Informeer primair beslisser', 'Plan hoorzitting of registreer afzien',
				'Verstuur uitnodigingen', 'Bereid hoorzitting voor',
				'Maak verslag', 'Deel verslag met partijen',
				'Stel advies op', 'Deel advies met bestuursorgaan',
				'Neem beslissing', 'Stel besluit op', 'Verstuur besluit met rechtsmiddelenclausule',
			],
			actual: array_column(array: $template['steps'], column_key: 'title')
		);
		$this->assertSame(expected: ['roleGuard'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Start toets'));
		$this->assertSame(expected: ['requiredField'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Ontvankelijk'));
		$this->assertSame(
			expected: ['requiredField', 'requiredField'],
			actual: self::guardsOf(transitions: $template['transitions'], label: 'Beslissing nemen')
		);
		$this->assertSame(expected: ['checklist'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Afronden'));
		$this->assertSame(expected: [], actual: self::guardsOf(transitions: $template['transitions'], label: 'Hoorzitting plannen'));
	}//end testTheBezwaarTemplateIsShippedPublishedWithItsStepsAndGuards()

	/**
	 * The Beroep template is published with every transition the spec's table lists.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md#scenario-beroep-workflow-template-is-seeded-after-repair
	 *
	 * @return void
	 */
	public function testTheBeroepTemplateIsShippedPublishedWithItsTransitions(): void {
		$template = self::template(name: 'beroep');
		self::assertPublishedOnItsOwnStatuses(template: $template, identifier: 'beroep');

		$labels = array_map(callback: static fn (array $t): string => $t['label']['nl'], array: $template['transitions']);
		$labels = array_values(array: array_unique(array: $labels));
		sort($labels);
		$this->assertSame(
			expected: [
				'Afronden', 'Intrekken', 'Schikking treffen', 'Start verweer',
				'Uitspraak registreren', 'Verweer indienen', 'Zitting afronden', 'Zitting plannen',
			],
			actual: $labels
		);
		$this->assertSame(expected: ['roleGuard'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Start verweer'));
		$this->assertSame(expected: ['requiredDocument'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Verweer indienen'));
		$this->assertSame(expected: ['requiredField'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Uitspraak registreren'));
		$this->assertSame(expected: ['requiredField'], actual: self::guardsOf(transitions: $template['transitions'], label: 'Schikking treffen'));
		$this->assertSame(expected: [], actual: self::guardsOf(transitions: $template['transitions'], label: 'Zitting plannen'));
	}//end testTheBeroepTemplateIsShippedPublishedWithItsTransitions()

	/**
	 * The shipped Bezwaar case type is one record with the six-week term, extension and suspension allowed, and a published workflow template on it.
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md#scenario-bezwaar-casetype-is-present-and-correctly-configured-after-installation
	 *
	 * @return void
	 */
	public function testTheBezwaarCaseTypeIsShippedOnceWithItsTermsAndATemplate(): void {
		$package  = self::read(file: 'case-type.json');
		$isBezwaar = static fn (array $row): bool => $row['identifier'] === 'bezwaar';
		$matching  = array_values(array: array_filter(array: $package['caseType'], callback: $isBezwaar));

		$this->assertCount(expectedCount: 1, haystack: $matching);
		$this->assertSame(expected: 'P6W', actual: $matching[0]['processingDeadline']);
		$this->assertTrue(condition: $matching[0]['extensionAllowed']);
		$this->assertTrue(condition: $matching[0]['suspensionAllowed']);

		$template = self::template(name: 'bezwaar');
		$this->assertSame(expected: $matching[0]['id'], actual: $template['caseType']);
		$this->assertSame(expected: 'published', actual: $template['lifecycleStatus']);
	}//end testTheBezwaarCaseTypeIsShippedOnceWithItsTermsAndATemplate()
}//end class
