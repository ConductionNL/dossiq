<?php

/**
 * The edges of the role handover: an unconfigured register, a schema without a slug, a save that fails.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Mandate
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
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\EscalationHandover;
use OCA\Dossiq\Service\Mandate\RegisterReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Nothing moves without a register, and a failed save is logged and not counted.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
#[CoversClass(\OCA\Dossiq\Service\Mandate\EscalationHandover::class)]
#[CoversClass(\OCA\Dossiq\Service\Mandate\RegisterReader::class)]
#[CoversClass(\OCA\Dossiq\Service\Mandate\RoleSeat::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class EscalationHandoverEdgesTest extends TestCase {

	/**
	 * Settings over a store, with the given schema slugs.
	 *
	 * @param object|null           $store   The object service, or none.
	 * @param array<string, string> $schemas Config key to slug.
	 *
	 * @return SettingsService
	 */
	private function settings(?object $store, array $schemas): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq'] + $schemas)[$key] ?? ''
		);

		return $settings;
	}//end settings()

	/**
	 * A store holding one stale escalation of rol-manager, now held by frank.
	 *
	 * @return FakeTermijnStore
	 */
	private function storeWithOneStaleEscalation(): FakeTermijnStore {
		$store = new FakeTermijnStore();
		$store->seed('mandate', ['id' => 'm-high', 'mandateeRole' => 'rol-manager', 'status' => 'active']);
		$store->seed('medewerkerRolToewijzing', ['userId' => 'frank', 'roleId' => 'rol-manager', 'allocationType' => 'primair']);
		$store->seed('mandaatEscalatie', ['caseId' => 'Z/1', 'targetMandateId' => 'm-high', 'targetUserId' => 'carol', 'status' => 'open']);

		return $store;
	}//end storeWithOneStaleEscalation()

	/**
	 * Without an object service, or without an escalation schema, nothing is read or moved.
	 *
	 * @return void
	 */
	public function testWithoutARegisterNothingMoves(): void {
		$logger = $this->createMock(LoggerInterface::class);

		self::assertSame(0, (new EscalationHandover($this->settings(null, []), $logger))->rerouteForRole('rol-manager'));

		$store   = $this->storeWithOneStaleEscalation();
		$partial = $this->settings($store, ['mandaat_schema' => 'mandate', 'medewerker_rol_toewijzing_schema' => 'medewerkerRolToewijzing']);
		self::assertSame(0, (new EscalationHandover($partial, $logger))->rerouteForRole('rol-manager'));
		self::assertSame('carol', array_values($store->store['mandaatEscalatie'])[0]['targetUserId']);
	}//end testWithoutARegisterNothingMoves()

	/**
	 * A save that fails is logged with the escalation's id and not counted as moved.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsLoggedAndNotCounted(): void {
		$store         = $this->storeWithOneStaleEscalation();
		$store->onSave = static function (): void {
			throw new RuntimeException('the store refused the write');
		};
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context['error'] ?? ''];
			}
		);
		$settings = $this->settings(
			$store,
			['mandaat_schema' => 'mandate', 'medewerker_rol_toewijzing_schema' => 'medewerkerRolToewijzing', 'mandaat_escalatie_schema' => 'mandaatEscalatie']
		);

		self::assertSame(0, (new EscalationHandover($settings, $logger))->rerouteForRole('rol-manager'));
		self::assertCount(1, $warnings);
		self::assertSame('Mandaat reroute failed', $warnings[0][0]);
		self::assertStringContainsString('the store refused the write', $warnings[0][1]);
	}//end testAFailedSaveIsLoggedAndNotCounted()

	/**
	 * The reader answers no rows for a schema without a slug, and refuses to save one.
	 *
	 * @return void
	 */
	public function testTheReaderRefusesAnUnconfiguredSchema(): void {
		$store  = $this->storeWithOneStaleEscalation();
		$reader = new RegisterReader($this->settings($store, []), $store, 'dossiq');

		self::assertSame([], $reader->rows('mandaat_escalatie_schema', ['status' => 'open']));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No schema is configured for mandaat_escalatie_schema');
		$reader->save('mandaat_escalatie_schema', ['caseId' => 'Z/1']);
	}//end testTheReaderRefusesAnUnconfiguredSchema()
}//end class
