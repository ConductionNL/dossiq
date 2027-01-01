<?php

/**
 * A waived hearing reaches the objection proceeding the skip-hearing guard reads.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use DateTimeImmutable;
use OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard;
use OCA\Dossiq\Service\Session\CaseSessionMarks;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Service\Session\CaseSessionMarks::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\GuardVerdict::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class CaseSessionWaiverMarkTest extends TestCase {

	/**
	 * A store holding objection proceedings, which keeps what it is asked to patch.
	 *
	 * @param array<int, array<string, mixed>> $proceedings The proceedings the search returns.
	 * @param bool                             $refuses      Whether every patch throws.
	 *
	 * @return object The fake.
	 */
	private function store(array $proceedings, bool $refuses = false): object {
		return new class($proceedings, $refuses) {
			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * @var array<int, array{schema: string, id: string, data: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * @param array<int, array<string, mixed>> $proceedings The proceedings the search returns.
			 * @param bool                             $refuses     Whether every patch throws.
			 */
			public function __construct(private array $proceedings, private bool $refuses) {
			}

			/**
			 * @param array<string, mixed> $query The search query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return $this->proceedings;
			}

			/**
			 * @param ObjectPatch $patch         The patch.
			 * @param bool        $_rbac         Ignored.
			 * @param bool        $_multitenancy Ignored.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws RuntimeException When told to refuse.
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->refuses === true) {
					throw new RuntimeException('store refused');
				}

				$this->patches[] = ['schema' => (string)$patch->target->schema, 'id' => $patch->objectId, 'data' => $patch->data];

				return ['id' => $patch->objectId] + $patch->data;
			}
		};
	}//end store()

	/**
	 * The marks over a store, on register 23 and objection proceeding schema 9.
	 *
	 * @param object               $store  The fake store.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CaseSessionMarks
	 */
	private function marks(object $store, ?LoggerInterface $logger = null): CaseSessionMarks {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => '23', 'bezwaar_schema' => '9'][$key] ?? $default
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2027-01-01T10:00:00+00:00'));

		return new CaseSessionMarks($settings, $time, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end marks()

	/**
	 * A waiver marks the case's proceeding, and the skip-hearing guard then allows the skip.
	 *
	 * @return void
	 */
	public function testAWaiverThenTheGuardOnTheProceedingAllowsTheSkip(): void {
		$store = $this->store(proceedings: [['id' => 'proc-1', 'case' => 'case-1', 'hearingWaived' => false]]);
		$guard = new HoorzittingAfzienGuard();
		$before = ['id' => 'proc-1', 'hearingWaived' => false];

		$this->assertFalse(condition: $guard->check($before, 'hoorzitting_overslaan', 'u')->isAllowed());
		$this->assertTrue(condition: $this->marks(store: $store)->hearingWaived(caseId: ' case-1 ', reason: 'Not wanted'));

		$this->assertSame(expected: [['case' => 'case-1', '@self' => ['register' => 23, 'schema' => 9]]], actual: $store->queries);
		$this->assertCount(expectedCount: 1, haystack: $store->patches);
		$patch = $store->patches[0];
		$this->assertSame(expected: ['schema' => '9', 'id' => 'proc-1', 'data' => ['hearingWaived' => true, 'waiverReason' => 'Not wanted']], actual: $patch);
		$this->assertTrue(condition: $guard->check(array_merge($before, $patch['data']), 'hoorzitting_overslaan', 'u')->isAllowed());
	}//end testAWaiverThenTheGuardOnTheProceedingAllowsTheSkip()

	/**
	 * A case without a proceeding has nothing to mark, and nothing is written.
	 *
	 * @return void
	 */
	public function testACaseWithoutAProceedingIsNotMarked(): void {
		$store = $this->store(proceedings: []);

		$this->assertFalse(condition: $this->marks(store: $store)->hearingWaived(caseId: 'case-1', reason: 'x'));
		$this->assertSame(expected: [], actual: $store->patches);
		$this->assertFalse(condition: $this->marks(store: $store)->hearingWaived(caseId: '  ', reason: 'x'));
	}//end testACaseWithoutAProceedingIsNotMarked()

	/**
	 * A refused write is logged and answered false; the waiver itself stays saved.
	 *
	 * @return void
	 */
	public function testARefusedMarkIsLoggedNotThrown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$store = $this->store(proceedings: [['id' => 'proc-1']], refuses: true);

		$this->assertFalse(condition: $this->marks(store: $store, logger: $logger)->hearingWaived(caseId: 'case-1', reason: 'x'));
	}//end testARefusedMarkIsLoggedNotThrown()
}//end class
