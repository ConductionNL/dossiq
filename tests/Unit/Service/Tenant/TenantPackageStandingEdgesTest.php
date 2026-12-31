<?php

/**
 * TenantPackageStanding edge-case unit tests
 *
 * The path from a tenant id to its standing: an organisation that cannot be
 * found, an OpenRegister without the usage measurement, and the usage and
 * quota read from OpenRegister (numeric, string and absent limits, absent
 * usage).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Tenant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Tenant;

use JsonSerializable;
use OCA\Dossiq\Service\Tenant\BillingWords;
use OCA\Dossiq\Service\Tenant\TenantPackageStanding;
use OCA\Dossiq\Service\TenantOrganisationResolver;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edge cases of TenantPackageStanding.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Tenant\TenantPackageStanding::class)]
class TenantPackageStandingEdgesTest extends TestCase {

	/**
	 * OpenRegister's usage measurement, absent from the unit-test autoloader.
	 */
	private const USAGE_SERVICE = 'OCA\OpenRegister\Service\OrganisationUsageServiceInterface';

	/**
	 * The organisation resolver mock.
	 *
	 * @var TenantOrganisationResolver&MockObject
	 */
	private TenantOrganisationResolver $organisations;

	/**
	 * The container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var TenantPackageStanding
	 */
	private TenantPackageStanding $standing;

	/**
	 * Build the service with an l10n that formats its arguments in, and
	 * numbers written as "#<count>" so the line shows which figure went where.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->organisations = $this->createMock(TenantOrganisationResolver::class);
		$this->container     = $this->createMock(ContainerInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$words = $this->createMock(BillingWords::class);
		$words->method('number')->willReturnCallback(static fn (int $count): string => '#' . $count);

		$this->standing = new TenantPackageStanding(
			organisations: $this->organisations,
			container: $this->container,
			words: $words,
			l10n: $l10n,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * An organisation with the given quota, as OpenRegister serialises it.
	 *
	 * @param array<string, mixed> $quota The quota.
	 *
	 * @return JsonSerializable The organisation.
	 */
	private static function organisation(array $quota): JsonSerializable {
		return new class ($quota) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $quota The quota.
			 */
			public function __construct(private readonly array $quota) {
			}//end __construct()

			/**
			 * The serialised organisation.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'org-1', 'quota' => $this->quota];
			}//end jsonSerialize()
		};
	}//end organisation()

	/**
	 * Declare OpenRegister's usage interface (only ever in a separate process)
	 * and have the container hand out a measurement returning the usage given
	 * for exactly this organisation.
	 *
	 * @param object              $organisation The organisation to be measured.
	 * @param array<string, mixed> $usage        The measured usage.
	 *
	 * @return void
	 */
	private function measuring(object $organisation, array $usage): void {
		if (interface_exists(self::USAGE_SERVICE) === false) {
			eval('namespace OCA\OpenRegister\Service; interface OrganisationUsageServiceInterface { public function measure(object $organisation): array; }');
		}

		$service = $this->createMock(self::USAGE_SERVICE);
		$service->expects($this->once())
			->method('measure')
			->with($this->identicalTo($organisation))
			->willReturn($usage);
		$this->container->expects($this->once())
			->method('get')
			->with(self::USAGE_SERVICE)
			->willReturn($service);
	}//end measuring()

	/**
	 * An unknown tenant has no standing, and OpenRegister is not asked.
	 *
	 * @return void
	 */
	public function testAnUnknownTenantHasNoStanding(): void {
		$this->organisations->expects($this->once())
			->method('findOrganisation')
			->with(uuid: 'tenant-x')
			->willReturn(null);
		$this->container->expects($this->never())->method('get');
		$this->logger->expects($this->never())->method('warning');

		$this->assertNull($this->standing->standing(tenantId: 'tenant-x'));
	}//end testAnUnknownTenantHasNoStanding()

	/**
	 * Without OpenRegister's usage measurement there is no standing, and it says why.
	 *
	 * @return void
	 */
	public function testWithoutTheUsageMeasurementThereIsNoStanding(): void {
		$this->assertFalse(interface_exists(self::USAGE_SERVICE), 'this test needs the interface absent');

		$this->organisations->method('findOrganisation')->willReturn(self::organisation(quota: []));
		$this->container->expects($this->never())->method('get');
		$this->logger->expects($this->once())
			->method('warning')
			->with('Dossiq: OpenRegister measures no organisation usage here, so the billing overview has no package standing');

		$this->assertNull($this->standing->standing(tenantId: 'tenant-1'));
	}//end testWithoutTheUsageMeasurementThereIsNoStanding()

	/**
	 * Usage and numeric (also string-numeric) limits make the standing; over a limit is over the package.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testTheMeasuredUsageAgainstTheQuota(): void {
		$organisation = self::organisation(quota: ['objects' => '5000', 'users' => 2]);
		$this->organisations->expects($this->once())
			->method('findOrganisation')
			->with(uuid: 'tenant-1')
			->willReturn($organisation);
		$this->measuring(organisation: $organisation, usage: ['objects' => 12, 'users' => 3]);
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(
			['within' => false, 'state' => 'Over the package', 'line' => '#12 of #5000 cases, #3 of #2 users'],
			$this->standing->standing(tenantId: 'tenant-1')
		);
	}//end testTheMeasuredUsageAgainstTheQuota()

	/**
	 * No quota, a non-numeric limit and unmeasured usage: zero used, unlimited, within the package.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testMissingFiguresAreZeroUsedAndUnlimited(): void {
		$organisation = self::organisation(quota: ['objects' => 'unlimited']);
		$this->organisations->method('findOrganisation')->willReturn($organisation);
		$this->measuring(organisation: $organisation, usage: ['objects' => null]);

		$this->assertSame(
			['within' => true, 'state' => 'Within the package', 'line' => '#0 cases, #0 users'],
			$this->standing->standing(tenantId: 'tenant-1')
		);
	}//end testMissingFiguresAreZeroUsedAndUnlimited()
}//end class
