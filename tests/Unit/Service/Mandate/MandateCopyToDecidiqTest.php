<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq;
use OCA\Dossiq\Service\Mandate\MandateDelegationProjection;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A fake OpenRegister: local rows by numeric schema id, decidiq's delegations by slug.
 */
final class MandateCopyObjectServiceFake {

	/**
	 * Saved objects, with their target.
	 *
	 * @var array<int, array{register: int|string, schema: int|string, object: array<string, mixed>}>
	 */
	public array $saved = [];

	/**
	 * Constructor.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $local       Local rows by schema id.
	 * @param array<int, array<string, mixed>>             $delegations Decidiq's delegations.
	 * @param bool                                         $failSave    Whether a save throws.
	 */
	public function __construct(
		private array $local,
		public array $delegations = [],
		private readonly bool $failSave = false,
	) {
	}//end __construct()

	/**
	 * Numeric search: the local matrix.
	 *
	 * @param array<string, mixed> $query The query with `@self`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjects(array $query): array {
		return ($this->local[(int)($query['@self']['schema'] ?? 0)] ?? []);
	}//end searchObjects()

	/**
	 * Slug search: decidiq's delegations, and only those.
	 *
	 * @param string               $register The register slug.
	 * @param string               $schema   The schema slug.
	 * @param array<string, mixed> $filters  Ignored.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
		if ($register !== 'decidiq' || $schema !== 'authority-delegation') {
			throw new RuntimeException('unexpected slug search ' . $register . '/' . $schema);
		}

		return $this->delegations;
	}//end searchObjectsBySlug()

	/**
	 * Save, recording the target.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param ObjectSaveOptions    $options The target.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
		if ($this->failSave === true) {
			throw new RuntimeException('refused');
		}

		$this->saved[]       = ['register' => $options->target->register, 'schema' => $options->target->schema, 'object' => $object];
		$this->delegations[] = $object;

		return $object;
	}//end saveObject()

	/**
	 * Run as the system: the fake has no users.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed
	 */
	public function runAsSystem(callable $operation): mixed {
		return $operation();
	}//end runAsSystem()
}//end class

/**
 * The copy of the mandate matrix into decidiq.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
final class MandateCopyToDecidiqTest extends TestCase {

	/**
	 * Schema ids per config key, as an install stores them.
	 */
	private const CONFIG = [
		'register'                         => '5',
		'mandaterings_besluit_schema'      => '11',
		'mandaat_schema'                   => '12',
		'organisatie_rol_schema'           => '13',
		'medewerker_rol_toewijzing_schema' => '14',
	];

	/**
	 * A matrix: one held mandate with two holders, one lapsed, one nobody holds, one narrowed.
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private static function matrix(): array {
		$mandate = static fn (string $id, string $role, array $over = []): array => array_merge(
			['id' => $id, 'mandateNumber' => $id, 'mandateDecision' => 'b-1', 'mandateeRole' => $role, 'competenceType' => 'mandate', 'status' => 'active', 'validFrom' => '2026-01-01', 'terms' => ['decisionTypes' => ['vergunning']]],
			$over
		);

		return [
			11 => [['id' => 'b-1', 'decisionName' => 'Mandaatbesluit', 'status' => 'determined', 'effectiveFrom' => '2026-01-01']],
			12 => [
				$mandate('m-held', 'r-1'),
				$mandate('m-lapsed', 'r-1', ['status' => 'lapsed']),
				$mandate('m-nobody', 'r-2'),
				$mandate('m-narrow', 'r-1', ['terms' => ['decisionTypes' => ['vergunning'], 'caseTypes' => ['ct-1']]]),
			],
			13 => [['id' => 'r-1', 'roleName' => 'Vergunningverlener'], ['id' => 'r-2', 'roleName' => 'Niemand']],
			14 => [
				['id' => 'a-1', 'userId' => 'lars', 'roleId' => 'r-1', 'allocationType' => 'primair', 'validFrom' => '2026-01-01'],
				['id' => 'a-2', 'userId' => 'noor', 'roleId' => 'r-1', 'allocationType' => 'observer', 'validFrom' => '2026-04-01', 'validUntil' => '2026-12-31'],
			],
		];
	}//end matrix()

	/**
	 * The copy over a fake store.
	 *
	 * @param MandateCopyObjectServiceFake|null $store  The store, or null for none.
	 * @param array<string, string>             $config The config values.
	 *
	 * @return MandateCopyToDecidiq
	 */
	private function copy(?MandateCopyObjectServiceFake $store, array $config = self::CONFIG): MandateCopyToDecidiq {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new MandateCopyToDecidiq(settingsService: $settings, projection: new MandateDelegationProjection(), logger: new NullLogger());
	}//end copy()

	/**
	 * A dry run counts what it would copy and why it skips, and writes nothing.
	 *
	 * @return void
	 */
	public function testDryRunCountsAndWritesNothing(): void {
		$store   = new MandateCopyObjectServiceFake(local: self::matrix());
		$summary = $this->copy(store: $store)->copy(write: false, today: '2026-06-01');

		$this->assertSame('ok', $summary['status']);
		$this->assertSame(2, $summary['copied']);
		$this->assertSame(0, $summary['alreadyThere']);
		$this->assertSame(
			[
				'the mandate is not active'                                                         => 2,
				'no one is assigned the mandate\'s role'                                            => 1,
				'narrowed by case type or confidentiality, which a decidiq delegation cannot express' => 2,
			],
			$summary['skipped']
		);
		$this->assertSame([], $store->saved);
	}//end testDryRunCountsAndWritesNothing()

	/**
	 * A run writes one delegation per holder into decidiq; a second run writes nothing new.
	 *
	 * @return void
	 */
	public function testWritesEachHolderOnceAndIsIdempotent(): void {
		$store = new MandateCopyObjectServiceFake(local: self::matrix());
		$copy  = $this->copy(store: $store);

		$first = $copy->copy(write: true, today: '2026-06-01');
		$this->assertSame(2, $first['copied']);
		$this->assertSame(['decidiq', 'decidiq'], array_column($store->saved, 'register'));
		$this->assertSame(['authority-delegation', 'authority-delegation'], array_column($store->saved, 'schema'));
		$objects = array_column($store->saved, 'object');
		$this->assertSame(['lars', 'noor'], array_column($objects, 'delegateUser'));
		$this->assertSame(['dossiq:mandate/m-held/assignment/a-1', 'dossiq:mandate/m-held/assignment/a-2'], array_column($objects, 'migratedFromObject'));
		$this->assertSame(['2026-01-01', '2026-04-01'], array_column($objects, 'validFrom'));

		$second = $copy->copy(write: true, today: '2026-06-01');
		$this->assertSame(0, $second['copied']);
		$this->assertSame(2, $second['alreadyThere']);
		$this->assertCount(2, $store->saved);
	}//end testWritesEachHolderOnceAndIsIdempotent()

	/**
	 * A refused write is counted as failed, not as copied.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsCounted(): void {
		$summary = $this->copy(store: new MandateCopyObjectServiceFake(local: self::matrix(), failSave: true))->copy(write: true, today: '2026-06-01');

		$this->assertSame(0, $summary['copied']);
		$this->assertSame(2, $summary['failed']);
	}//end testAFailedWriteIsCounted()

	/**
	 * Without OpenRegister or a configured matrix schema the copy is blocked, never an empty success.
	 *
	 * @return void
	 */
	public function testBlockedWithoutStoreOrConfiguration(): void {
		$this->assertSame('blocked', $this->copy(store: null)->copy(write: false, today: '2026-06-01')['status']);

		$config = self::CONFIG;
		$config['medewerker_rol_toewijzing_schema'] = '';
		$this->assertSame('blocked', $this->copy(store: new MandateCopyObjectServiceFake(local: []), config: $config)->copy(write: false, today: '2026-06-01')['status']);
	}//end testBlockedWithoutStoreOrConfiguration()

	/**
	 * A holder the projection cannot copy is skipped with its reason, and only the others are written.
	 *
	 * @return void
	 */
	public function testAHolderTheProjectionSkipsIsCountedWithItsReason(): void {
		$matrix       = self::matrix();
		$matrix[14][] = ['id' => 'a-3', 'userId' => '  ', 'roleId' => 'r-1', 'allocationType' => 'primair', 'validFrom' => '2026-01-01'];
		$store        = new MandateCopyObjectServiceFake(local: $matrix);

		$summary = $this->copy(store: $store)->copy(write: true, today: '2027-02-01');

		$this->assertSame(1, $summary['copied']);
		$this->assertSame(1, $summary['skipped']['the role assignment names no account']);
		$this->assertSame(1, $summary['skipped']['the window has already closed']);
		$this->assertSame(['lars'], array_column(array_column($store->saved, 'object'), 'delegateUser'));
	}//end testAHolderTheProjectionSkipsIsCountedWithItsReason()
}//end class
