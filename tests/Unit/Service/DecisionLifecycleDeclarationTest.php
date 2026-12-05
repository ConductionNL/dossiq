<?php

/**
 * The beschikking schema declares on the register what StateMachineService
 * and DecisionDocumentLifecycle hold in PHP: the edges, the frozen content
 * fields per state, their refusal text and the write-once successor pointer.
 *
 * Both copies are enforced until phase 2 of decision-lifecycle-on-the-register
 * deletes the PHP one; this test is what keeps them from drifting meanwhile.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\StateMachineServiceInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\StateMachineService;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

class DecisionLifecycleDeclarationTest extends TestCase {

	/**
	 * The beschikking schema as the fragment ships it.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/30-beschikking.json'), true);
		return $fragment['components']['schemas']['beschikking'];
	}//end schema()

	/**
	 * Edges as sorted "from>to" strings.
	 *
	 * @param array<string, array<int, string>> $table From-state to its permitted targets.
	 *
	 * @return array<int, string>
	 */
	private static function edgesOf(array $table): array {
		$edges = [];
		foreach ($table as $from => $targets) {
			foreach ($targets as $to) {
				$edges[] = $from . '>' . $to;
			}
		}

		sort($edges);
		return array_values(array_unique($edges));
	}//end edgesOf()

	public function testTheDeclaredEdgesAreExactlyTheTwoPhpTables(): void {
		$beschikking = (new ReflectionClassConstant(StateMachineService::class, 'TRANSITIONS'))->getValue();
		$expected = self::edgesOf(array_merge_recursive($beschikking, DecisionDocumentLifecycle::TRANSITIONS));

		$declared = [];
		foreach ($this->schema()['x-openregister-lifecycle']['transitions'] as $transition) {
			foreach ($transition['from'] as $from) {
				$declared[$from][] = $transition['to'];
			}
		}

		$this->assertSame($expected, self::edgesOf($declared));
	}//end testTheDeclaredEdgesAreExactlyTheTwoPhpTables()

	public function testEveryStateIsInTheEnumAndTheLifecycleStartsInDraft(): void {
		$schema = $this->schema();
		$lifecycle = $schema['x-openregister-lifecycle'];
		$this->assertSame('currentStatus', $lifecycle['field']);
		$this->assertSame('draft', $lifecycle['initial']);

		$enum = $schema['properties']['currentStatus']['enum'];
		foreach ($lifecycle['transitions'] as $name => $transition) {
			$this->assertContains($transition['to'], $enum, $name);
			foreach ($transition['from'] as $from) {
				$this->assertContains($from, $enum, $name);
			}
		}
	}//end testEveryStateIsInTheEnumAndTheLifecycleStartsInDraft()

	public function testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone(): void {
		$states = $this->schema()['x-openregister-lifecycle']['states'];
		$this->assertEqualsCanonicalizing(StateMachineService::IMMUTABLE_STATUSES, array_keys($states));

		foreach ($states as $state => $block) {
			$rules = $block['fields']['readOnly'];
			$this->assertCount(1, $rules, $state);
			$this->assertSame(StateMachineServiceInterface::CONTENT_FIELDS, $rules[0]['fields'], $state);
			$this->assertSame(StateMachineServiceInterface::IMMUTABLE_MESSAGE, $rules[0]['message'], $state);
			// No groups: the freeze binds administrators too, as the PHP guard does.
			$this->assertArrayNotHasKey('groups', $rules[0], $state);
		}
	}//end testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone()

	public function testEveryFrozenFieldIsAPropertyOfTheSchema(): void {
		$properties = $this->schema()['properties'];
		foreach (StateMachineServiceInterface::CONTENT_FIELDS as $field) {
			$this->assertArrayHasKey($field, $properties, $field);
		}
	}//end testEveryFrozenFieldIsAPropertyOfTheSchema()

	public function testTheWriteOnceFieldsAreImmutable(): void {
		$properties = $this->schema()['properties'];
		foreach (StateMachineServiceInterface::WRITE_ONCE_FIELDS as $field) {
			$this->assertTrue($properties[$field]['immutable'] ?? false, $field);
		}
	}//end testTheWriteOnceFieldsAreImmutable()
}//end class
