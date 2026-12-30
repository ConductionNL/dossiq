<?php

/**
 * The supplier qualifications an account manager has to get renewed reach their queue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue\Source;

use OCA\Dossiq\Service\Queue\Source\QualificationRenewalSource;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Dossiq\Service\Queue\Source\QualificationRenewalSource::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\Source\RegisterBackedSource::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueItem::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class QualificationRenewalSourceTest extends TestCase {
	use PersonalSourcesL10n;

	/**
	 * The source over a store answering contracts and qualifications.
	 *
	 * @param array<int, array<string, mixed>> $contracts      The supplierContract rows.
	 * @param array<int, array<string, mixed>> $qualifications The procurementSupplierQualification rows, by supplier.
	 * @param object|null                      $store          Set to the store, for its recorded searches.
	 */
	private function source(array $contracts, array $qualifications, ?object &$store = null): QualificationRenewalSource {
		$store = new class($contracts, $qualifications) {
			/** @var list<array<int|string, mixed>> */
			public array $searches = [];

			public function __construct(private array $contracts, private array $qualifications) {
			}

			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				$this->searches[] = [$schema, $filters];
				if ($schema === 'supplierContract') {
					return $this->contracts;
				}

				return array_values(array_filter($this->qualifications, static fn (array $row): bool => $row['supplier'] === $filters['supplier']));
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ['register' => 'dossiq'][$key] ?? $default);

		return new QualificationRenewalSource($settings, $this->l10n());
	}//end source()

	public function testAQualificationEndingWithinNinetyDaysIsOnTheAccountManagersQueue(): void {
		$soon = (new \DateTimeImmutable('today'))->modify('+20 days')->format('Y-m-d');
		$later = (new \DateTimeImmutable('today'))->modify('+200 days')->format('Y-m-d');
		$past = (new \DateTimeImmutable('today'))->modify('-3 days')->format('Y-m-d');
		$source = $this->source(
			[['id' => 'c-1', 'supplierRef' => 'sup-acme', 'accountManager' => 'rbos'], ['id' => 'c-2', 'supplierRef' => 'sup-acme', 'accountManager' => 'rbos']],
			[
				['id' => 'q-iso', 'supplier' => 'sup-acme', 'title' => 'ISO 9001', 'validUntil' => $soon.'T00:00:00+00:00'],
				['id' => 'q-co2', 'supplier' => 'sup-acme', 'title' => 'CO2-prestatieladder', 'validUntil' => $later],
				['id' => 'q-kyc', 'supplier' => 'sup-acme', 'title' => 'KYC', 'validUntil' => $past],
				['id' => 'q-none', 'supplier' => 'sup-acme', 'title' => 'No end'],
			],
			$store
		);

		$items = $source->itemsFor('rbos');

		$this->assertSame(['supplierContract', ['accountManager' => 'rbos', '_limit' => 100]], $store->searches[0]);
		$this->assertCount(2, $store->searches, 'one supplier read once, though two contracts name it');
		$this->assertSame(['q-iso', 'q-kyc'], array_map(static fn ($item): string => $item->subjectId, $items));
		$this->assertSame(['ISO 9001', $soon], [$items[0]->title, $items[0]->dueAt]);
		$this->assertSame(['name' => 'SupplierDetail', 'params' => ['id' => 'sup-acme']], $items[0]->route);
		$this->assertSame('qualificationRenewals', $items[0]->source);
	}//end testAQualificationEndingWithinNinetyDaysIsOnTheAccountManagersQueue()

	public function testNobodyAndSomeoneWithoutContractsHaveNothing(): void {
		$this->assertSame([], $this->source([], [])->itemsFor(''));
		$this->assertSame([], $this->source([], [['id' => 'q', 'supplier' => 's', 'validUntil' => '2000-01-01']])->itemsFor('rbos'));
	}//end testNobodyAndSomeoneWithoutContractsHaveNothing()

	public function testItCoversTheOfficersReminder(): void {
		$this->assertSame(['notification:qualificationExpiringOfficers'], $this->source([], [])->mechanisms());
	}//end testItCoversTheOfficersReminder()
	/**
	 * The queue names the source and says when a row leaves it, translated.
	 *
	 * @return void
	 */
	public function testItNamesItselfAndWhenARowLeaves(): void {
		$source = $this->source([], []);

		$this->assertSame('Supplier qualifications to renew', $source->label());
		$this->assertSame('A qualification leaves when it is renewed, or when you no longer manage a contract with the supplier.', $source->closesWhen());
	}//end testItNamesItselfAndWhenARowLeaves()
}//end class
