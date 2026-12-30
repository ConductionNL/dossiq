<?php

/**
 * ConflictResolutionService edge-case unit tests
 *
 * The writes that fail (marking the record resolved, storing the newest
 * office value), a client_wins choice with nothing to write, a record without
 * an outbox row, and the odd object shapes OpenRegister may hand back.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-inspection-conflict-card/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Sync;

use DateTimeImmutable;
use OCA\Dossiq\Service\Access\ObjectUpdateRight;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Sync\ConflictResolutionService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An object as OpenRegister returns it: data through jsonSerialize, with a metadata block.
 */
class ConflictEdgesObject implements \JsonSerializable {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data The object's data.
	 */
	public function __construct(
		public readonly array $data,
	) {
	}//end __construct()

	/**
	 * The data with OpenRegister's metadata block.
	 *
	 * @return array<string, mixed> The data.
	 */
	public function jsonSerialize(): array {
		return array_merge($this->data, ['@self' => ['owner' => 'anja']]);
	}//end jsonSerialize()
}//end class

/**
 * An object whose data is not an array.
 */
class ConflictEdgesScalarObject implements \JsonSerializable {

	/**
	 * Serialises to a string.
	 *
	 * @return string Not data.
	 */
	public function jsonSerialize(): string {
		return 'not-an-array';
	}//end jsonSerialize()
}//end class

/**
 * An object service handing back whatever it holds and recording finds and patches.
 */
class ConflictEdgesObjectServiceDouble {

	/**
	 * Every find, in order, as [schema, id].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public array $finds = [];

	/**
	 * Every successful patch, in order, as [schema, id, changes].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	public array $patches = [];

	/**
	 * Schemas whose writes throw.
	 *
	 * @var array<int, string>
	 */
	public array $failingSchemas = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $objects Keyed schema, then id; any value.
	 */
	public function __construct(
		public array $objects,
	) {
	}//end __construct()

	/**
	 * Find one object; an unknown id throws, a known one is returned as held.
	 *
	 * @param string                 $id            The id.
	 * @param ObjectFindOptions|null $options       Register and schema.
	 * @param bool                   $_rbac         RBAC.
	 * @param bool                   $_multitenancy Multitenancy.
	 *
	 * @return mixed What is held.
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
		$schema = (string)$options?->schema;
		$this->finds[] = [$schema, $id];
		if (array_key_exists($id, ($this->objects[$schema] ?? [])) === false) {
			throw new RuntimeException('not found');
		}

		return $this->objects[$schema][$id];
	}//end find()

	/**
	 * Record the patch, or throw for a failing schema.
	 *
	 * @param ObjectPatch $patch         The patch.
	 * @param bool        $_rbac         RBAC.
	 * @param bool        $_multitenancy Multitenancy.
	 *
	 * @return array<string, mixed> The changes.
	 */
	public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
		$schema = (string)$patch->target->schema;
		if (in_array($schema, $this->failingSchemas, true) === true) {
			throw new RuntimeException('write refused');
		}

		$this->patches[] = [$schema, $patch->objectId, $patch->data];

		return $patch->data;
	}//end patchObject()
}//end class

/**
 * Edge cases of ConflictResolutionService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Sync\ConflictResolutionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Sync\ConflictResolutionOutcome::class)]
#[UsesClass(\OCA\Dossiq\Service\Sync\ConflictResolutionRequest::class)]
#[UsesClass(\OCA\Dossiq\Service\Sync\DottedPath::class)]
class ConflictResolutionServiceEdgesTest extends TestCase {

	private const RESOLVED_AT = '2026-11-13T10:00:00+00:00';

	/**
	 * The update-right mock.
	 *
	 * @var ObjectUpdateRight&MockObject
	 */
	private ObjectUpdateRight $updateRight;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->updateRight = $this->createMock(ObjectUpdateRight::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over the object service.
	 *
	 * @param ConflictEdgesObjectServiceDouble $objectService The object service.
	 *
	 * @return ConflictResolutionService The service.
	 */
	private function service(ConflictEdgesObjectServiceDouble $objectService): ConflictResolutionService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'register' ? 'dossiq' : '')
		);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable(self::RESOLVED_AT));

		return new ConflictResolutionService(
			settings: $settings,
			updateRight: $this->updateRight,
			time: $time,
			logger: $this->logger,
		);
	}//end service()

	/**
	 * A store with one conflict record on one target and one outbox row.
	 *
	 * @param array<string, mixed> $recordChanges Overrides on the record.
	 * @param string               $officeText    The target's current text.
	 *
	 * @return ConflictEdgesObjectServiceDouble The store.
	 */
	private function store(array $recordChanges = [], string $officeText = 'office'): ConflictEdgesObjectServiceDouble {
		$record = array_merge(
			[
				'syncQueueRef' => 'q-1',
				'targetRegister' => 'dossiq',
				'targetSchema' => 'run',
				'targetId' => 'run-1',
				'conflictFields' => ['note'],
				'clientVersion' => ['note' => 'device'],
				'serverVersion' => ['note' => 'office'],
			],
			$recordChanges
		);

		return new ConflictEdgesObjectServiceDouble(
			[
				'conflictRecord' => ['c-1' => new ConflictEdgesObject($record)],
				'run' => ['run-1' => new ConflictEdgesObject(['note' => $officeText])],
				'syncQueue' => ['q-1' => new ConflictEdgesObject(['status' => 'conflict'])],
			]
		);
	}//end store()

	/**
	 * A record that cannot be marked resolved is a 500, logged, and the outbox row is left alone.
	 *
	 * @return void
	 */
	public function testMarkingResolvedFailsWith500AndLogs(): void {
		$store = $this->store();
		$store->failingSchemas = ['conflictRecord'];
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: the conflict record could not be marked resolved',
			['exception' => 'write refused', 'id' => 'c-1']
		);

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'server_wins', userId: 'pieter');

		$this->assertSame(500, $outcome->status);
		$this->assertSame(['message' => 'Het conflict kon niet als opgelost worden opgeslagen.'], $outcome->body);
		$this->assertSame([], $store->patches);
		$this->assertSame([['conflictRecord', 'c-1']], $store->finds);
	}//end testMarkingResolvedFailsWith500AndLogs()

	/**
	 * When the office moved and the newest value cannot be stored, it is logged and still 409.
	 *
	 * @return void
	 */
	public function testStoringTheNewestOfficeValueFailsIsLoggedAndStill409(): void {
		$store = $this->store([], 'office again');
		$store->failingSchemas = ['conflictRecord'];
		$this->updateRight->method('allows')->willReturn(true);
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq: the newest office value could not be stored on the conflict record',
			['exception' => 'write refused', 'id' => 'c-1']
		);
		$this->logger->expects($this->never())->method('error');

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'client_wins', userId: 'pieter');

		$this->assertSame(409, $outcome->status);
		$this->assertSame(['message' => 'Op kantoor is de tekst intussen opnieuw gewijzigd. Kies opnieuw.'], $outcome->body);
		$this->assertSame([], $store->patches);
	}//end testStoringTheNewestOfficeValueFailsIsLoggedAndStill409()

	/**
	 * Conflict fields that are not a list mean nothing to write: only the record and the row change.
	 *
	 * @return void
	 */
	public function testClientWinsWithoutFieldsWritesNothingOntoTheTarget(): void {
		$store = $this->store(['conflictFields' => 'note']);
		$this->updateRight->expects($this->once())->method('allows')
			->with($store->objects['run']['run-1'], 'run')
			->willReturn(true);

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'client_wins', userId: 'pieter');

		$this->assertSame(200, $outcome->status);
		$this->assertSame(
			[
				['conflictRecord', 'c-1', ['resolution' => 'client_wins', 'resolvedBy' => 'pieter', 'resolvedAt' => self::RESOLVED_AT]],
				['syncQueue', 'q-1', ['status' => 'synced', 'lastError' => '']],
			],
			$store->patches
		);
	}//end testClientWinsWithoutFieldsWritesNothingOntoTheTarget()

	/**
	 * A record whose outbox reference is not a scalar touches no outbox row.
	 *
	 * @return void
	 */
	public function testANonScalarQueueRefSkipsTheOutbox(): void {
		$store = $this->store(['syncQueueRef' => ['q-1']]);
		$this->logger->expects($this->never())->method('info');

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'server_wins', userId: 'pieter');

		$this->assertSame(200, $outcome->status);
		$this->assertSame(['conflictRecord'], array_column($store->patches, 0));
		$this->assertSame([['conflictRecord', 'c-1']], $store->finds);
	}//end testANonScalarQueueRefSkipsTheOutbox()

	/**
	 * A find that returns no object counts as unreadable: 404.
	 *
	 * @return void
	 */
	public function testAFindReturningNoObjectIsNotFound(): void {
		$store = new ConflictEdgesObjectServiceDouble(['conflictRecord' => ['c-1' => null]]);

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'server_wins', userId: 'pieter');

		$this->assertSame(404, $outcome->status);
		$this->assertSame(['message' => 'Dit conflict bestaat niet.'], $outcome->body);
		$this->assertSame([], $store->patches);
	}//end testAFindReturningNoObjectIsNotFound()

	/**
	 * A record without serialisable data reads as empty: open, no outbox row.
	 *
	 * @return void
	 */
	public function testARecordWithoutJsonSerializeReadsAsEmpty(): void {
		$record = new stdClass();
		$record->resolution = 'server_wins';
		$record->syncQueueRef = 'q-1';
		$store = new ConflictEdgesObjectServiceDouble(['conflictRecord' => ['c-1' => $record]]);

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'server_wins', userId: 'pieter');

		$this->assertSame(200, $outcome->status);
		$this->assertSame(['conflictRecord'], array_column($store->patches, 0));
		$this->assertSame([['conflictRecord', 'c-1']], $store->finds);
	}//end testARecordWithoutJsonSerializeReadsAsEmpty()

	/**
	 * A record whose data is not an array reads as empty too.
	 *
	 * @return void
	 */
	public function testARecordWithNonArrayDataReadsAsEmpty(): void {
		$store = new ConflictEdgesObjectServiceDouble(['conflictRecord' => ['c-1' => new ConflictEdgesScalarObject()]]);

		$outcome = $this->service($store)->resolve(id: 'c-1', resolution: 'server_wins', userId: 'pieter');

		$this->assertSame(200, $outcome->status);
		$this->assertSame(
			['id' => 'c-1', 'resolution' => 'server_wins', 'resolvedBy' => 'pieter', 'resolvedAt' => self::RESOLVED_AT],
			$outcome->body
		);
		$this->assertSame(['conflictRecord'], array_column($store->patches, 0));
	}//end testARecordWithNonArrayDataReadsAsEmpty()
}//end class
