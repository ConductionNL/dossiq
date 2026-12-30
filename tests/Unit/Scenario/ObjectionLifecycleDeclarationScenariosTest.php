<?php

/**
 * The objection schema declares every AWB step of its lifecycle on the register.
 *
 * The scenario was written when the schema was called `bezwaar` and its first
 * state `Ontvangen`; the register now has `objectionProceeding` and `Received`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/migrate-status-engine-to-or-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Scenario: All AWB bezwaar transitions are declared.
 */
class ObjectionLifecycleDeclarationScenariosTest extends TestCase {

	/**
	 * The transitions the spec names, in AWB order.
	 *
	 * @var array<int, string>
	 */
	private const TRANSITIONS = [
		'ontvankelijkheidstoets_starten',
		'in_behandeling_nemen',
		'hoorzitting_plannen',
		'hoorzitting_afronden',
		'advies_uitbrengen',
		'beslissen',
		'afronden',
		'niet_ontvankelijk_verklaren',
		'intrekken',
		'hoorzitting_overslaan',
	];

	/**
	 * The lifecycle block of the objection schema.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'), true);
		return $register['components']['schemas']['objectionProceeding']['configuration']['x-openregister-lifecycle'];
	}//end lifecycle()

	public function testEveryAwbObjectionTransitionIsDeclaredAndTheFirstStateIsReceived(): void {
		$lifecycle = $this->lifecycle();

		$this->assertSame('status', $lifecycle['field']);
		$this->assertSame('Received', $lifecycle['initial']);
		$this->assertEqualsCanonicalizing(self::TRANSITIONS, array_keys($lifecycle['transitions']));
	}//end testEveryAwbObjectionTransitionIsDeclaredAndTheFirstStateIsReceived()

	public function testEveryTransitionLeavesAStateAndEntersAnother(): void {
		foreach ($this->lifecycle()['transitions'] as $name => $transition) {
			$this->assertNotSame([], $transition['from'], $name . ' has no source state');
			$this->assertIsString($transition['to'], $name . ' has no target state');
			$this->assertNotContains($transition['to'], $transition['from'], $name . ' does not change the state');
		}
	}//end testEveryTransitionLeavesAStateAndEntersAnother()
}//end class
