<?php

/**
 * Dossiq Tenant Mandate Gate tests
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Tenant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Tenant;

use OCA\Dossiq\Kernel\Contracts\TenantAuditLogServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantAuthenticationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantContextInterface;
use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Middleware\MandateDeniedException;
use OCA\Dossiq\Service\Tenant\MandateAsk;
use OCA\Dossiq\Service\Tenant\TenantMandateGate;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The gate allows or refuses one verb and path as the request middleware does.
 *
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */
class TenantMandateGateTest extends TestCase {

	/**
	 * Every audit entry the gate wrote.
	 *
	 * @var array<int, array<string, string>>
	 */
	private array $audited = [];

	/**
	 * Every action the matrix was asked about.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * Build a gate over doubles.
	 *
	 * @param bool        $bound         Whether an organisation is bound.
	 * @param string      $status        The organisation's lifecycle status.
	 * @param bool        $allowed       Whether the matrix allows the action.
	 * @param bool        $platformAdmin Whether the user is a platform admin.
	 * @param string|null $failure       A failure the matrix throws, or null.
	 *
	 * @return TenantMandateGate The gate.
	 */
	private function gate(bool $bound=true, string $status='active', bool $allowed=true, bool $platformAdmin=false, ?string $failure=null): TenantMandateGate {
		$context = $this->createStub(TenantContextInterface::class);
		$context->method('isBound')->willReturn($bound);
		$context->method('getStatus')->willReturn($status);
		$context->method('getTenantId')->willReturn('tenant-1');

		$auth = $this->createStub(TenantAuthenticationServiceInterface::class);
		$auth->method('validateMandateMatrix')->willReturnCallback(
			function (string $tenantId, string $userId, string $action) use ($allowed, $failure): array {
				$this->asked[] = $tenantId.'/'.$userId.'/'.$action;
				if ($failure !== null) {
					throw new RuntimeException($failure);
				}

				return ['allowed' => $allowed, 'reason' => ($allowed === true) ? 'ok' : 'No mandate for '.$action];
			}
		);

		$tenants = $this->createStub(TenantServiceInterface::class);
		$tenants->method('isPlatformAdmin')->willReturn($platformAdmin);

		$audit = $this->createStub(TenantAuditLogServiceInterface::class);
		$audit->method('emit')->willReturnCallback(
			function (array $entry): array {
				$this->audited[] = $entry;

				return [];
			}
		);

		return new TenantMandateGate(context: $context, authService: $auth, tenantService: $tenants, auditTrail: $audit);
	}

	/**
	 * A write the matrix allows passes and is audit-logged as allowed.
	 *
	 * @return void
	 */
	public function testAnAllowedWritePassesAndIsAudited(): void {
		$this->gate()->enforce(ask: new MandateAsk(userId: 'alice', verb: 'post', path: '/api/cases'));

		$this->assertSame(['tenant-1/alice/create'], $this->asked);
		$this->assertSame('mandate.create.allowed', $this->audited[0]['action']);
		$this->assertSame('alice', $this->audited[0]['actor']);
		$this->assertSame('/api/cases (ok)', $this->audited[0]['resource']);
	}

	/**
	 * A write the matrix refuses throws a 403 with the matrix's reason and is audit-logged as denied.
	 *
	 * @return void
	 */
	public function testADeniedWriteThrowsTheReasonAndIsAudited(): void {
		try {
			$this->gate(allowed: false)->enforce(ask: new MandateAsk(userId: 'alice', verb: 'DELETE', path: '/api/cases/abc'));
			$this->fail('The denied delete was allowed.');
		} catch (MandateDeniedException $denied) {
			$this->assertSame('No mandate for delete', $denied->getMessage());
			$this->assertSame(403, $denied->getCode());
			$this->assertSame('', $denied->getLifecycleStatus());
		}

		$this->assertSame('mandate.delete.denied', $this->audited[0]['action']);
	}

	/**
	 * A read is not gated by the matrix: it asks nothing and writes nothing.
	 *
	 * @return void
	 */
	public function testAReadAsksNothing(): void {
		$this->gate(allowed: false)->enforce(ask: new MandateAsk(userId: 'alice', verb: 'GET', path: '/api/cases/abc'));

		$this->assertSame([], $this->asked);
		$this->assertSame([], $this->audited);
	}

	/**
	 * A status path asks for status_update whatever the verb.
	 *
	 * @return void
	 */
	public function testATransitionPathAsksForAStatusUpdate(): void {
		$this->gate()->enforce(ask: new MandateAsk(userId: 'alice', verb: 'POST', path: '/api/cases/abc/transition'));

		$this->assertSame(['tenant-1/alice/status_update'], $this->asked);
	}

	/**
	 * Without a bound organisation nothing is checked.
	 *
	 * @return void
	 */
	public function testNothingIsCheckedWithoutABoundOrganisation(): void {
		$this->gate(bound: false, allowed: false, status: 'suspended')->enforce(ask: new MandateAsk(userId: 'alice', verb: 'POST', path: '/api/cases'));

		$this->assertSame([], $this->asked);
		$this->assertSame([], $this->audited);
	}

	/**
	 * An organisation that is not active is refused with its status, before the matrix is asked.
	 *
	 * @return void
	 */
	public function testAnOrganisationThatIsNotActiveIsRefusedWithItsStatus(): void {
		try {
			$this->gate(status: 'suspended')->enforce(ask: new MandateAsk(userId: 'alice', verb: 'GET', path: '/api/cases', controllerClass: 'OCA\Dossiq\Controller\CaseController'));
			$this->fail('The suspended organisation was allowed.');
		} catch (MandateDeniedException $denied) {
			$this->assertSame('Organisation is suspended', $denied->getMessage());
			$this->assertSame(403, $denied->getCode());
			$this->assertSame('suspended', $denied->getLifecycleStatus());
		}

		$this->assertSame([], $this->asked);
		$this->assertSame('organisation.refused.suspended', $this->audited[0]['action']);
		$this->assertSame('/api/cases', $this->audited[0]['resource']);
	}

	/**
	 * A batch entry has no controller, so the organisation check still applies to it.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAControllerIsRefusedForAnInactiveOrganisation(): void {
		$this->expectException(MandateDeniedException::class);
		$this->expectExceptionMessage('Organisation is suspended');

		$this->gate(status: 'suspended')->enforce(ask: new MandateAsk(userId: 'alice', verb: 'POST', path: '/api/cases'));
	}

	/**
	 * A platform admin and an exempt controller pass an organisation that is not active.
	 *
	 * @return void
	 */
	public function testAPlatformAdminAndAnExemptControllerPassAnInactiveOrganisation(): void {
		$this->gate(status: 'suspended', platformAdmin: true)->enforce(ask: new MandateAsk(userId: 'root', verb: 'GET', path: '/api/cases'));
		$this->gate(status: 'suspended')->enforce(ask: new MandateAsk(userId: 'alice', verb: 'GET', path: '/api/settings', controllerClass: 'OCA\Dossiq\Controller\SettingsController'));

		$this->assertSame([], $this->audited);
	}

	/**
	 * A matrix that cannot answer is not turned into a decision.
	 *
	 * @return void
	 */
	public function testAMatrixThatCannotAnswerPropagates(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('store unavailable');

		$this->gate(failure: 'store unavailable')->enforce(ask: new MandateAsk(userId: 'alice', verb: 'PUT', path: '/api/cases/abc'));
	}
}
