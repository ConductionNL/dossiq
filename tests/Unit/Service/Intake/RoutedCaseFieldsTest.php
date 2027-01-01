<?php

/**
 * Unit tests for the case fields a routed message fills.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\MessageFacts;
use OCA\Dossiq\Service\Intake\RoutedCaseFields;
use PHPUnit\Framework\TestCase;

/**
 * A routed message fills the case from the route's payload, then from the message itself, and the correspondent becomes a field.
 *
 * @covers \OCA\Dossiq\Service\Intake\RoutedCaseFields
 * @uses   \OCA\Dossiq\Service\CommunicationChannel
 */
class RoutedCaseFieldsTest extends TestCase {

	/**
	 * Fields over a message facts reader that finds `$correspondent`.
	 *
	 * @param string $correspondent The correspondent the message names.
	 *
	 * @return RoutedCaseFields
	 */
	private function fields(string $correspondent): RoutedCaseFields {
		$facts = $this->createMock(MessageFacts::class);
		$facts->method('correspondent')->willReturn($correspondent);

		return new RoutedCaseFields($facts);
	}//end fields()

	/**
	 * Only the accepted payload fields are taken, trimmed; empty, blank and non-scalar values are left out.
	 *
	 * @return void
	 */
	public function testOnlyAcceptedNonBlankPayloadFieldsAreTaken(): void {
		$payload = [
			'title'              => '  Broken lamp  ',
			'description'        => '   ',
			'initiatorName'      => ['not', 'scalar'],
			'initiatorSourceId'  => 42,
			'secret'             => 'ignored',
		];

		$result = $this->fields('')->onto(['existing' => 'kept'], $payload, []);

		$this->assertSame('Broken lamp', $result['title']);
		$this->assertSame('42', $result['initiatorSourceId']);
		$this->assertSame('kept', $result['existing']);
		$this->assertArrayNotHasKey('description', $result);
		$this->assertArrayNotHasKey('initiatorName', $result);
		$this->assertArrayNotHasKey('secret', $result);
	}//end testOnlyAcceptedNonBlankPayloadFieldsAreTaken()

	/**
	 * The message text becomes the description only when the route gave none.
	 *
	 * @return void
	 */
	public function testTheMessageTextFillsAMissingDescription(): void {
		$fields = $this->fields('');

		$this->assertSame('Please help', $fields->onto([], [], ['text' => '  Please help '])['description']);
		$this->assertSame('From the route', $fields->onto([], ['description' => 'From the route'], ['text' => 'Please help'])['description']);
		$this->assertArrayNotHasKey('description', $fields->onto([], [], ['text' => '   ']));
	}//end testTheMessageTextFillsAMissingDescription()

	/**
	 * The correspondent is written as the initiator source, as a contact, unless the route already named one.
	 *
	 * @return void
	 */
	public function testTheCorrespondentBecomesTheInitiatorSource(): void {
		$result = $this->fields('+31612345678')->onto([], [], []);

		$this->assertSame('+31612345678', $result['initiatorSourceId']);
		$this->assertSame('contact', $result['initiatorType']);

		$named = $this->fields('+31612345678')->onto([], ['initiatorSourceId' => 'bsn-1'], []);

		$this->assertSame('bsn-1', $named['initiatorSourceId']);
		$this->assertArrayNotHasKey('initiatorType', $named);

		$this->assertArrayNotHasKey('initiatorSourceId', $this->fields('')->onto([], [], []));
	}//end testTheCorrespondentBecomesTheInitiatorSource()

	/**
	 * The channel words of the payload are replaced by the channel's slug and the words it came in with.
	 *
	 * @return void
	 */
	public function testTheChannelWordsAreNormalised(): void {
		$result = $this->fields('')->onto([], ['communicationChannel' => 'e-mail'], []);

		$this->assertSame('email', $result['communicationChannel']);
		$this->assertSame('e-mail', $result['communicationChannelSource']);
		$this->assertArrayNotHasKey('communicationChannel', $this->fields('')->onto([], [], []));
	}//end testTheChannelWordsAreNormalised()
}//end class
