<?php

/**
 * A routed message becomes case fields: accepted payload fields, the channel as a slug, and the correspondent as initiator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\MessageFacts;
use OCA\Dossiq\Service\Intake\RoutedCaseFields;
use PHPUnit\Framework\TestCase;

class RoutedCaseFieldsEdgeCasesTest extends TestCase {

	private function fields(string $correspondent = ''): RoutedCaseFields {
		$facts = $this->createMock(MessageFacts::class);
		$facts->method('correspondent')->willReturn($correspondent);

		return new RoutedCaseFields($facts);
	}

	public function testOnlyAcceptedScalarFieldsAreCopiedTrimmed(): void {
		$object = $this->fields()->onto(['caseType' => 'ct1'], [
			'title' => '  Kapotte lamp ',
			'description' => '',
			'initiatorName' => ['x'],
			'status' => 'closed',
		], []);

		$this->assertSame(['caseType' => 'ct1', 'title' => 'Kapotte lamp'], $object);
	}

	public function testTheChannelBecomesASlugAndKeepsItsOriginalWordingWhenItDiffers(): void {
		$object = $this->fields()->onto([], ['communicationChannel' => 'E-mail'], []);

		$this->assertSame('email', $object['communicationChannel']);
		$this->assertSame('E-mail', $object['communicationChannelSource']);
	}

	public function testAChannelThatIsAlreadyASlugKeepsNoSource(): void {
		$object = $this->fields()->onto([], ['communicationChannel' => 'post'], []);

		$this->assertSame('post', $object['communicationChannel']);
		$this->assertArrayNotHasKey('communicationChannelSource', $object);
	}

	public function testWithoutAChannelNoChannelFieldRemains(): void {
		$object = $this->fields()->onto([], ['title' => 'x'], []);

		$this->assertArrayNotHasKey('communicationChannel', $object);
	}

	public function testAnEmptyDescriptionFallsBackToTheMessageText(): void {
		$object = $this->fields()->onto([], [], ['text' => '  Er ligt een tak op straat. ']);

		$this->assertSame('Er ligt een tak op straat.', $object['description']);
	}

	public function testADescriptionFromThePayloadIsNotReplacedByTheMessageText(): void {
		$object = $this->fields()->onto([], ['description' => 'Eigen tekst'], ['text' => 'Berichttekst']);

		$this->assertSame('Eigen tekst', $object['description']);
	}

	public function testTheCorrespondentBecomesTheInitiatorOnlyWhenNoneWasGiven(): void {
		$fields = $this->fields('citizen@example.nl');

		$this->assertSame(
			['initiatorSourceId' => 'citizen@example.nl', 'initiatorType' => 'contact'],
			$fields->onto([], [], [])
		);
		$this->assertSame(
			['initiatorSourceId' => 'bsn-1'],
			$fields->onto([], ['initiatorSourceId' => 'bsn-1'], [])
		);
	}

	public function testNoCorrespondentLeavesTheInitiatorOut(): void {
		$this->assertSame([], $this->fields('')->onto([], [], []));
	}
}
