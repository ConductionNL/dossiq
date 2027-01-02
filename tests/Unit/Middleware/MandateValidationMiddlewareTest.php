<?php

/**
 * MandateValidationMiddleware Unit Tests
 *
 * The bound tenant is OpenRegister's active organisation, read through the
 * real `TenantContext`, `TenantSessionService` and `TenantOrganisationResolver`
 * with only the OpenRegister seams doubled. The refusal of an organisation
 * that is not active moved here from the deleted `TenantMiddleware` (Q3).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-06-mandate-validation/tasks.md
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Middleware;

use OCA\Dossiq\Middleware\MandateDeniedException;
use OCA\Dossiq\Middleware\MandateValidationMiddleware;
use OCA\Dossiq\Service\TenantAuditTrailService;
use OCA\Dossiq\Service\TenantAuthenticationService;
use OCA\Dossiq\Service\TenantContext;
use OCA\Dossiq\Service\TenantService;
use OCA\Dossiq\Tests\Support\MakesActiveOrganisationContext;
use OCA\Dossiq\Tests\Support\MakesTenantAnchors;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Middleware\MandateValidationMiddleware::class)]
#[CoversClass(\OCA\Dossiq\Middleware\MandateDeniedException::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantContext::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantSessionService::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantOrganisationResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantAuditTrailService::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
#[UsesClass(\OCA\Dossiq\Service\OrganisationLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Tenant\TenantMandateGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Tenant\MandateAsk::class)]
class MandateValidationMiddlewareTest extends TestCase {
	use MakesActiveOrganisationContext;
	use MakesTenantAnchors;

	/**
	 * A middleware for the verb map, with no organisation behind it.
	 *
	 * @return MandateValidationMiddleware The middleware.
	 */
	private function newMiddleware(): MandateValidationMiddleware {
		return new MandateValidationMiddleware(
			request: $this->createMock(IRequest::class),
			userSession: $this->createMock(IUserSession::class),
			context: $this->activeOrganisationContext(active: null, stored: [], memberships: []),
			authService: $this->createMock(TenantAuthenticationService::class),
			tenantService: $this->createMock(TenantService::class),
			auditTrail: $this->createMock(TenantAuditTrailService::class),
		);
	}

	public function testResolveActionMapsPostToCreate(): void {
		$mw = $this->newMiddleware();
		$this->assertSame('create', $mw->resolveAction('POST', '/api/cases'));
	}

	public function testResolveActionMapsPatchToEdit(): void {
		$mw = $this->newMiddleware();
		$this->assertSame('edit', $mw->resolveAction('PATCH', '/api/cases/abc'));
	}

	public function testResolveActionMapsDeleteToDelete(): void {
		$mw = $this->newMiddleware();
		$this->assertSame('delete', $mw->resolveAction('DELETE', '/api/cases/abc'));
	}

	public function testResolveActionDetectsStatusUpdateFromUrl(): void {
		$mw = $this->newMiddleware();
		$this->assertSame('status_update', $mw->resolveAction('POST', '/api/case/abc/transition'));
		$this->assertSame('status_update', $mw->resolveAction('PATCH', '/api/cases/abc/status'));
	}

	public function testResolveActionReturnsNullForGet(): void {
		$mw = $this->newMiddleware();
		$this->assertNull($mw->resolveAction('GET', '/api/cases/abc'));
	}

	/**
	 * Build the middleware for a signed-in user over the real tenant chain.
	 *
	 * PINNING, added 2026-09-11, rebuilt for the active organisation: turning
	 * a denied decision into an allowed request, or asking the matrix about a
	 * different tenant than the bound one, must turn the suite red.
	 *
	 * @param TenantContext $context     The real context.
	 * @param string        $verb        The HTTP verb.
	 * @param bool          $platformAdmin Whether the user is a platform admin.
	 * @param TenantAuditTrailService|null $auditTrail The audit writer, a double when null.
	 *
	 * @return array{0: MandateValidationMiddleware, 1: TenantAuthenticationService} Middleware and the auth mock.
	 */
	private function newGatedMiddleware(TenantContext $context, string $verb = 'POST', bool $platformAdmin = false, ?TenantAuditTrailService $auditTrail = null): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getMethod')->willReturn($verb);
		$request->method('getRequestUri')->willReturn('/api/cases');

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$tenantService = $this->createMock(TenantService::class);
		$tenantService->method('isPlatformAdmin')->willReturnCallback(
			static fn (string $userId): bool => $platformAdmin === true && $userId === 'alice'
		);

		$auth = $this->createMock(TenantAuthenticationService::class);

		$middleware = new MandateValidationMiddleware(
			request: $request,
			userSession: $userSession,
			context: $context,
			authService: $auth,
			tenantService: $tenantService,
			auditTrail: ($auditTrail ?? $this->createMock(TenantAuditTrailService::class)),
		);

		return [$middleware, $auth];
	}

	/**
	 * A context whose active organisation is $uuid, a member of it, stored with $status.
	 *
	 * @param string $uuid   The organisation.
	 * @param string $status Its stored status.
	 *
	 * @return TenantContext The context.
	 */
	private function memberOf(string $uuid, string $status = 'active'): TenantContext {
		return $this->activeOrganisationContext(
			active: $uuid,
			stored: [$uuid => $this->organisationRow(uuid: $uuid, status: $status)],
			memberships: [$uuid],
		);
	}

	/**
	 * A denied decision stops the request.
	 *
	 * @return void
	 */
	public function testADeniedDecisionRefusesTheRequest(): void {
		[$middleware, $auth] = $this->newGatedMiddleware(context: $this->memberOf(uuid: 'tenant-a'));
		$auth->method('validateMandateMatrix')->willReturn(['allowed' => false, 'reason' => 'Role viewer is not authorised']);

		$this->expectException(MandateDeniedException::class);
		$middleware->beforeController(new \stdClass(), 'create');
	}

	/**
	 * A new tenant's mandate decision lands on the anchor its onboarding made (REQ-TOO-006).
	 *
	 * Built on the real TenantService and the real TenantAuditTrailService:
	 * the anchor is the one `ensureAuditAnchor()` wrote, and the row is the one
	 * the middleware's decision wrote through OpenRegister's audit trail.
	 *
	 * @return void
	 */
	public function testAMandateDecisionForANewTenantAnchorsOnItsOnboardingAnchor(): void {
		$org = '3a4b5c6d-7e8f-4a1b-9c2d-3e4f5a6b7c8d';
		$this->startAnchorStore();
		$this->givenOrganisation(uuid: $org, slug: 'oostmeer', name: 'Gemeente Oostmeer');
		$this->assertTrue($this->realTenantService()->ensureAuditAnchor($org));

		[$middleware, $auth] = $this->newGatedMiddleware(context: $this->memberOf(uuid: $org), auditTrail: $this->realTenantAuditTrail());
		$auth->method('validateMandateMatrix')->willReturn(['allowed' => true, 'reason' => 'Authorised by mandate matrix']);

		$middleware->beforeController(new \stdClass(), 'create');

		$this->assertSame([$org], array_column($this->anchorTrail->rows, 'object'));
		$this->assertSame('procest.tenant.mandate.create.allowed', $this->anchorTrail->rows[0]['action']);
		$this->assertSame('alice', $this->anchorTrail->rows[0]['context']['actor']);
	}

	/**
	 * A migrated tenant's decision still lands on its stored tenant object (REQ-TOO-002).
	 *
	 * The tenant object was written before the migration and kept read-only;
	 * the Organisation carries the same uuid. Nothing of the retired admin
	 * store takes part.
	 *
	 * @return void
	 */
	public function testAMandateDecisionForAMigratedTenantStillAnchorsToItsTenantObject(): void {
		$org = '9d8c7b6a-5f4e-4d3c-8b2a-1f0e9d8c7b6a';
		$this->startAnchorStore();
		$this->anchorStore->seed(schema: 'tenant', uuid: $org, row: ['slug' => 'noordwijde', 'displayName' => 'Gemeente Noordwijde', 'status' => 'active', 'tier' => 'standard']);

		[$middleware, $auth] = $this->newGatedMiddleware(context: $this->memberOf(uuid: $org), auditTrail: $this->realTenantAuditTrail());
		$auth->method('validateMandateMatrix')->willReturn(['allowed' => false, 'reason' => 'Role viewer is not authorised']);

		try {
			$middleware->beforeController(new \stdClass(), 'create');
			$this->fail('A denied decision must refuse the request.');
		} catch (MandateDeniedException $e) {
			// The refusal is the expected path; the row is what is asserted.
		}

		$this->assertSame([$org], array_column($this->anchorTrail->rows, 'object'));
		$this->assertSame('procest.tenant.mandate.create.denied', $this->anchorTrail->rows[0]['action']);
	}

	/**
	 * The matrix is asked about the bound tenant, for the signed-in user.
	 *
	 * @return void
	 */
	public function testTheMatrixIsAskedAboutTheBoundTenant(): void {
		[$middleware, $auth] = $this->newGatedMiddleware(context: $this->memberOf(uuid: 'tenant-a'));
		$auth->expects($this->once())
			->method('validateMandateMatrix')
			->with('tenant-a', 'alice', 'create')
			->willReturn(['allowed' => true, 'reason' => 'Authorised by mandate matrix']);

		$middleware->beforeController(new \stdClass(), 'create');
	}

	/**
	 * The mandate check follows the organisation set active in OpenRegister (REQ-TAO-002).
	 *
	 * The user belongs to A and B, with B active. A matrix read for A would
	 * answer with A's mandates, formatted correctly, and nothing would say so.
	 *
	 * @return void
	 */
	public function testTheMandateCheckRunsForOpenRegistersActiveOrganisation(): void {
		$context = $this->activeOrganisationContext(
			active: 'org-b',
			stored: ['org-a' => $this->organisationRow(uuid: 'org-a'), 'org-b' => $this->organisationRow(uuid: 'org-b')],
			memberships: ['org-a', 'org-b'],
		);
		[$middleware, $auth] = $this->newGatedMiddleware(context: $context);
		$auth->expects($this->once())
			->method('validateMandateMatrix')
			->with('org-b', 'alice', 'create')
			->willReturn(['allowed' => true, 'reason' => 'Authorised by mandate matrix']);

		$middleware->beforeController(new \stdClass(), 'create');
	}

	/**
	 * No active organisation: the request is not mandate-checked.
	 *
	 * PINNED AS-IS: the mandate matrix applies only to a request with a
	 * tenant. Named for what it is, so a green suite cannot be read as "every
	 * write is mandate-checked".
	 *
	 * @return void
	 */
	public function testNoActiveOrganisationLeavesTheRequestUnchecked(): void {
		$context = $this->activeOrganisationContext(active: null, stored: [], memberships: ['org-a']);
		[$middleware, $auth] = $this->newGatedMiddleware(context: $context);
		$auth->expects($this->never())->method('validateMandateMatrix');

		$middleware->beforeController(new \stdClass(), 'create');
	}

	/**
	 * A suspended organisation is refused with 403 on a dossiq route (REQ-TAO-003).
	 *
	 * Refused before the action check, so a read is refused too, and the
	 * answer has the shape `TenantMiddleware::afterException()` gave.
	 *
	 * @return void
	 */
	public function testASuspendedOrganisationIsRefusedOnADossiqRoute(): void {
		[$middleware, $auth] = $this->newGatedMiddleware(context: $this->memberOf(uuid: 'org-a', status: 'suspended'), verb: 'GET');
		$auth->expects($this->never())->method('validateMandateMatrix');

		try {
			$middleware->beforeController(new \stdClass(), 'index');
			$this->fail('a suspended organisation must be refused');
		} catch (MandateDeniedException $refusal) {
			$response = $middleware->afterException(new \stdClass(), 'index', $refusal);
		}

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(
			['success' => false, 'error' => 'Organisation is suspended', 'status' => 'suspended'],
			$response->getData()
		);
	}

	/**
	 * A retained organisation is refused the same way (REQ-TAO-003).
	 *
	 * @return void
	 */
	public function testARetainedOrganisationIsRefusedOnADossiqRoute(): void {
		[$middleware] = $this->newGatedMiddleware(context: $this->memberOf(uuid: 'org-a', status: 'retained'));

		$this->expectException(MandateDeniedException::class);
		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Organisation is retained');
		$middleware->beforeController(new \stdClass(), 'create');
	}

	/**
	 * A platform admin whose active organisation is suspended is let through (REQ-TAO-003).
	 *
	 * @return void
	 */
	public function testAPlatformAdminIsNotRefused(): void {
		[$middleware, $auth] = $this->newGatedMiddleware(
			context: $this->memberOf(uuid: 'org-a', status: 'suspended'),
			platformAdmin: true,
		);
		$auth->method('validateMandateMatrix')->willReturn(['allowed' => true, 'reason' => 'Authorised by mandate matrix']);

		$middleware->beforeController(new \stdClass(), 'create');
		$this->addToAssertionCount(1);
	}

	/**
	 * A user with no organisation is let through, as on a single-tenant install (REQ-TAO-003).
	 *
	 * @return void
	 */
	public function testAUserWithNoOrganisationIsLetThrough(): void {
		$context = $this->activeOrganisationContext(active: null, stored: [], memberships: []);
		[$middleware, $auth] = $this->newGatedMiddleware(context: $context, verb: 'GET');
		$auth->expects($this->never())->method('validateMandateMatrix');

		$middleware->beforeController(new \stdClass(), 'index');
		$this->assertFalse($context->isBound());
	}
}
