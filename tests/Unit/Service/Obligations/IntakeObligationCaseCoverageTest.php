<?php

/**
 * Tests for the intake-obligation case seam's edges: an unconfigured store,
 * an unreadable case, a missing entry, a failed write and the system seam.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Obligations;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\Obligations\IntakeObligationCase;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The case seam answers null, [] or false where the store or the entry is not there.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Obligations\IntakeObligationCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
final class IntakeObligationCaseCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The seam over an object service and a register.
	 *
	 * @param object|null $objectService The object service, or null for none.
	 * @param string      $register      The configured register.
	 *
	 * @return IntakeObligationCase
	 */
	private function cases(?object $objectService, string $register = 'dossiq'): IntakeObligationCase {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => $register,
				'case_schema' => 'case',
				default => '',
			}
		);
		$dates = $this->createMock(originalClassName: CaseDateNormaliser::class);
		$dates->method('nowAsMoment')->willReturn('2026-12-07T10:00:00+01:00');

		return new IntakeObligationCase(settingsService: $settings, dates: $dates, logger: $this->logger);
	}//end cases()

	/**
	 * An object service whose find and patch fail.
	 *
	 * @return object
	 */
	private function failingStore(): object {
		return new class {
			/**
			 * Always fails.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return never
			 */
			public function find(mixed ...$args): never {
				throw new RuntimeException('store down');
			}

			/**
			 * Always fails.
			 *
			 * @param ObjectPatch $patch Ignored.
			 *
			 * @return never
			 */
			public function patchObject(ObjectPatch $patch): never {
				throw new RuntimeException('write refused');
			}
		};
	}//end failingStore()

	/**
	 * A case with one awaiting entry.
	 *
	 * @return array<string, mixed>
	 */
	private function case(): array {
		return ['id' => 'case-1', IntakeObligationCase::FIELD => [['kind' => 'deposit', 'state' => 'awaiting'], 'not-an-entry']];
	}//end case()

	/**
	 * No store, an unconfigured register or a blank id reads no case.
	 *
	 * @return void
	 */
	public function testNoStoreOrBlankIdReadsNothing(): void {
		$this->assertNull($this->cases(objectService: null)->read(caseId: 'case-1'));
		$this->assertNull($this->cases(objectService: $this->failingStore(), register: '')->read(caseId: 'case-1'));
		$this->logger->expects($this->never())->method('warning');
		$this->assertNull($this->cases(objectService: $this->failingStore())->read(caseId: '   '));
	}//end testNoStoreOrBlankIdReadsNothing()

	/**
	 * A failing read is logged as a warning and reads as no case.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndReadsNull(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq intake obligations: the case could not be read',
			['case' => 'case-1', 'error' => 'store down']
		);

		$this->assertNull($this->cases(objectService: $this->failingStore())->read(caseId: 'case-1'));
	}//end testAFailingReadIsLoggedAndReadsNull()

	/**
	 * A case without the field has no entries; non-record entries are dropped.
	 *
	 * @return void
	 */
	public function testEntriesAreTheRecordsOnly(): void {
		$cases = $this->cases(objectService: null);

		$this->assertSame([], $cases->entries(case: ['id' => 'case-1', IntakeObligationCase::FIELD => 'oops']));
		$this->assertSame([['kind' => 'deposit', 'state' => 'awaiting']], $cases->entries(case: $this->case()));
	}//end testEntriesAreTheRecordsOnly()

	/**
	 * A kind the case does not carry, or a blank kind, has no entry and no state.
	 *
	 * @return void
	 */
	public function testAMissingOrBlankKindHasNoEntry(): void {
		$cases = $this->cases(objectService: null);

		$this->assertSame([], $cases->entryOf(case: $this->case(), kind: 'permit'));
		$this->assertSame([], $cases->entryOf(case: $this->case(), kind: '  '));
		$this->assertNull($cases->stateOf(case: $this->case(), kind: ''));
		$this->assertSame(['kind' => 'deposit', 'state' => 'awaiting'], $cases->entryOf(case: $this->case(), kind: ' deposit '));
	}//end testAMissingOrBlankKindHasNoEntry()

	/**
	 * Writing the state of a kind the case does not carry writes nothing.
	 *
	 * @return void
	 */
	public function testWritingAMissingKindWritesNothing(): void {
		$this->assertFalse($this->cases(objectService: $this->failingStore())->writeState(case: $this->case(), kind: 'permit', state: 'settled'));
		$this->assertFalse($this->cases(objectService: null)->writeState(case: $this->case(), kind: 'deposit', state: 'settled'));
	}//end testWritingAMissingKindWritesNothing()

	/**
	 * A refused write is logged and answers false.
	 *
	 * @return void
	 */
	public function testARefusedWriteIsLoggedAndAnswersFalse(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq intake obligations: the state could not be written on the case',
			['case' => 'case-1', 'error' => 'write refused']
		);

		$this->assertFalse($this->cases(objectService: $this->failingStore())->writeState(case: $this->case(), kind: 'deposit', state: 'settled'));
	}//end testARefusedWriteIsLoggedAndAnswersFalse()

	/**
	 * A landed write sets the state and the moment, sets given fields and removes null ones.
	 *
	 * @return void
	 */
	public function testALandedWriteCarriesTheStateAndTheFields(): void {
		$store = new class {
			/**
			 * The patches received.
			 *
			 * @var array<int, ObjectPatch>
			 */
			public array $patches = [];

			/**
			 * Records the patch.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = $patch;
				return ['id' => 'case-1'];
			}
		};
		$case = ['id' => 'case-1', IntakeObligationCase::FIELD => [['kind' => 'deposit', 'state' => 'awaiting', 'code' => 'x']]];

		$this->assertTrue($this->cases(objectService: $store)->writeState(case: $case, kind: 'deposit', state: 'settled', fields: ['code' => null, 'holder' => 'h-1']));
		$this->assertCount(1, $store->patches);
		$this->assertSame('case-1', $store->patches[0]->objectId);
		$this->assertSame(
			[IntakeObligationCase::FIELD => [['kind' => 'deposit', 'state' => 'settled', 'holder' => 'h-1', 'settledAt' => '2026-12-07T10:00:00+01:00']]],
			$store->patches[0]->data
		);
	}//end testALandedWriteCarriesTheStateAndTheFields()

	/**
	 * Without OpenRegister the system seam answers the fallback and runs nothing.
	 *
	 * @return void
	 */
	public function testTheSystemSeamWithoutAStoreAnswersTheFallback(): void {
		$ran = false;
		$this->assertSame('fallback', $this->cases(objectService: null)->asSystem(
			operation: static function () use (&$ran): string {
				$ran = true;
				return 'ran';
			},
			fallback: 'fallback'
		));
		$this->assertFalse($ran);
		$this->assertSame('ran', $this->cases(objectService: new \stdClass())->asSystem(operation: static fn (): string => 'ran', fallback: 'fallback'));
	}//end testTheSystemSeamWithoutAStoreAnswersTheFallback()
}//end class
