<?php

/**
 * The organisation onboarding package runs its intake and abort from the header.
 *
 * The case type of `organisatie-onboarding` declares its header buttons as
 * configuration: a primary "Intake afronden" that moves the case from the
 * intake to the set-up phase, and "Afbreken" that asks for a reason and ends
 * the case. These tests read the shipped JSON, so a renamed status or a
 * dropped transition breaks here instead of on the demo.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * @spec openspec/specs/case-type-packages/spec.md
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Header actions of the onboarding case type resolve to the statuses the spec names.
 */
#[CoversNothing]
class OrganisationOnboardingPackageTest extends TestCase {

	/**
	 * The package's case-type document.
	 *
	 * @return array<string, mixed>
	 */
	private function document(): array {
		$file = __DIR__.'/../../../lib/Settings/packages/organisatie-onboarding/case-type.json';
		$data = json_decode(json: (string)file_get_contents(filename: $file), associative: true);
		$this->assertIsArray(actual: $data, message: 'case-type.json of organisatie-onboarding must parse');

		return $data;
	}//end document()

	/**
	 * The transition action with the given id.
	 *
	 * @param string $id The action id.
	 *
	 * @return array<string, mixed>
	 */
	private function action(string $id): array {
		foreach (($this->document()['caseType']['transitionActions'] ?? []) as $action) {
			if (($action['id'] ?? null) === $id) {
				return $action;
			}
		}

		$this->fail(message: "transition action $id is not declared");
	}//end action()

	/**
	 * The status type with the given id.
	 *
	 * @param string $id The status type id.
	 *
	 * @return array<string, mixed>
	 */
	private function statusType(string $id): array {
		foreach ($this->document()['statusTypes'] as $status) {
			if (($status['id'] ?? null) === $id) {
				return $status;
			}
		}

		$this->fail(message: "status $id is not a status of the case type");
	}//end statusType()

	/**
	 * Scenario: the intake is completed from the header.
	 *
	 * @return void
	 */
	public function testIntakeAfrondenMovesTheCaseIntoSetUp(): void {
		$caseType = $this->document()['caseType'];
		$this->assertSame(expected: 'complete-intake', actual: $caseType['primaryAction']);
		$this->assertTrue(condition: $caseType['stepProgress']);

		$action = $this->action(id: 'complete-intake');
		$this->assertSame(expected: 'Intake afronden', actual: $action['label']);

		$target = $this->statusType(id: $action['to']);
		$this->assertSame(expected: ['nl' => 'In uitvoering', 'en' => 'Being set up'], actual: $target['name']);
		$this->assertSame(expected: 'Inrichten tenant', actual: $target['phase']);
		$this->assertFalse(condition: $target['isFinal']);

		$statuses = [];
		foreach ($this->document()['statusTypes'] as $status) {
			$statuses[$status['name']['nl']] = $status['phase'];
		}
		$this->assertSame(expected: 'Intake', actual: $statuses['In behandeling']);
	}//end testIntakeAfrondenMovesTheCaseIntoSetUp()

	/**
	 * Scenario: aborting asks for a reason.
	 *
	 * @return void
	 */
	public function testAfbrekenAsksWhyAndEndsTheCase(): void {
		$this->assertContains(needle: 'abort-onboarding', haystack: $this->document()['caseType']['headerActions']);

		$action = $this->action(id: 'abort-onboarding');
		$this->assertSame(expected: 'Afbreken', actual: $action['label']);
		$this->assertTrue(condition: $action['reason']['required']);
		$this->assertNotSame(expected: '', actual: trim(string: (string)$action['reason']['label']));

		$target = $this->statusType(id: $action['to']);
		$this->assertSame(expected: ['nl' => 'Beëindigd', 'en' => 'Ended'], actual: $target['name']);
		$this->assertTrue(condition: $target['isFinal']);
		$this->assertSame(expected: 'closed', actual: $target['role'], message: 'a final status the flow closes on carries role closed');
	}//end testAfbrekenAsksWhyAndEndsTheCase()

	/**
	 * The initial status is the first one, and every header action is either a
	 * declared transition or a generic case action.
	 *
	 * @return void
	 */
	public function testHeaderActionsResolve(): void {
		$document = $this->document();
		$caseType = $document['caseType'];
		$ordered  = $document['statusTypes'];
		usort(array: $ordered, callback: static fn (array $a, array $b): int => ($a['order'] <=> $b['order']));
		$this->assertSame(expected: $ordered[0]['id'], actual: $caseType['initialStatus']);

		$declared = array_column(array: $caseType['transitionActions'], column_key: 'id');
		foreach ($caseType['headerActions'] as $id) {
			$this->assertTrue(
				condition: in_array(needle: $id, haystack: $declared, strict: true) === true || $id === 'request-information',
				message: "header action $id is neither a transition of the case type nor a generic action"
			);
		}
	}//end testHeaderActionsResolve()
}//end class
