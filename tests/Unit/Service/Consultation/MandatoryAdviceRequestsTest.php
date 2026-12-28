<?php

/**
 * The mandatory advice requests a case type places on a received case.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationServiceInterface;
use OCA\Dossiq\Service\Consultation\MandatoryAdviceRequests;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for MandatoryAdviceRequests.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Consultation\MandatoryAdviceRequests::class)]
class MandatoryAdviceRequestsTest extends TestCase {

	/**
	 * The consultation data the service asked to create, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $created = [];

	/**
	 * Board DqCaseType: Brandveiligheid mandatory with the Brandweer for 4 weeks, Welstandstoets optional.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ADVICE_TYPES = [
		['name' => 'Brandveiligheid', 'mandatory' => true, 'advisoryBody' => 'body-brandweer', 'defaultTerm' => 'P4W'],
		['name' => 'Welstandstoets', 'mandatory' => false, 'advisoryBody' => 'body-welstand', 'defaultTerm' => 'P3W'],
	];

	/**
	 * The service over a case type with these advice types and a case holding these subjects.
	 *
	 * @param array<int, array<string, mixed>> $adviceTypes The case type's advice types.
	 * @param array<int, string>               $onCase      The subjects already on the case.
	 *
	 * @return MandatoryAdviceRequests
	 */
	private function requests(array $adviceTypes, array $onCase = []): MandatoryAdviceRequests {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturn(['id' => 'ct-1', 'adviceTypes' => $adviceTypes]);

		$consultations = $this->createMock(originalClassName: ConsultationServiceInterface::class);
		$consultations->method('getConsultationsForCase')->willReturn(
			array_map(static fn (string $subject): array => ['subject' => $subject], $onCase)
		);
		$consultations->method('createConsultation')->willReturnCallback(
			function (array $data): array {
				$this->created[] = $data;

				return ['id' => 'c-' . count($this->created)];
			}
		);

		$bodies = $this->createMock(originalClassName: AdvisoryBodyServiceInterface::class);
		$bodies->method('findById')->willReturnCallback(
			static fn (string $id): ?array => ['body-brandweer' => ['name' => 'Brandweer']][$id] ?? null
		);

		return new MandatoryAdviceRequests(resolver: $resolver, consultations: $consultations, bodies: $bodies);
	}//end requests()

	/**
	 * Only the mandatory type is placed, to its default advisor, due after its default term, and mandatory.
	 *
	 * @return void
	 */
	public function testOnlyTheMandatoryTypeIsPlaced(): void {
		$placed = $this->requests(adviceTypes: self::ADVICE_TYPES)->placeFor(
			caseId: 'case-1',
			caseTypeId: 'ct-1',
			today: new DateTimeImmutable('2026-12-07')
		);

		self::assertSame(expected: ['Brandveiligheid'], actual: $placed);
		self::assertSame(
			expected: [
				'parentCase'          => 'case-1',
				'subject'             => 'Brandveiligheid',
				'questionFormulation' => 'Brandveiligheid',
				'adviceAuthority'     => 'Brandweer',
				'mandatory'           => true,
				'latestResponseDate'  => '2027-01-04',
				'advisoryBodyId'      => 'body-brandweer',
			],
			actual: $this->created[0]
		);
		self::assertCount(expectedCount: 1, haystack: $this->created);
	}//end testOnlyTheMandatoryTypeIsPlaced()

	/**
	 * A type already on the case, in any case of letters, is not placed twice.
	 *
	 * @return void
	 */
	public function testATypeAlreadyOnTheCaseIsNotPlacedAgain(): void {
		$placed = $this->requests(adviceTypes: self::ADVICE_TYPES, onCase: ['brandveiligheid'])->placeFor(
			caseId: 'case-1',
			caseTypeId: 'ct-1',
			today: new DateTimeImmutable('2026-12-07')
		);

		self::assertSame(expected: [], actual: $placed);
		self::assertSame(expected: [], actual: $this->created);
	}//end testATypeAlreadyOnTheCaseIsNotPlacedAgain()

	/**
	 * An advisor that cannot be read leaves the type's own name as the authority,
	 * and no term leaves the instance's default term to the consultation service.
	 *
	 * @return void
	 */
	public function testAnUnreadableAdvisorAndNoTermFallBack(): void {
		$this->requests(adviceTypes: [['name' => 'Milieu', 'mandatory' => true, 'advisoryBody' => 'body-gone']])->placeFor(
			caseId: 'case-1',
			caseTypeId: 'ct-1',
			today: new DateTimeImmutable('2026-12-07')
		);

		self::assertSame(expected: 'Milieu', actual: $this->created[0]['adviceAuthority']);
		self::assertSame(expected: '', actual: $this->created[0]['latestResponseDate']);
		self::assertArrayNotHasKey(key: 'advisoryBodyId', array: $this->created[0]);
	}//end testAnUnreadableAdvisorAndNoTermFallBack()

	/**
	 * A case type without advice types, or with unnamed or malformed entries, places nothing.
	 *
	 * @return void
	 */
	public function testNothingMandatoryPlacesNothing(): void {
		$malformed = [['mandatory' => true], 'Brandveiligheid', ['name' => ' ', 'mandatory' => true], ['name' => 'Geluid', 'mandatory' => 'yes']];

		foreach ([[], $malformed] as $adviceTypes) {
			self::assertSame(
				expected: [],
				actual: $this->requests(adviceTypes: $adviceTypes)->placeFor(caseId: 'case-1', caseTypeId: 'ct-1', today: new DateTimeImmutable('2026-12-07'))
			);
		}

		self::assertSame(expected: [], actual: $this->created);
	}//end testNothingMandatoryPlacesNothing()

	/**
	 * A case type whose advice types are not a list places nothing and reads nothing on the case.
	 *
	 * @return void
	 */
	public function testAdviceTypesThatAreNotAListPlaceNothing(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->with('ct-1')->willReturn(['id' => 'ct-1', 'adviceTypes' => 'Brandveiligheid']);
		$consultations = $this->createMock(originalClassName: ConsultationServiceInterface::class);
		$consultations->expects($this->never())->method('getConsultationsForCase');
		$consultations->expects($this->never())->method('createConsultation');

		$requests = new MandatoryAdviceRequests(
			resolver: $resolver,
			consultations: $consultations,
			bodies: $this->createMock(originalClassName: AdvisoryBodyServiceInterface::class)
		);

		self::assertSame(expected: [], actual: $requests->placeFor(caseId: 'case-1', caseTypeId: 'ct-1', today: new DateTimeImmutable('2026-12-07')));
	}//end testAdviceTypesThatAreNotAListPlaceNothing()

	/**
	 * A default term too long for a date interval leaves the deadline to the instance's default term.
	 *
	 * @return void
	 */
	public function testATermThatOverflowsLeavesTheDeadlineEmpty(): void {
		$placed = $this->requests(
			adviceTypes: [['name' => 'Geluid', 'mandatory' => true, 'defaultTerm' => 'P99999999999999999999D']]
		)->placeFor(caseId: 'case-1', caseTypeId: 'ct-1', today: new DateTimeImmutable('2026-12-07'));

		self::assertSame(expected: ['Geluid'], actual: $placed);
		self::assertSame(expected: '', actual: $this->created[0]['latestResponseDate']);
		self::assertSame(expected: 'Geluid', actual: $this->created[0]['adviceAuthority']);
	}//end testATermThatOverflowsLeavesTheDeadlineEmpty()
}//end class
