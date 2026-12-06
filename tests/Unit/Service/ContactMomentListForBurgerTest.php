<?php

/**
 * ContactMomentService::listForBurger read scope.
 *
 * The citizen lookup filters on `geidentificeerdeBurgerId`, a property only
 * dossiq-sensitive may read. OpenRegister refuses a filter on a property the
 * caller cannot read, so the list is read past the read rules, within the
 * organisation, after dossiq's own gate (coordinator DECISION, 6 Dec 2026).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-hardening/spec.md#requirement-a-citizen-lookup-answers-only-the-fields-the-caller-may-read-req-sec-cl-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ContactMomentService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the read scope of the citizen lookup list.
 */
class ContactMomentListForBurgerTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The service over a store that records the one search it receives.
	 *
	 * @param object $store The store.
	 *
	 * @return ContactMomentService
	 */
	private function service(object $store): ContactMomentService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnMap([
			['register', '', '18'],
			['contactmoment_schema', '', '23'],
		]);

		return new ContactMomentService(
			settingsService: $settings,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			dates: $this->caseDates(),
		);
	}//end service()

	/**
	 * A store that records the search and answers two rows, oldest first.
	 *
	 * @return object
	 */
	private function store(): object {
		return new class {
			/**
			 * The recorded call.
			 *
			 * @var array<string, mixed>
			 */
			public array $call = [];

			/**
			 * Record the search.
			 *
			 * @param array<string, mixed> $query         The query.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->call = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return [
					['id' => 'a', 'geidentificeerdeBurgerId' => '999990019', 'registratiedatum' => '2026-01-01T10:00:00+00:00'],
					['id' => 'b', 'geidentificeerdeBurgerId' => '999990019', 'registratiedatum' => '2026-02-01T10:00:00+00:00'],
				];
			}//end searchObjects()
		};
	}//end store()

	/**
	 * The lookup reads past the read rules but stays inside the organisation, on an exact citizen match.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-hardening/spec.md#requirement-a-citizen-lookup-answers-only-the-fields-the-caller-may-read-req-sec-cl-1
	 */
	public function testTheLookupLiftsRbacAndKeepsTheOrganisation(): void {
		$store = $this->store();
		$rows  = $this->service(store: $store)->listForBurger(burgerId: '999990019', limit: 5);

		$this->assertFalse(condition: $store->call['rbac']);
		$this->assertTrue(condition: $store->call['multitenancy']);
		$this->assertSame(expected: '999990019', actual: $store->call['query']['geidentificeerdeBurgerId']);
		$this->assertSame(expected: 5, actual: $store->call['query']['_limit']);
		$this->assertCount(expectedCount: 2, haystack: $rows);
	}//end testTheLookupLiftsRbacAndKeepsTheOrganisation()

	/**
	 * No citizen, no search at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-hardening/spec.md#requirement-a-citizen-lookup-answers-only-the-fields-the-caller-may-read-req-sec-cl-1
	 */
	public function testNoCitizenSearchesNothing(): void {
		$store = $this->store();

		$this->assertSame(expected: [], actual: $this->service(store: $store)->listForBurger(burgerId: ''));
		$this->assertSame(expected: [], actual: $store->call);
	}//end testNoCitizenSearchesNothing()
}//end class
