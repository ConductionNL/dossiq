<?php

/**
 * Tests for PortalFeeCases: the resident's own case by the reference they quote.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\PortalFeeCases;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class PortalFeeCasesTest extends TestCase {
	/**
	 * A finder over a fixed set of cases that honours (or ignores) the filters.
	 *
	 * @param array<int, array<string, mixed>> $cases         The stored cases.
	 * @param bool                             $honourFilters Whether the store applies the filters.
	 */
	private function finder(array $cases, bool $honourFilters = true): PortalFeeCases {
		return new class($cases, $honourFilters, $this->createMock(SettingsService::class), $this->createMock(LoggerInterface::class)) extends PortalFeeCases {
			/** @var array<int, array<string, mixed>> */
			public array $searches = [];

			public function __construct(private array $stored, private bool $honour, SettingsService $settings, LoggerInterface $logger) {
				parent::__construct(settingsService: $settings, logger: $logger);
			}

			protected function rows(array $filters): array {
				$this->searches[] = $filters;
				if ($this->honour === false) {
					return $this->stored;
				}

				return array_values(array_filter($this->stored, static function (array $row) use ($filters): bool {
					foreach ($filters as $key => $value) {
						if ((string)($row[$key] ?? '') !== $value) {
							return false;
						}
					}

					return true;
				}));
			}
		};
	}//end finder()

	private const ANNA = ['id' => '0b5c7f3e-2c4a-4d1b-9f6e-1a2b3c4d5e6f', 'identifier' => '2026-0042', 'externalReference' => 'AANV-77', 'portalSubject' => 'subject-ref-anna'];

	private const BERT = ['id' => '9f8e7d6c-5b4a-4321-8765-0fedcba98765', 'identifier' => '2026-0043', 'portalSubject' => 'subject-ref-bert'];

	public function testTheCaseNumberFindsTheResidentsCase(): void {
		self::assertSame(self::ANNA['id'], $this->finder([self::ANNA, self::BERT])->ownCase(subjectRef: 'subject-ref-anna', reference: '2026-0042')['id'] ?? null);
	}//end testTheCaseNumberFindsTheResidentsCase()

	public function testTheEarlierReferenceFindsIt(): void {
		self::assertSame(self::ANNA['id'], $this->finder([self::ANNA])->ownCase(subjectRef: 'subject-ref-anna', reference: 'AANV-77')['id'] ?? null);
	}//end testTheEarlierReferenceFindsIt()

	public function testTheUuidFindsIt(): void {
		self::assertSame(self::ANNA['id'], $this->finder([self::ANNA])->ownCase(subjectRef: 'subject-ref-anna', reference: strtoupper(self::ANNA['id']))['id'] ?? null);
	}//end testTheUuidFindsIt()

	public function testSomeoneElsesCaseNumberFindsNothing(): void {
		self::assertNull($this->finder([self::ANNA, self::BERT])->ownCase(subjectRef: 'subject-ref-anna', reference: '2026-0043'));
	}//end testSomeoneElsesCaseNumberFindsNothing()

	public function testAStoreThatIgnoresTheFiltersStillHandsOutNoOtherCase(): void {
		$finder = $this->finder([self::BERT, self::ANNA], honourFilters: false);

		self::assertNull($finder->ownCase(subjectRef: 'subject-ref-anna', reference: '2026-0043'));
		self::assertSame(self::ANNA['id'], $finder->ownCase(subjectRef: 'subject-ref-anna', reference: '2026-0042')['id'] ?? null);
	}//end testAStoreThatIgnoresTheFiltersStillHandsOutNoOtherCase()

	public function testTheUuidIsTakenFromSelfWhenTheRowHasNoId(): void {
		$row = self::ANNA;
		unset($row['id']);
		$row['@self'] = ['id' => self::ANNA['id']];

		self::assertSame(self::ANNA['id'], $this->finder([$row])->ownCase(subjectRef: 'subject-ref-anna', reference: '2026-0042')['id'] ?? null);
	}//end testTheUuidIsTakenFromSelfWhenTheRowHasNoId()

	public function testEverySearchIsScopedToTheSubject(): void {
		$finder = $this->finder([self::BERT]);
		$finder->ownCase(subjectRef: 'subject-ref-anna', reference: self::BERT['id']);

		self::assertCount(3, $finder->searches);
		foreach ($finder->searches as $filters) {
			self::assertSame('subject-ref-anna', $filters['portalSubject']);
		}
	}//end testEverySearchIsScopedToTheSubject()

	public function testAnEmptySubjectOrReferenceReadsNothing(): void {
		$finder = $this->finder([self::ANNA]);

		self::assertNull($finder->ownCase(subjectRef: '', reference: '2026-0042'));
		self::assertNull($finder->ownCase(subjectRef: 'subject-ref-anna', reference: ' '));
		self::assertSame([], $finder->searches);
	}//end testAnEmptySubjectOrReferenceReadsNothing()

	public function testWithoutAStoreNothingIsFound(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);

		self::assertNull((new PortalFeeCases(settingsService: $settings, logger: $this->createMock(LoggerInterface::class)))->ownCase(subjectRef: 'subject-ref-anna', reference: '2026-0042'));
	}//end testWithoutAStoreNothingIsFound()
}//end class
