<?php

/**
 * Contract renewal and expiry stay declarative: the notification is schema metadata, and dossiq has no
 * contract transition, renewal or notification service and no per-app job for overdue contracts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossiq-procurement-contract-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scenarios of REQ-CLM-003 and REQ-CLM-006 that the register and a scan of lib/ can prove.
 */
class ContractLifecycleDeclarativeScenariosTest extends TestCase {

	/**
	 * The contract notifications declared on the schema.
	 *
	 * @return array<string, array<string, mixed>> The notifications by name.
	 */
	private static function contractNotifications(): array {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/77-supplier-notices.json';
		$register = json_decode((string)file_get_contents($path), true);

		return $register['components']['schemas']['supplierContract']['x-openregister-notifications'];
	}//end contractNotifications()

	/**
	 * The paths of every PHP file under lib/, relative to lib/.
	 *
	 * @return list<string> The paths.
	 */
	private static function libFiles(): array {
		$root  = dirname(__DIR__, 3) . '/lib';
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[] = substr($file->getPathname(), (strlen($root) + 1));
			}
		}

		return $files;
	}//end libFiles()

	/**
	 * Scenario: A renewal-window-missed notification fires once (the schedule is the engine's, declared on the schema).
	 *
	 * @return void
	 */
	public function testTheExpiryNotificationIsDeclaredOnTheSchemaAsAScheduledTrigger(): void {
		$notification = self::contractNotifications()['contractExpiring'];

		$this->assertTrue($notification['enabled']);
		$this->assertSame('scheduled', $notification['trigger']['type']);
		$this->assertSame(86400, $notification['trigger']['intervalSec']);
		$this->assertSame('withinNext', $notification['trigger']['filter']['endDate']['operator']);
		$this->assertSame('P90D', $notification['trigger']['filter']['endDate']['value']);
	}//end testTheExpiryNotificationIsDeclaredOnTheSchemaAsAScheduledTrigger()

	/**
	 * Scenario: A renewal-window-missed notification fires once (both locales and the supplier as recipient).
	 *
	 * @return void
	 */
	public function testTheExpiryNotificationSpeaksDutchAndEnglishAndReachesTheSupplier(): void {
		$notification = self::contractNotifications()['contractExpiring'];

		$this->assertSame('nl', $notification['defaultLocale']);
		foreach (['subject', 'message'] as $part) {
			$this->assertNotSame('', trim((string)$notification[$part]['nl']), $part . ' has no Dutch text');
			$this->assertNotSame('', trim((string)$notification[$part]['en']), $part . ' has no English text');
		}

		$this->assertSame('supplierRef.contactEmail', $notification['recipients'][0]['field']);
	}//end testTheExpiryNotificationSpeaksDutchAndEnglishAndReachesTheSupplier()

	/**
	 * Scenario: An expired tacit contract is auto-renewed only if policy allows (no per-app transition code).
	 *
	 * @return void
	 */
	public function testNoServiceOrJobDrivesContractTransitionsRenewalOrNotification(): void {
		foreach (self::libFiles() as $path) {
			$this->assertDoesNotMatchRegularExpression(
				'/ContractRenewal|ContractTransition|ContractNotification|OverdueContracts|ExpiredContracts/i',
				$path,
				$path . ' drives a contract transition, renewal or notification'
			);
		}
	}//end testNoServiceOrJobDrivesContractTransitionsRenewalOrNotification()
}//end class
