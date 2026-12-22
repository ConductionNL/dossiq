<?php

/**
 * A package's version record, and stamping a row as this instance stores it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Starter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Starter;

use OCA\Dossiq\Service\Starter\InstalledSetVersions;
use OCA\Dossiq\Service\Starter\ShippedConfigurationService;
use OCA\Dossiq\Service\Starter\ShippedFingerprint;
use OCA\Dossiq\Service\Starter\ShippedLedgerTargets;
use OCA\Dossiq\Service\Starter\ShippedRowShape;
use OCA\Dossiq\Service\Starter\ShippedSets;
use OCA\Dossiq\Service\Starter\StarterStore;
use OCA\Dossiq\Service\Support\JsonEncodedStringProperties;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\StarterStoreHarness;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Tests for the package record, the installed version and the stored-row stamp.
 */
#[CoversClass(ShippedConfigurationService::class)]
#[CoversClass(InstalledSetVersions::class)]
#[UsesClass(ShippedFingerprint::class)]
#[UsesClass(ShippedLedgerTargets::class)]
#[UsesClass(ShippedRowShape::class)]
#[UsesClass(ShippedSets::class)]
#[UsesClass(StarterStore::class)]
#[UsesClass(JsonEncodedStringProperties::class)]
#[UsesClass(TranslatedText::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class ShippedPackageRecordTest extends TestCase {

	/**
	 * The ledger's schema slug, as the harness derives it from the config key.
	 */
	private const LEDGER_SCHEMA = 'shippedOrigin';

	/**
	 * The store and its rows.
	 *
	 * @var StarterStoreHarness
	 */
	private StarterStoreHarness $harness;

	/**
	 * The service under test.
	 *
	 * @var ShippedConfigurationService
	 */
	private ShippedConfigurationService $shipped;

	/**
	 * Build the service over a real in-memory store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->harness = new StarterStoreHarness(test: $this);
		$this->shipped = new ShippedConfigurationService(
			$this->harness->store,
			new ShippedSets(),
			new ShippedFingerprint(),
			new NullLogger(),
		);
	}//end setUp()

	/**
	 * A recorded package reads as current at the same version and digest.
	 *
	 * @return void
	 */
	public function testARecordedPackageIsCurrentAtItsVersionAndDigest(): void {
		self::assertTrue(condition: $this->shipped->recordPackage(set: 'pkg-woo', version: '1.2.0', digest: 'abc'));

		self::assertTrue(condition: $this->shipped->isPackageCurrent(set: 'pkg-woo', version: '1.2.0', digest: 'abc'));
		self::assertSame(expected: '1.2.0', actual: $this->shipped->installedVersion(set: 'pkg-woo'));
	}//end testARecordedPackageIsCurrentAtItsVersionAndDigest()

	/**
	 * The same version with other files is not current, so it installs again.
	 *
	 * @return void
	 */
	public function testOtherFilesAtTheSameVersionAreNotCurrent(): void {
		$this->shipped->recordPackage(set: 'pkg-woo', version: '1.2.0', digest: 'abc');

		self::assertFalse(condition: $this->shipped->isPackageCurrent(set: 'pkg-woo', version: '1.2.0', digest: 'def'));
	}//end testOtherFilesAtTheSameVersionAreNotCurrent()

	/**
	 * Another version, or a package never recorded, is not current.
	 *
	 * @return void
	 */
	public function testAnotherVersionOrAnUnknownPackageIsNotCurrent(): void {
		$this->shipped->recordPackage(set: 'pkg-woo', version: '1.2.0', digest: 'abc');

		self::assertFalse(condition: $this->shipped->isPackageCurrent(set: 'pkg-woo', version: '1.3.0', digest: 'abc'));
		self::assertFalse(condition: $this->shipped->isPackageCurrent(set: 'pkg-other', version: '1.2.0', digest: 'abc'));
	}//end testAnotherVersionOrAnUnknownPackageIsNotCurrent()

	/**
	 * Recording a package twice keeps one ledger row and moves its version.
	 *
	 * @return void
	 */
	public function testRecordingAgainUpdatesTheOneRecordInPlace(): void {
		$this->shipped->recordPackage(set: 'pkg-woo', version: '1.2.0', digest: 'abc');
		$this->shipped->recordPackage(set: 'pkg-woo', version: '1.3.0', digest: 'xyz');

		$rows = array_values($this->harness->register->all(schema: self::LEDGER_SCHEMA));

		self::assertCount(expectedCount: 1, haystack: $rows);
		self::assertSame(expected: '1.3.0', actual: $rows[0]['setVersion']);
		self::assertSame(expected: 'pkg-woo', actual: $rows[0]['targetObject']);
		self::assertTrue(condition: $this->shipped->isPackageCurrent(set: 'pkg-woo', version: '1.3.0', digest: 'xyz'));
	}//end testRecordingAgainUpdatesTheOneRecordInPlace()

	/**
	 * The installed version is the highest recorded for the set, compared as a version.
	 *
	 * @return void
	 */
	public function testTheInstalledVersionIsTheHighestOfTheSet(): void {
		foreach (['1.9.0' => 'a', '1.10.0' => 'b', '1.2.0' => 'c'] as $version => $object) {
			$this->shipped->stamp(
				row: [
					'set' => 'pkg-woo',
					'targetSchema' => 'caseType',
					'targetObject' => $object,
					'object' => ['id' => $object],
					'version' => $version,
				]
			);
		}

		$this->shipped->stamp(row: ['set' => 'pkg-other', 'targetSchema' => 'caseType', 'targetObject' => 'z', 'object' => ['id' => 'z'], 'version' => '9.0.0']);

		self::assertSame(expected: '1.10.0', actual: $this->shipped->installedVersion(set: 'pkg-woo'));
		self::assertSame(expected: '', actual: $this->shipped->installedVersion(set: 'pkg-never'));
	}//end testTheInstalledVersionIsTheHighestOfTheSet()

	/**
	 * A set's installed version is read from the ledger once per request: a
	 * row that appears behind the service's back is not seen, a ledger write
	 * through the service is.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testTheInstalledVersionIsReadOnceAndAWriteReadsAgain(): void {
		$this->shipped->recordPackage(set: 'pkg-woo', version: '1.2.0', digest: 'abc');
		self::assertSame(expected: '1.2.0', actual: $this->shipped->installedVersion(set: 'pkg-woo'));

		$this->harness->seed(
			schema: self::LEDGER_SCHEMA,
			uuid: 'behind-the-back',
			row: ['set' => 'pkg-woo', 'setVersion' => '9.0.0', 'targetSchema' => 'caseType', 'targetObject' => 'q'],
		);
		self::assertSame(expected: '1.2.0', actual: $this->shipped->installedVersion(set: 'pkg-woo'));

		$this->shipped->recordPackage(set: 'pkg-woo', version: '1.3.0', digest: 'xyz');
		self::assertSame(expected: '9.0.0', actual: $this->shipped->installedVersion(set: 'pkg-woo'));
	}//end testTheInstalledVersionIsReadOnceAndAWriteReadsAgain()

	/**
	 * The first ask reads the whole ledger once and answers every set from it,
	 * a set with no row included; a write reads it again.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testOneLedgerReadAnswersEverySet(): void {
		$register = new CountingRegister();
		[$harness, $shipped] = $this->over(register: $register);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w1', row: ['set' => 'pkg-woo', 'setVersion' => '1.9.0']);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w2', row: ['set' => 'pkg-woo', 'setVersion' => '1.10.0']);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'v1', row: ['set' => 'pkg-vth', 'setVersion' => '2.0.0']);

		self::assertSame(expected: '1.10.0', actual: $shipped->installedVersion(set: 'pkg-woo'));
		self::assertSame(expected: '2.0.0', actual: $shipped->installedVersion(set: 'pkg-vth'));
		self::assertSame(expected: '', actual: $shipped->installedVersion(set: 'pkg-never'));
		self::assertSame(expected: [['_limit' => 5000]], actual: $register->searches[self::LEDGER_SCHEMA]);

		$shipped->recordPackage(set: 'pkg-never', version: '0.1.0', digest: 'abc');
		self::assertSame(expected: '0.1.0', actual: $shipped->installedVersion(set: 'pkg-never'));
	}//end testOneLedgerReadAnswersEverySet()

	/**
	 * A whole-ledger read that fills its page may be cut short: each set then
	 * reads its own rows, and gets the same answer.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testAFullLedgerPageFallsBackToOneReadPerSet(): void {
		$register = new CountingRegister();
		$register->pages = true;
		[$harness, $shipped] = $this->over(register: $register);
		for ($i = 0; $i < 5000; $i++) {
			$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'v'.$i, row: ['set' => 'pkg-vth', 'setVersion' => '1.0.0']);
		}

		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w1', row: ['set' => 'pkg-woo', 'setVersion' => '3.1.0']);

		self::assertSame(expected: '3.1.0', actual: $shipped->installedVersion(set: 'pkg-woo'));
		self::assertSame(expected: '1.0.0', actual: $shipped->installedVersion(set: 'pkg-vth'));
		self::assertSame(
			expected: [['_limit' => 5000], ['set' => 'pkg-woo', '_limit' => 500], ['set' => 'pkg-vth', '_limit' => 500]],
			actual: $register->searches[self::LEDGER_SCHEMA]
		);
	}//end testAFullLedgerPageFallsBackToOneReadPerSet()

	/**
	 * A harness and a service over this register.
	 *
	 * @param InMemoryRegister $register The register.
	 *
	 * @return array{0: StarterStoreHarness, 1: ShippedConfigurationService}
	 */
	private function over(InMemoryRegister $register): array {
		$harness = new StarterStoreHarness(test: $this, register: $register);
		$shipped = new ShippedConfigurationService(
			store: $harness->store,
			sets: new ShippedSets(),
			fingerprint: new ShippedFingerprint(),
			logger: new NullLogger(),
		);

		return [$harness, $shipped];
	}//end over()

	/**
	 * A complete read is kept for the next request of the same reader, which
	 * answers without reading the ledger.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testAKeptReadAnswersTheNextRequest(): void {
		$register = new CountingRegister();
		$cache = new ArrayCache();
		$harness = new StarterStoreHarness(test: $this, register: $register);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w1', row: ['set' => 'pkg-woo', 'setVersion' => '1.2.0']);

		self::assertSame(expected: '1.2.0', actual: $this->request(harness: $harness, cache: $cache, uid: 'alice')->installedVersion(set: 'pkg-woo'));
		$next = $this->request(harness: $harness, cache: $cache, uid: 'alice');
		self::assertSame(expected: '1.2.0', actual: $next->installedVersion(set: 'pkg-woo'));
		self::assertSame(expected: '', actual: $next->installedVersion(set: 'pkg-never'));
		self::assertSame(expected: [['_limit' => 5000]], actual: $register->searches[self::LEDGER_SCHEMA]);
	}//end testAKeptReadAnswersTheNextRequest()

	/**
	 * A ledger write in one request makes the next request read the ledger
	 * again, and see the new version.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testAWriteIsSeenByTheNextRequest(): void {
		$cache = new ArrayCache();
		$harness = new StarterStoreHarness(test: $this);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w1', row: ['set' => 'pkg-woo', 'setVersion' => '1.2.0']);
		self::assertSame(expected: '1.2.0', actual: $this->request(harness: $harness, cache: $cache, uid: 'alice')->installedVersion(set: 'pkg-woo'));

		$this->request(harness: $harness, cache: $cache, uid: 'admin')->recordPackage(set: 'pkg-woo', version: '1.3.0', digest: 'xyz');

		self::assertSame(expected: '1.3.0', actual: $this->request(harness: $harness, cache: $cache, uid: 'alice')->installedVersion(set: 'pkg-woo'));
	}//end testAWriteIsSeenByTheNextRequest()

	/**
	 * The ledger is read with the reader's rights, so another reader reads it
	 * itself rather than taking a kept read.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testAnotherReaderReadsTheLedgerItself(): void {
		$register = new CountingRegister();
		$cache = new ArrayCache();
		$harness = new StarterStoreHarness(test: $this, register: $register);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w1', row: ['set' => 'pkg-woo', 'setVersion' => '1.2.0']);

		$this->request(harness: $harness, cache: $cache, uid: 'alice')->installedVersion(set: 'pkg-woo');
		$this->request(harness: $harness, cache: $cache, uid: 'bob')->installedVersion(set: 'pkg-woo');

		self::assertCount(expectedCount: 2, haystack: $register->searches[self::LEDGER_SCHEMA]);
	}//end testAnotherReaderReadsTheLedgerItself()

	/**
	 * A whole-ledger read during which another request writes the ledger is
	 * not kept: the next request reads the ledger again.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 *
	 * @return void
	 */
	public function testAReadDuringAWriteIsNotKept(): void {
		$register = new InterruptedRegister();
		$cache = new ArrayCache();
		$harness = new StarterStoreHarness(test: $this, register: $register);
		$harness->seed(schema: self::LEDGER_SCHEMA, uuid: 'w1', row: ['set' => 'pkg-woo', 'setVersion' => '1.2.0']);
		$writer = $this->request(harness: $harness, cache: $cache, uid: 'admin');
		$register->during = static function () use ($writer): void {
			$writer->recordPackage(set: 'pkg-woo', version: '9.0.0', digest: 'xyz');
		};

		self::assertSame(expected: '1.2.0', actual: $this->request(harness: $harness, cache: $cache, uid: 'alice')->installedVersion(set: 'pkg-woo'));
		$register->during = null;

		self::assertSame(expected: '9.0.0', actual: $this->request(harness: $harness, cache: $cache, uid: 'alice')->installedVersion(set: 'pkg-woo'));
	}//end testAReadDuringAWriteIsNotKept()

	/**
	 * A service as one request builds it: over the harness, with the shared
	 * cache and the named reader.
	 *
	 * @param StarterStoreHarness $harness The store and its rows.
	 * @param ArrayCache          $cache   The cache every request shares.
	 * @param string              $uid     The reader.
	 *
	 * @return ShippedConfigurationService
	 */
	private function request(StarterStoreHarness $harness, ArrayCache $cache, string $uid): ShippedConfigurationService {
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ShippedConfigurationService(
			store: $harness->store,
			sets: new ShippedSets(installed: new InstalledSetVersions(cacheFactory: $factory, userSession: $session)),
			fingerprint: new ShippedFingerprint(),
			logger: new NullLogger(),
		);
	}//end request()

	/**
	 * The ledger is available when its schema is configured, and not otherwise.
	 *
	 * @return void
	 */
	public function testTheLedgerIsAvailableOnlyWhenConfigured(): void {
		self::assertTrue(condition: $this->shipped->ledgerAvailable());

		$unconfigured = new StarterStoreHarness(test: $this, unconfigured: [ShippedConfigurationService::LEDGER]);
		$shipped = new ShippedConfigurationService(
			$unconfigured->store,
			new ShippedSets(),
			new ShippedFingerprint(),
			new NullLogger(),
		);

		self::assertFalse(condition: $shipped->ledgerAvailable());
		self::assertFalse(condition: $shipped->recordPackage(set: 'pkg-woo', version: '1.0.0', digest: 'abc'));
	}//end testTheLedgerIsAvailableOnlyWhenConfigured()

	/**
	 * A stamp with no version is refused, logged, and writes nothing.
	 *
	 * @return void
	 */
	public function testAStampThatCannotNameItsSetIsRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq starter: refusing to stamp an object with no declared set',
			['set' => 'pkg-unknown', 'schema' => 'caseType', 'object' => 'ct-1']
		);
		$shipped = new ShippedConfigurationService(
			$this->harness->store,
			new ShippedSets(),
			new ShippedFingerprint(),
			$logger,
		);

		self::assertFalse(
			condition: $shipped->stamp(row: ['set' => 'pkg-unknown', 'targetSchema' => 'caseType', 'targetObject' => 'ct-1', 'object' => ['id' => 'ct-1'], 'version' => ''])
		);
		self::assertSame(expected: [], actual: $this->harness->register->all(schema: self::LEDGER_SCHEMA));
	}//end testAStampThatCannotNameItsSetIsRefused()

	/**
	 * With an objects key, the stamp hashes the row as stored and the shipped row separately.
	 *
	 * @return void
	 */
	public function testAStampWithAnObjectsKeyHashesTheStoredRow(): void {
		$stored = ['id' => 'ct-1', 'title' => 'Bezwaar', 'filledByStore' => 'yes'];
		$this->harness->seed(schema: 'caseType', uuid: 'ct-1', row: $stored);
		$shippedRow = ['id' => 'ct-1', 'title' => 'Bezwaar'];

		self::assertTrue(
			condition: $this->shipped->stamp(
				row: [
					'set' => 'pkg-woo',
					'targetSchema' => 'caseType',
					'targetObject' => 'ct-1',
					'object' => $shippedRow,
					'version' => '1.0.0',
					'objectsKey' => 'case_type_schema',
				]
			)
		);

		$row = array_values($this->harness->register->all(schema: self::LEDGER_SCHEMA))[0];
		$fingerprint = new ShippedFingerprint();

		self::assertSame(expected: $fingerprint->hashOf(object: $shippedRow), actual: $row['shippedFingerprint']);
		self::assertNotSame(expected: $row['shippedFingerprint'], actual: $row['fingerprint']);
		self::assertSame(
			expected: ShippedConfigurationService::STATE_SHIPPED,
			actual: $this->shipped->stateOf(targetSchema: 'caseType', targetObject: 'ct-1', object: $stored)['state']
		);
	}//end testAStampWithAnObjectsKeyHashesTheStoredRow()

	/**
	 * With an objects key but no stored row, the given object is stamped for both hashes.
	 *
	 * @return void
	 */
	public function testAStampWithAnObjectsKeyButNoStoredRowHashesTheGivenObject(): void {
		$object = ['id' => 'ct-9', 'title' => 'Melding'];

		$this->shipped->stamp(
			row: [
				'set' => 'pkg-woo',
				'targetSchema' => 'caseType',
				'targetObject' => 'ct-9',
				'object' => $object,
				'version' => '1.0.0',
				'objectsKey' => 'case_type_schema',
			]
		);

		$row = array_values($this->harness->register->all(schema: self::LEDGER_SCHEMA))[0];

		self::assertSame(expected: $row['fingerprint'], actual: $row['shippedFingerprint']);
		self::assertSame(expected: (new ShippedFingerprint())->hashOf(object: $object), actual: $row['fingerprint']);
	}//end testAStampWithAnObjectsKeyButNoStoredRowHashesTheGivenObject()

	/**
	 * An object without an id was never shipped: it reads as local without a ledger lookup.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAnIdReadsAsLocal(): void {
		$this->shipped->stamp(row: ['set' => 'pkg-woo', 'targetSchema' => 'caseType', 'targetObject' => 'ct-1', 'object' => ['title' => 'Woo']]);

		self::assertSame(
			expected: ['state' => ShippedConfigurationService::STATE_LOCAL, 'set' => '', 'setVersion' => ''],
			actual: $this->shipped->stateOf(targetSchema: 'caseType', targetObject: '', object: ['title' => 'Woo'])
		);
	}//end testAnObjectWithoutAnIdReadsAsLocal()

	/**
	 * With no ledger schema configured the overview cannot be read, and says so with null.
	 *
	 * @return void
	 */
	public function testAnUnreachableLedgerGivesNoOverview(): void {
		$blind = new StarterStoreHarness(test: $this, unconfigured: [ShippedConfigurationService::LEDGER]);
		$shipped = new ShippedConfigurationService(
			store: $blind->store,
			sets: new ShippedSets(),
			fingerprint: new ShippedFingerprint(),
			logger: new NullLogger(),
		);

		self::assertNull(actual: $shipped->overview(targetSchema: 'caseType', objectsKey: 'case_type_schema'));
	}//end testAnUnreachableLedgerGivesNoOverview()
}//end class

/**
 * The in-memory register, remembering the filters of every search per schema.
 */
class CountingRegister extends InMemoryRegister {

	/**
	 * The filters of every search, by schema slug.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	public array $searches = [];

	/**
	 * @param string               $register      Ignored.
	 * @param string               $schema        The schema slug.
	 * @param array<string, mixed> $filters       Equality filters.
	 * @param bool                 $_rbac         Passed on.
	 * @param bool                 $_multitenancy Passed on.
	 *
	 * @return array<int, array<string, mixed>> The matching rows.
	 */
	public function searchObjectsBySlug(
		string $register,
		string $schema,
		array $filters = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array {
		$this->searches[$schema][] = $filters;
		return parent::searchObjectsBySlug(register: $register, schema: $schema, filters: $filters, _rbac: $_rbac, _multitenancy: $_multitenancy);
	}//end searchObjectsBySlug()
}//end class

/**
 * The in-memory register, running a callback after a whole-ledger read has
 * collected its rows and before it answers: another request writing meanwhile.
 */
class InterruptedRegister extends InMemoryRegister {

	/**
	 * What runs during a whole-ledger read, or null.
	 *
	 * @var (callable(): void)|null
	 */
	public $during = null;

	/**
	 * @param string               $register      Ignored.
	 * @param string               $schema        The schema slug.
	 * @param array<string, mixed> $filters       Equality filters.
	 * @param bool                 $_rbac         Passed on.
	 * @param bool                 $_multitenancy Passed on.
	 *
	 * @return array<int, array<string, mixed>> The matching rows, as they were before the callback ran.
	 */
	public function searchObjectsBySlug(
		string $register,
		string $schema,
		array $filters = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array {
		$rows = parent::searchObjectsBySlug(register: $register, schema: $schema, filters: $filters, _rbac: $_rbac, _multitenancy: $_multitenancy);
		$during = $this->during;
		if ($during !== null && ($filters['_limit'] ?? null) === InstalledSetVersions::READ_LIMIT) {
			$this->during = null;
			$during();
		}

		return $rows;
	}//end searchObjectsBySlug()
}//end class

/**
 * A distributed cache in memory, shared by the requests of one test.
 */
class ArrayCache implements ICache {

	/**
	 * The kept values.
	 *
	 * @var array<string, mixed>
	 */
	private array $values = [];

	/**
	 * @param string $key The key.
	 *
	 * @return mixed The value, or null.
	 */
	public function get($key) {
		return ($this->values[$key] ?? null);
	}//end get()

	/**
	 * @param string $key   The key.
	 * @param mixed  $value The value.
	 * @param int    $ttl   Ignored.
	 *
	 * @return bool
	 */
	public function set($key, $value, $ttl = 0) {
		$this->values[$key] = $value;
		return true;
	}//end set()

	/**
	 * @param string $key The key.
	 *
	 * @return bool
	 */
	public function hasKey($key) {
		return array_key_exists($key, $this->values);
	}//end hasKey()

	/**
	 * @param string $key The key.
	 *
	 * @return bool
	 */
	public function remove($key) {
		unset($this->values[$key]);
		return true;
	}//end remove()

	/**
	 * @param string $prefix The prefix.
	 *
	 * @return bool
	 */
	public function clear($prefix = '') {
		$this->values = [];
		return true;
	}//end clear()

	/**
	 * @return bool
	 */
	public static function isAvailable(): bool {
		return true;
	}//end isAvailable()
}//end class
