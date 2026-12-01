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
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Substitution\RegisteredOnBehalfRecipients
 */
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

		$this->assertInstanceOf(RecipientResolverInterface::class, $resolver);
		$this->assertSame(
			['jan'],
			$resolver->resolve(object: $this->substitution(data: ['absentee' => ' jan ', 'substitute' => 'marieke', 'createdBy' => 'coordinator']), context: [])
		);
	}//end testACoordinatorsRegistrationReachesTheAbsentee()

	/**
	 * A handler registering their own cover is not told, and an unknown registrar tells nobody.
	 *
	 * @return void
	 */
	public function testOwnRegistrationAndAnUnknownRegistrarReachNobody(): void {
		$resolver = new RegisteredOnBehalfRecipients();

		$this->assertSame([], $resolver->resolve(object: $this->substitution(data: ['absentee' => 'jan', 'createdBy' => 'jan']), context: []));
		$this->assertSame([], $resolver->resolve(object: $this->substitution(data: ['absentee' => 'jan', 'createdBy' => ' ']), context: []));
		$this->assertSame([], $resolver->resolve(object: $this->substitution(data: ['absentee' => 'jan']), context: []));
		$this->assertSame([], $resolver->resolve(object: $this->substitution(data: ['absentee' => '', 'createdBy' => 'coordinator']), context: []));
	}//end testOwnRegistrationAndAnUnknownRegistrarReachNobody()
}//end class
