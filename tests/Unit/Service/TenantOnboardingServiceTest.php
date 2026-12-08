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

/**
 * @covers \OCA\Dossiq\Service\TenantOnboardingService
 * @uses \OCA\Dossiq\Service\Onboarding\LegacyStepRows
 * @uses \OCA\Dossiq\Service\Onboarding\OnboardingRegisterReads
 */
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
}
