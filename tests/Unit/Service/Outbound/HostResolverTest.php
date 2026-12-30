<?php

/**
 * HostResolver Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Outbound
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Outbound;

use OCA\Dossiq\Service\Outbound\HostResolver;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../../Support/function-shadows.php';

/**
 * The real name lookup, on the two names that answer the same everywhere.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Outbound\HostResolver::class)]
class HostResolverTest extends TestCase {
	/**
	 * `localhost` is answered by the system resolver, with loopback and without duplicates.
	 *
	 * @return void
	 */
	public function testLocalhostAnswersWithLoopback(): void {
		$addresses = (new HostResolver())->addressesOf(host: 'localhost');

		$this->assertContains('127.0.0.1', $addresses);
		$this->assertSame(array_values(array_unique($addresses)), $addresses);
		foreach ($addresses as $address) {
			$this->assertNotFalse(filter_var($address, FILTER_VALIDATE_IP), $address);
		}
	}//end testLocalhostAnswersWithLoopback()

	/**
	 * A name under the reserved .invalid domain answers with nothing, and without a PHP warning.
	 *
	 * @return void
	 */
	public function testANameNothingAnswersForGivesAnEmptyList(): void {
		$resolver = new HostResolver();

		$this->assertSame([], $resolver->addressesOf(host: 'nothing.dossiq-test.invalid'));
		$this->assertIsString($resolver->lastWarning());
	}//end testANameNothingAnswersForGivesAnEmptyList()

	/**
	 * The DNS records add their A and AAAA addresses to the system resolver's, once each; a record with neither adds nothing.
	 *
	 * @return void
	 */
	public function testDnsRecordsAddTheirAddressesOnce(): void {
		$addresses = FunctionShadow::with(
			'gethostbynamel',
			static fn (string $host): array => ['192.0.2.1'],
			static fn (): array => FunctionShadow::with(
				'dns_get_record',
				static fn (string $host, int $type): array => [
					['type' => 'A', 'ip' => '192.0.2.1'],
					['type' => 'A', 'ip' => '192.0.2.2'],
					['type' => 'AAAA', 'ipv6' => '2001:db8::1'],
					['type' => 'CNAME', 'target' => 'elsewhere.example'],
				],
				static fn (): array => (new HostResolver())->addressesOf(host: 'svc.example')
			)
		);

		$this->assertSame(['192.0.2.1', '192.0.2.2', '2001:db8::1'], $addresses);
	}//end testDnsRecordsAddTheirAddressesOnce()

	/**
	 * When only the system resolver answers, its addresses stand; when the DNS lookup fails too, nothing does.
	 *
	 * @return void
	 */
	public function testAFailedDnsLookupLeavesTheResolversAnswer(): void {
		$lookup = static fn (array|false $byName): array => FunctionShadow::with(
			'gethostbynamel',
			static fn (string $host): array|false => $byName,
			static fn (): array => FunctionShadow::with(
				'dns_get_record',
				static fn (string $host, int $type): false => false,
				static fn (): array => (new HostResolver())->addressesOf(host: 'svc.example')
			)
		);

		$this->assertSame(['192.0.2.7'], $lookup(['192.0.2.7']));
		$this->assertSame([], $lookup(false));
	}//end testAFailedDnsLookupLeavesTheResolversAnswer()
}//end class
