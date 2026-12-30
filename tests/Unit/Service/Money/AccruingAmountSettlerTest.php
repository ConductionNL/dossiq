<?php

/**
 * Unit tests for AccruingAmountSettler on a neutral late-fee fixture.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Exception\RefusedException;
use DateTimeImmutable;
use OCA\Dossiq\Service\Money\AccruingAmountSettler;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\Dossiq\Tests\Unit\Service\FakeStoredObject;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

require_once __DIR__ . '/../../Fixtures/FakeTermijnStore.php';

/**
 * A late fee of 100 cents a day accrues from startDate; the store plays
 * OpenRegister's save-time materialisation of the stored calculation.
 *
 * @spec openspec/specs/accruing-amount/spec.md
 */
final class AccruingAmountSettlerTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The store.
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * Build the settler over a store whose save materialises `accrued`.
	 *
	 * @param string $schemaKey The configured schema key.
	 *
	 * @return AccruingAmountSettler
	 */
	private function settler(string $schemaKey = 'late_fee_schema'): AccruingAmountSettler {
		$this->objects = new class extends FakeTermijnStore {
			/**
			 * Save, re-materialising the accrued amount the way OpenRegister does.
			 *
			 * @param array<string, mixed> $object The object.
			 * @param array|null $extend Unused.
			 * @param string|int|null $register Register.
			 * @param string|int|null $schema Schema.
			 * @param string|null $uuid Uuid.
			 * @param bool $_rbac Unused.
			 * @param bool $_multitenancy Unused.
			 * @param bool $silent Unused.
			 * @param bool $_validation Unused.
			 *
			 * @return FakeStoredObject
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): FakeStoredObject {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$silent = $options->policy->silent ?? false;
				$_validation = $options->policy->validation ?? true;
				$until = new DateTimeImmutable((string)($object['stoppedOn'] ?? 'today'));
				$days = max(0, (int)(new DateTimeImmutable((string)$object['startDate']))->diff($until)->format('%r%a'));
				$object['accrued'] = $days * 100;
				return parent::saveObject($object, $options, $_rbac, $_multitenancy);
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'r',
				'late_fee_schema' => 'lateFee',
				default => '',
			}
		);

		return new AccruingAmountSettler(settingsService: $settings, dates: $this->caseDates());
	}//end settler()

	/**
	 * Settling stops the clock on the given day, sets the status and locks
	 * the amount OpenRegister materialised up to that day.
	 *
	 * @return void
	 */
	public function testSettleStopsTheClockAndLocksTheMaterialisedAmount(): void {
		$settler = $this->settler();
		$this->objects->seed('lateFee', ['id' => 'f1', 'startDate' => '2026-03-01', 'status' => 'running']);

		$row = $settler->settle(schemaConfigKey: 'late_fee_schema', id: 'f1', status: 'stopped', options: ['stopAt' => new DateTimeImmutable('2026-03-08 15:00'), 'amountField' => 'accrued', 'lockField' => 'finalAmount']);

		self::assertSame('2026-03-08', $row['stoppedOn']);
		self::assertSame('stopped', $row['status']);
		self::assertSame(700, $row['finalAmount']);
		self::assertSame(700, $this->objects->store['lateFee']['f1']['finalAmount']);
	}//end testSettleStopsTheClockAndLocksTheMaterialisedAmount()

	/**
	 * A row that already stopped keeps its stop day: a later settle (an
	 * objection, then a decision) does not let the amount run on.
	 *
	 * @return void
	 */
	public function testAnEarlierStopDayIsKept(): void {
		$settler = $this->settler();
		$this->objects->seed('lateFee', ['id' => 'f1', 'startDate' => '2026-03-01', 'stoppedOn' => '2026-03-04', 'status' => 'frozen']);

		$row = $settler->settle(schemaConfigKey: 'late_fee_schema', id: 'f1', status: 'stopped', options: ['stopAt' => new DateTimeImmutable('2026-03-20'), 'amountField' => 'accrued', 'lockField' => 'finalAmount']);

		self::assertSame('2026-03-04', $row['stoppedOn']);
		self::assertSame(300, $row['finalAmount']);
	}//end testAnEarlierStopDayIsKept()

	/**
	 * An unknown id answers null; an unconfigured store is an error, never a silent zero.
	 *
	 * @return void
	 */
	public function testMissingRowIsNullAndMissingStoreIsAnError(): void {
		$settler = $this->settler();
		self::assertNull($settler->settle(schemaConfigKey: 'late_fee_schema', id: 'nope', status: 'stopped'));

		$this->expectException(RuntimeException::class);
		$settler->settle(schemaConfigKey: 'unconfigured_schema', id: 'f1', status: 'stopped');
	}//end testMissingRowIsNullAndMissingStoreIsAnError()

	/**
	 * A second settle of a settled amount changes nothing; an amount another step decided is refused.
	 *
	 * @return void
	 */
	public function testASettledAmountStaysAndADecidedOneIsRefused(): void {
		$settler = $this->settler();
		$this->objects->seed('lateFee', ['id' => 'f1', 'startDate' => '2026-03-01', 'stoppedOn' => '2026-03-04', 'status' => 'stopped', 'finalAmount' => 300]);
		$this->objects->seed('lateFee', ['id' => 'f2', 'startDate' => '2026-03-01', 'stoppedOn' => '2026-03-04', 'status' => 'decided', 'finalAmount' => 250]);

		$row = $settler->settle(schemaConfigKey: 'late_fee_schema', id: 'f1', status: 'stopped', options: ['stopAt' => new DateTimeImmutable('2026-03-20'), 'amountField' => 'accrued', 'lockField' => 'finalAmount']);
		self::assertSame(300, $row['finalAmount']);
		self::assertSame('2026-03-04', $row['stoppedOn']);

		try {
			$settler->settle(schemaConfigKey: 'late_fee_schema', id: 'f2', status: 'stopped', options: ['amountField' => 'accrued', 'lockField' => 'finalAmount']);
			self::fail('a decided amount is not settled again');
		} catch (RefusedException $e) {
			self::assertSame('amount-already-locked', $e->getRule());
		}

		self::assertSame(250, $this->objects->store['lateFee']['f2']['finalAmount']);
		self::assertSame('decided', $this->objects->store['lateFee']['f2']['status']);
	}//end testASettledAmountStaysAndADecidedOneIsRefused()

	/**
	 * A decision stops the clock on its day and locks what accrued up to then.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accruing-amount/spec.md (REQ-ACA-002)
	 */
	public function testADecisionStopsThePenaltyAndLocksItsAmount(): void {
		$settler = $this->settler();
		$this->objects->seed('lateFee', ['id' => 'p1', 'startDate' => '2026-03-24', 'status' => 'running']);

		$row = $settler->settle(schemaConfigKey: 'late_fee_schema', id: 'p1', status: 'gestopt-wegens-decision', options: ['stopAt' => new DateTimeImmutable('2026-04-03'), 'amountField' => 'accrued', 'lockField' => 'definitiveAmount']);

		self::assertSame('gestopt-wegens-decision', $row['status']);
		self::assertSame('2026-04-03', $row['stoppedOn']);
		self::assertSame(1000, $row['definitiveAmount']);
		self::assertSame(1000, $this->objects->store['lateFee']['p1']['definitiveAmount']);
	}//end testADecisionStopsThePenaltyAndLocksItsAmount()

	/**
	 * A penalty reconsidered after an objection keeps its decided amount: settling answers 409.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accruing-amount/spec.md (REQ-ACA-003)
	 */
	public function testSettlingAReconsideredPenaltyKeepsItsDecidedAmount(): void {
		$settler = $this->settler();
		$this->objects->seed('lateFee', ['id' => 'p2', 'startDate' => '2026-03-01', 'stoppedOn' => '2026-03-04', 'status' => 'completed', 'definitiveAmount' => 30000]);

		try {
			$settler->settle(schemaConfigKey: 'late_fee_schema', id: 'p2', status: 'gestopt-wegens-decision', options: ['amountField' => 'accrued', 'lockField' => 'definitiveAmount']);
			self::fail('a reconsidered amount is not settled again');
		} catch (RefusedException $e) {
			self::assertSame('amount-already-locked', $e->getRule());
		}

		self::assertSame(30000, $this->objects->store['lateFee']['p2']['definitiveAmount']);
		self::assertSame('completed', $this->objects->store['lateFee']['p2']['status']);
	}//end testSettlingAReconsideredPenaltyKeepsItsDecidedAmount()
}//end class
