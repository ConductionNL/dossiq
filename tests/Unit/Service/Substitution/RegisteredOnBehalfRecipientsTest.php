<?php

/**
 * RegisteredOnBehalfRecipients: the absentee hears of a substitution only when
 * somebody else registered it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#scenario-coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Substitution;

use OCA\Dossiq\Service\Substitution\RegisteredOnBehalfRecipients;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientResolverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Substitution\RegisteredOnBehalfRecipients::class)]
final class RegisteredOnBehalfRecipientsTest extends TestCase {
	/**
	 * A substitution object with the given data.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return ObjectEntity
	 */
	private function substitution(array $data): ObjectEntity {
		$object = $this->createMock(ObjectEntity::class);
		$object->method('getObject')->willReturn($data);

		return $object;
	}//end substitution()

	/**
	 * A coordinator's registration reaches the absentee.
	 *
	 * @return void
	 */
	public function testACoordinatorsRegistrationReachesTheAbsentee(): void {
		$resolver = new RegisteredOnBehalfRecipients();

		$this->assertInstanceOf(expected: RecipientResolverInterface::class, actual: $resolver);
		$registration = $this->substitution(data: ['absentee' => ' jan ', 'substitute' => 'marieke', 'createdBy' => 'coordinator']);
		$this->assertSame(
			expected: ['jan'],
			actual: $resolver->resolve(object: $registration, context: [])
		);
	}//end testACoordinatorsRegistrationReachesTheAbsentee()

	/**
	 * A handler registering their own cover is not told, and an unknown registrar tells nobody.
	 *
	 * @return void
	 */
	public function testOwnRegistrationAndAnUnknownRegistrarReachNobody(): void {
		$resolver = new RegisteredOnBehalfRecipients();

		foreach ([
			['absentee' => 'jan', 'createdBy' => 'jan'],
			['absentee' => 'jan', 'createdBy' => ' '],
			['absentee' => 'jan'],
			['absentee' => '', 'createdBy' => 'coordinator'],
		] as $data) {
			$this->assertSame(expected: [], actual: $resolver->resolve(object: $this->substitution(data: $data), context: []));
		}
	}//end testOwnRegistrationAndAnUnknownRegistrarReachNobody()

	/**
	 * A created registration notifies both people: the substitute by field, the absentee through this resolver.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#scenario-coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
	 */
	public function testACreatedRegistrationNotifiesTheSubstituteAndTheAbsentee(): void {
		$fragment = json_decode(
			json: (string)file_get_contents(filename: __DIR__.'/../../../../lib/Settings/register.d/62-handler-vervanging.json'),
			associative: true
		);
		$rules    = [];
		foreach ($fragment['components']['schemas'] as $schema) {
			$rules += (array)($schema['x-openregister-notifications'] ?? []);
		}

		$created = array_filter($rules, static fn (array $rule): bool => ($rule['trigger']['type'] ?? '') === 'created' && ($rule['enabled'] ?? false) === true);
		$recipients = array_merge(...array_values(array_map(static fn (array $rule): array => $rule['recipients'], $created)));

		$this->assertContains(needle: ['kind' => 'field', 'field' => 'substitute'], haystack: $recipients);
		$this->assertContains(needle: ['kind' => 'expression', 'resolver' => RegisteredOnBehalfRecipients::class], haystack: $recipients);
	}//end testACreatedRegistrationNotifiesTheSubstituteAndTheAbsentee()
}//end class
