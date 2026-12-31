<?php

/**
 * TenantOnboardingService Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-07-onboarding-workflow/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Dossiq\Service\TenantOnboardingService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TenantOnboardingService::class)]
#[UsesClass(\OCA\Dossiq\Service\Onboarding\LegacyStepRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Onboarding\OnboardingRegisterReads::class)]
class TenantOnboardingServiceTest extends TestCase {
	private TenantOnboardingService $svc;

	protected function setUp(): void {
		parent::setUp();
		$this->svc = new TenantOnboardingService(
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			billingService: $this->createMock(\OCA\Dossiq\Service\TenantBillingService::class),
			tenantService: $this->createMock(\OCA\Dossiq\Service\TenantService::class),
			steps: $this->createMock(\OCA\Dossiq\Service\Task\OnboardingSteps::class),
			userSession: $this->createMock(\OCP\IUserSession::class),
		);
	}

	public function testStepsConstantDeclaresSevenCanonicalSteps(): void {
		$this->assertCount(7, TenantOnboardingService::STEPS);
		$this->assertSame(
			['contract', 'mandate_import', 'sso_setup', 'branding', 'zaaktype_selection', 'first_user', 'go_live'],
			TenantOnboardingService::STEPS
		);
	}

	public function testMarkStepCompleteRejectsUnknownStep(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown onboarding step');
		$this->svc->markStepComplete('tenant-1', 'not-a-step', 'alice');
	}

	public function testCreateOnboardingReturnsEmptyWhenOrUnavailable(): void {
		$this->assertSame([], $this->svc->createOnboarding('tenant-1'));
	}

	public function testGetProgressReturnsZeroWhenOrUnavailable(): void {
		$p = $this->svc->getProgress('tenant-1');
		$this->assertSame(0, $p['completed']);
		$this->assertSame(7, $p['total']);
		$this->assertSame(0.0, $p['fraction']);
		$this->assertSame([], $p['steps']);
	}

	public function testValidateGoLiveReportsMissingWhenOrUnavailable(): void {
		$r = $this->svc->validateGoLive('tenant-1');
		$this->assertFalse($r['ready']);
		$this->assertContains('openregister_unavailable', $r['missing']);
	}

	/**
	 * activate() has no way left to write a tenant status (task 6.8).
	 *
	 * The service no longer takes the tenant admin store at all, so nothing
	 * it holds can change a tenant's status.
	 *
	 * @return void
	 */
	public function testActivateWritesNoTenantStatus(): void {
		$types = array_map(
			static fn (\ReflectionParameter $p): string => (string) $p->getType(),
			(new \ReflectionMethod(TenantOnboardingService::class, '__construct'))->getParameters()
		);

		$this->assertNotContains('OCA\\Dossiq\\Service\\TenantSaasService', $types);
	}

	public function testActivateRefusesWhenNotReady(): void {
		$r = $this->svc->activate('tenant-1');
		$this->assertFalse($r['activated']);
		$this->assertArrayHasKey('missing', $r);
	}
	/**
	 * Go-live names every acceptance criterion the tenant does not yet meet,
	 * and is ready once each schema holds a row for the tenant.
	 *
	 * @return void
	 */
	public function testValidateGoLiveNamesWhatIsMissing(): void {
		$store = new class {
			/**
			 * The row count each schema answers.
			 *
			 * @var array<string, int>
			 */
			public array $counts = [];

			/**
			 * The filters asked, in order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $asked = [];

			/**
			 * Mimic ObjectService::findAll().
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				$this->asked[] = $config['filters'];
				return array_fill(0, ($this->counts[$config['filters']['schema']] ?? 0), ['id' => 'x']);
			}
		};

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$svc = new TenantOnboardingService(
			appManager: $apps,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			billingService: $this->createMock(\OCA\Dossiq\Service\TenantBillingService::class),
			tenantService: $this->createMock(\OCA\Dossiq\Service\TenantService::class),
			steps: $this->createMock(\OCA\Dossiq\Service\Task\OnboardingSteps::class),
			userSession: $this->createMock(\OCP\IUserSession::class),
		);

		$this->assertSame(['ready' => false, 'missing' => ['caseType', 'mandate', 'tenant_admin']], $svc->validateGoLive('tenant-1'));
		$this->assertSame(['tenantRef' => 'tenant-1', 'role' => 'tenant_admin'], array_diff_key($store->asked[2], ['register' => true, 'schema' => true]));
		$this->assertSame('tenantUser', $store->asked[2]['schema']);

		$store->counts = ['caseType' => 1, 'tenantMandate' => 1, 'tenantUser' => 1];
		$this->assertSame(['ready' => true, 'missing' => []], $svc->validateGoLive('tenant-1'));
	}//end testValidateGoLiveNamesWhatIsMissing()

	/**
	 * Go-live with every prerequisite met answers activated and emits the first
	 * billing line: one user_activated event at the tier's monthly price.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-onboarding/spec.md#scenario-go-live-activates-tenant
	 */
	public function testActivateEmitsTheFirstBillingLine(): void {
		$store = new class {
			/**
			 * Mimic ObjectService::findAll(): every schema holds one row for the tenant.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return [['id' => 'x']];
			}
		};

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		$billing = $this->createMock(\OCA\Dossiq\Service\TenantBillingService::class);
		$billing->method('tierMonthlyPrice')->with('basic')->willReturn(49.0);
		$billing->expects($this->once())->method('emitEvent')->with('tenant-1', 'user_activated', ['quantity' => 1.0, 'unitPrice' => 49.0, 'currency' => 'EUR']);

		$svc = new TenantOnboardingService(
			appManager: $apps,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			billingService: $billing,
			tenantService: $this->createMock(\OCA\Dossiq\Service\TenantService::class),
			steps: $this->createMock(\OCA\Dossiq\Service\Task\OnboardingSteps::class),
			userSession: $this->createMock(\OCP\IUserSession::class),
		);

		$this->assertSame(['activated' => true], $svc->activate('tenant-1'));
	}//end testActivateEmitsTheFirstBillingLine()

	/**
	 * Go-live refused for a missing prerequisite emits no billing line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-onboarding/spec.md#scenario-go-live-refused-while-prerequisites-are-missing
	 */
	public function testRefusedActivateEmitsNoBillingLine(): void {
		$billing = $this->createMock(\OCA\Dossiq\Service\TenantBillingService::class);
		$billing->expects($this->never())->method('emitEvent');

		$svc = new TenantOnboardingService(
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			billingService: $billing,
			tenantService: $this->createMock(\OCA\Dossiq\Service\TenantService::class),
			steps: $this->createMock(\OCA\Dossiq\Service\Task\OnboardingSteps::class),
			userSession: $this->createMock(\OCP\IUserSession::class),
		);

		$this->assertFalse($svc->activate('tenant-1')['activated']);
	}//end testRefusedActivateEmitsNoBillingLine()
}
