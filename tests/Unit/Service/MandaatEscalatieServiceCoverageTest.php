<?php

/**
 * Unit tests for MandaatEscalatieService's refusals and failure paths.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\MandaatEscalatieService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the unconfigured store, failing searches/finds/saves, the refusals of approve and reject,
 * and the holder ranking past primair.
 *
 * @covers \OCA\Dossiq\Service\MandaatEscalatieService
 * @uses \OCA\Dossiq\Service\Support\ConfiguredSchemaWriter
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 */
class MandaatEscalatieServiceCoverageTest extends TestCase {

	/**
	 * A store whose searches/finds of the named schemas fail.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * Warnings logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * Build the store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class extends FakeTermijnStore {
			/**
			 * Schemas whose search throws.
			 *
			 * @var array<int, string>
			 */
			public array $failSearch = [];

			/**
			 * Whether find throws a non-DoesNotExist error.
			 *
			 * @var bool
			 */
			public bool $failFind = false;

			public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				if (in_array($schemaSlug, $this->failSearch, true) === true) {
					throw new RuntimeException('search down');
				}

				return parent::searchObjectsBySlug($registerSlug, $schemaSlug, $filters, $_rbac, $_multitenancy);
			}

			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): FakeStoredObject {
				if ($this->failFind === true) {
					throw new RuntimeException('find down');
				}

				return parent::find($id, $options, $_rbac, $_multitenancy);
			}
		};
	}//end setUp()

	/**
	 * The service over the store, with the given config (defaults: all configured).
	 *
	 * @param array<string, string> $config Config overrides.
	 * @param bool                  $hasObjectService Whether the settings yield an object service.
	 *
	 * @return MandaatEscalatieService
	 */
	private function service(array $config = [], bool $hasObjectService = true): MandaatEscalatieService {
		$config += [
			'register' => 'dossiq',
			'mandaat_schema' => 'mandate',
			'medewerker_rol_toewijzing_schema' => 'assignment',
			'mandaat_escalatie_schema' => 'escalation',
		];
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($hasObjectService === true ? $this->objects : null);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => $config[$key] ?? '');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return new MandaatEscalatieService($settings, $logger);
	}//end service()

	/**
	 * A failing mandate search yields no path, and is no dead end to log.
	 *
	 * @return void
	 */
	public function testAFailingMandateSearchYieldsNoPath(): void {
		$this->objects->seed('mandate', ['id' => 'm1', 'mandateeRole' => 'r1', 'status' => 'active']);
		$this->objects->seed('assignment', ['userId' => 'carol', 'roleId' => 'r1']);
		$this->objects->failSearch = ['mandate'];

		self::assertSame(['mandaatId' => '', 'userId' => ''], $this->service()->resolveEscalatiePath('any'));
		self::assertSame([], $this->warnings);
	}//end testAFailingMandateSearchYieldsNoPath()

	/**
	 * A failing assignment search leaves the role without holders: the path is unresolved.
	 *
	 * @return void
	 */
	public function testAFailingAssignmentSearchLeavesNoHolder(): void {
		$this->objects->seed('mandate', ['id' => 'm1', 'mandateeRole' => 'r1', 'status' => 'active']);
		$this->objects->seed('assignment', ['userId' => 'carol', 'roleId' => 'r1']);
		$this->objects->failSearch = ['assignment'];

		self::assertSame(['mandaatId' => '', 'userId' => ''], $this->service()->resolveEscalatiePath('any', 'non_competent'));
		self::assertSame([['Mandaat escalation path unresolved', ['decisionType' => 'any', 'reason' => 'non_competent']]], $this->warnings);
	}//end testAFailingAssignmentSearchLeavesNoHolder()

	/**
	 * An observer holder is chosen before a tijdelijk one, and either before an unknown allocation.
	 *
	 * @return void
	 */
	public function testObserverRanksBeforeTijdelijk(): void {
		$this->objects->seed('mandate', ['id' => 'm1', 'mandateeRole' => 'r1', 'status' => 'active']);
		$this->objects->seed('assignment', ['userId' => 'xavier', 'roleId' => 'r1', 'allocationType' => 'other']);
		$this->objects->seed('assignment', ['userId' => 'tim', 'roleId' => 'r1', 'allocationType' => 'tijdelijk']);
		$this->objects->seed('assignment', ['userId' => 'olga', 'roleId' => 'r1', 'allocationType' => 'observer']);

		self::assertSame(['mandaatId' => 'm1', 'userId' => 'olga'], $this->service()->resolveEscalatiePath('any'));

		$this->objects->store['assignment'] = [];
		$this->objects->seed('assignment', ['userId' => 'xavier', 'roleId' => 'r1', 'allocationType' => 'other']);
		$this->objects->seed('assignment', ['userId' => 'tim', 'roleId' => 'r1', 'allocationType' => 'tijdelijk']);

		self::assertSame(['mandaatId' => 'm1', 'userId' => 'tim'], $this->service()->resolveEscalatiePath('any'));
	}//end testObserverRanksBeforeTijdelijk()

	/**
	 * Without an escalation store, approve and reject find nothing and reroute moves nothing.
	 *
	 * @return void
	 */
	public function testWithoutAStoreNothingIsFoundOrRerouted(): void {
		$this->objects->seed('escalation', ['id' => 'e1', 'status' => 'open', 'targetUserId' => 'carol']);

		self::assertSame(0, $this->service(config: ['mandaat_escalatie_schema' => ''])->autoRerouteOnPersonnelChange('carol', 'dave'));
		self::assertSame(0, $this->service(hasObjectService: false)->autoRerouteOnPersonnelChange('carol', 'dave'));
		self::assertSame(0, $this->service(config: ['register' => ''])->autoRerouteOnPersonnelChange('carol', 'dave'));
		self::assertSame('carol', $this->objects->store['escalation']['e1']['targetUserId']);

		try {
			$this->service(config: ['mandaat_escalatie_schema' => ''])->approveEscalatie('e1', 'carol');
			self::fail('approve without a store must refuse');
		} catch (RuntimeException $e) {
			self::assertSame('Escalation not found: e1', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Escalation not found: e1');
		$this->service(config: ['mandaat_escalatie_schema' => ''])->rejectEscalatie('e1', 'why');
	}//end testWithoutAStoreNothingIsFoundOrRerouted()

	/**
	 * A failing find reads as not found.
	 *
	 * @return void
	 */
	public function testAFailingFindReadsAsNotFound(): void {
		$this->objects->seed('escalation', ['id' => 'e1', 'status' => 'open', 'targetUserId' => 'carol']);
		$this->objects->failFind = true;

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Escalation not found: e1');
		$this->service()->approveEscalatie('e1', 'carol');
	}//end testAFailingFindReadsAsNotFound()

	/**
	 * A closed escalation cannot be approved by its holder, nor rejected.
	 *
	 * @return void
	 */
	public function testAClosedEscalationIsNotDecidedAgain(): void {
		$this->objects->seed('escalation', ['id' => 'e1', 'status' => 'approved', 'targetUserId' => 'carol']);
		$service = $this->service();

		try {
			$service->approveEscalatie('e1', 'carol');
			self::fail('approve of a closed escalation must refuse');
		} catch (RuntimeException $e) {
			self::assertSame('Escalation not in open status', $e->getMessage());
		}

		try {
			$service->rejectEscalatie('e1', 'why');
			self::fail('reject of a closed escalation must refuse');
		} catch (RuntimeException $e) {
			self::assertSame('Escalation not in open status', $e->getMessage());
		}

		self::assertSame('approved', $this->objects->store['escalation']['e1']['status']);
		self::assertArrayNotHasKey('rejectedReason', $this->objects->store['escalation']['e1']);
	}//end testAClosedEscalationIsNotDecidedAgain()

	/**
	 * A failing search reroutes nothing.
	 *
	 * @return void
	 */
	public function testAFailingRerouteSearchMovesNothing(): void {
		$this->objects->seed('escalation', ['id' => 'e1', 'status' => 'open', 'targetUserId' => 'carol']);
		$this->objects->failSearch = ['escalation'];

		self::assertSame(0, $this->service()->autoRerouteOnPersonnelChange('carol', 'dave'));
		self::assertSame('carol', $this->objects->store['escalation']['e1']['targetUserId']);
	}//end testAFailingRerouteSearchMovesNothing()

	/**
	 * A row whose save fails is logged and not counted; the others still move.
	 *
	 * @return void
	 */
	public function testAFailedRerouteSaveIsLoggedAndNotCounted(): void {
		$this->objects->seed('escalation', ['id' => 'e1', 'status' => 'open', 'targetUserId' => 'carol']);
		$this->objects->seed('escalation', ['id' => 'e2', 'status' => 'open', 'targetUserId' => 'carol']);
		$this->objects->seed('escalation', ['id' => 'e3', 'status' => 'closed', 'targetUserId' => 'carol']);
		$this->objects->onSave = static function (string $schema, array $object): void {
			if ($object['id'] === 'e1') {
				throw new RuntimeException('disk full');
			}
		};

		self::assertSame(1, $this->service()->autoRerouteOnPersonnelChange('carol', 'dave'));
		self::assertSame('carol', $this->objects->store['escalation']['e1']['targetUserId']);
		self::assertSame('dave', $this->objects->store['escalation']['e2']['targetUserId']);
		self::assertSame('carol', $this->objects->store['escalation']['e3']['targetUserId']);
		self::assertSame([['Mandaat reroute failed', ['id' => 'e1', 'error' => 'disk full']]], $this->warnings);
	}//end testAFailedRerouteSaveIsLoggedAndNotCounted()
	/**
	 * A failed escalation save is logged as an error and the unsaved row is returned.
	 *
	 * @return void
	 */
	public function testAFailedCreateIsLoggedAndTheRowReturned(): void {
		$this->objects->onSave = static function (): void {
			throw new RuntimeException('disk full');
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'mandaat_escalatie_schema' => 'escalation'][$key] ?? '');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Mandaat persist failed', ['key' => 'mandaat_escalatie_schema', 'error' => 'disk full']);

		$row = (new MandaatEscalatieService($settings, $logger))->createEscalatie('Z/1', 'any', 'alice', 'non_competent');

		self::assertSame('open', $row['status']);
		self::assertSame('Z/1', $row['caseId']);
		self::assertArrayNotHasKey('id', $row);
		self::assertArrayNotHasKey('escalation', $this->objects->store);
	}//end testAFailedCreateIsLoggedAndTheRowReturned()
}//end class
