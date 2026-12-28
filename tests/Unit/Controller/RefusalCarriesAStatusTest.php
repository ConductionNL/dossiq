<?php

/**
 * A refusal reaches the caller with a status, a rule and a sentence.
 *
 * Each test asserts all three, on both branches: what the endpoint answers
 * when the rule passes, and what it answers when the rule refuses or cannot
 * be evaluated. Asserting only the body is how a 403 that should be a 503
 * ships green, which is the defect row Q10.14 names.
 *
 * The four converted sites are here as the pair they used to collapse into:
 * before this change each answered an empty value, and the sentence the
 * caller finally produced was about the user ("niet bevoegd", "insufficient
 * mandaat", "no active mandate matrix for tenant") when the truth was a
 * register that could not be read.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/specs/quality-gates/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\BeschikkingController;
use OCA\Dossiq\Controller\MandaatMatrixController;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\CaseMandates;
use OCA\Dossiq\Controller\StatusTransitionController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Middleware\MandateDeniedException;
use OCA\Dossiq\Middleware\MandateValidationMiddleware;
use OCA\Dossiq\Service\BeschikkingService;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\MandaatCheckService;
use OCA\Dossiq\Service\MandaatGebruikService;
use OCA\Dossiq\Service\MandaatImportService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\CaseStatusMoves;
use OCA\Dossiq\Service\Transitions\CaseStatusPanel;
use OCA\Dossiq\Service\Transitions\FreeFormMove;
use OCA\Dossiq\Service\Transitions\GuardedMove;
use OCA\Dossiq\Service\TenantAuthenticationService;
use OCA\Dossiq\Service\TenantContext;
use OCA\Dossiq\Service\TenantService;
use OCA\Dossiq\Service\Transitions\GuardFailedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every refusal carries a status the caller can read (REQ-QG-CRN-2).
 */
#[UsesClass(\OCA\Dossiq\Service\Mandate\CaseMandates::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\GuardFailedException::class)]
#[UsesClass(\OCA\Dossiq\Middleware\MandateDeniedException::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\JsonRequestBody::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ComposeRequestBody::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseStatusMoves::class)]
#[CoversClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\StatusTransitionController::class)]
#[CoversClass(\OCA\Dossiq\Controller\MandaatMatrixController::class)]
#[CoversClass(\OCA\Dossiq\Controller\BeschikkingController::class)]
#[CoversClass(\OCA\Dossiq\Middleware\MandateValidationMiddleware::class)]
class RefusalCarriesAStatusTest extends TestCase {
	/**
	 * A signed-in user session.
	 *
	 * @return IUserSession The session, answering `tester`.
	 */
	private function session(): IUserSession {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('tester');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * The transition controller, over a given engine.
	 *
	 * @param GuardedMove $engine The engine mock.
	 * @param array<string, mixed>    $body   The request body.
	 *
	 * @return StatusTransitionController The controller.
	 */
	private function transitionController(
		GuardedMove $engine,
		array $body = ['transitionId' => 't-close'],
		?IL10N $l10n = null,
	): StatusTransitionController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($body);

		return new StatusTransitionController(
			appName: 'dossiq',
			request: $request,
			moves: new CaseStatusMoves(panel: $this->createMock(CaseStatusPanel::class), guarded: $engine, freeForm: $this->createMock(FreeFormMove::class)),
			userSession: $this->session(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			caseAccessGuard: $this->createMock(originalClassName: CaseAccessQuestion::class),
			l10n: $l10n,
		);
	}//end transitionController()

	/**
	 * A transition the case's status does not offer answers 409, rule named.
	 *
	 * The pass branch sits beside it on purpose: the same endpoint, the same
	 * shape of assertion, so the refusal's status is read against a status
	 * that is known to be right.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testARefusedTransitionAnswers409AndNamesTheRule(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willThrowException(
			new RefusedException(
				rule: 'transition-from-status-mismatch',
				sentence: 'This move does not start from the status the case is in.',
				status: RefusedException::STATUS_REFUSED,
			)
		);

		$response = $this->transitionController(engine: $engine)->execute('case-1');
		$body = (array)$response->getData();

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: 'transition-from-status-mismatch', actual: $body['error']);
		self::assertSame(expected: 'transition_from_status_mismatch', actual: $body['code']);
		self::assertSame(expected: 'This move does not start from the status the case is in.', actual: $body['message']);
	}//end testARefusedTransitionAnswers409AndNamesTheRule()

	/**
	 * The transition that is allowed answers 200 and the engine's result.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAnAllowedTransitionAnswers200(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willReturn(['status' => 'closed']);

		$response = $this->transitionController(engine: $engine)->execute('case-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['status' => 'closed'], actual: (array)$response->getData());
	}//end testAnAllowedTransitionAnswers200()

	/**
	 * A caller outside the transition's group gets 403, not 409.
	 *
	 * Both are refusals; only the status says which. Before RefusedException
	 * the status was decided by a match on a code string in the controller,
	 * and everything it did not recognise became 400.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAnUnauthorisedTransitionAnswers403(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willThrowException(
			new RefusedException(
				rule: 'transition-unauthorized',
				sentence: 'You are not in a group this move is open to.',
				status: RefusedException::STATUS_FORBIDDEN,
			)
		);

		$response = $this->transitionController(engine: $engine)->execute('case-1');
		$body = (array)$response->getData();

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		self::assertSame(expected: 'transition-unauthorized', actual: $body['error']);
	}//end testAnUnauthorisedTransitionAnswers403()

	/**
	 * Closing without a result answers 422 and keeps the code the UI reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testClosingWithoutAResultAnswers422(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willThrowException(
			new RefusedException(
				rule: 'result-type-required',
				sentence: 'Pick a result before closing this case.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$response = $this->transitionController(engine: $engine)->execute('case-1');
		$body = (array)$response->getData();

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $response->getStatus());
		self::assertSame(expected: 'result-type-required', actual: $body['error']);
		self::assertSame(
			expected: 'result_type_required',
			actual: $body['code'],
			message: 'caseLifecycleHelpers reads `code`; dropping it would show the slug to a handler.'
		);
	}//end testClosingWithoutAResultAnswers422()

	/**
	 * The 422 a Dutch handler meets is a Dutch sentence, from the catalogue.
	 *
	 * Live on 13 October a Woo coordinator closed a case and read "Pick a result
	 * before closing this case." in English. The sentence is the catalogue key,
	 * so the refusal goes out in the reader's language; `error` and `code` stay
	 * the slugs code reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-locale-completeness/spec.md
	 */
	public function testARefusalAnswersInTheReadersLanguage(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willThrowException(
			new RefusedException(
				rule: 'result-type-required',
				sentence: 'Pick a result before closing this case.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$catalogue = (array)json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true);
		$dutch = (array)($catalogue['translations'] ?? []);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text): string => (string)($dutch[$text] ?? $text)
		);

		$response = $this->transitionController(engine: $engine, l10n: $l10n)->execute('case-1');
		$body = (array)$response->getData();

		self::assertSame(expected: 422, actual: $response->getStatus());
		self::assertSame(expected: 'Kies een resultaat voordat je deze zaak afsluit.', actual: $body['message']);
		self::assertSame(expected: 'result-type-required', actual: $body['error']);
		self::assertSame(expected: 'result_type_required', actual: $body['code']);
	}//end testARefusalAnswersInTheReadersLanguage()

	/**
	 * Without a translator the sentence goes out as written, never empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-locale-completeness/spec.md
	 */
	public function testARefusalWithoutATranslatorKeepsItsSentence(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willThrowException(
			new RefusedException(
				rule: 'result-type-required',
				sentence: 'Pick a result before closing this case.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$body = (array)$this->transitionController(engine: $engine)->execute('case-1')->getData();

		self::assertSame(expected: 'Pick a result before closing this case.', actual: $body['message']);
	}//end testARefusalWithoutATranslatorKeepsItsSentence()

	/**
	 * A guard refusal answers 409, names its rule, and still lists the guards.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAGuardRefusalNamesItsRuleAndKeepsTheGuards(): void {
		$engine = $this->createMock(originalClassName: GuardedMove::class);
		$engine->method('execute')->willThrowException(
			new GuardFailedException(failedGuards: [['type' => 'requiredDocument', 'passed' => false]])
		);

		$response = $this->transitionController(engine: $engine)->execute('case-1');
		$body = (array)$response->getData();

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: 'transition-guard-failed', actual: $body['error']);
		self::assertSame(expected: 'This move is blocked by a rule on the case.', actual: $body['message']);
		self::assertCount(expectedCount: 1, haystack: (array)$body['failedGuards']);
	}//end testAGuardRefusalNamesItsRuleAndKeepsTheGuards()

	/**
	 * The mandate controller, over a given check service.
	 *
	 * @param MandaatCheckService  $check The check mock.
	 * @param DecidiqMandates|null $held  The decidiq adapter mock.
	 *
	 * @return MandaatMatrixController The controller.
	 */
	private function mandateController(MandaatCheckService $check, ?DecidiqMandates $held=null): MandaatMatrixController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(
			['decisionType' => 'subsidie', 'caseId' => 'case-1', 'caseProperties' => []]
		);
		$request->method('getParam')->willReturn('');

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('');

		return new MandaatMatrixController(
			appName: 'dossiq',
			request: $request,
			userSession: $this->session(),
			check: $check,
			gebruik: $this->createMock(originalClassName: MandaatGebruikService::class),
			import: $this->createMock(originalClassName: MandaatImportService::class),
			settings: $settings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			decisions: $this->createMock(originalClassName: \OCA\Dossiq\Service\Mandate\MandateDecisions::class),
			held: $held === null ? null : new CaseMandates($held, $this->createMock(originalClassName: MandaatVerifier::class)),
		);
	}//end mandateController()

	/**
	 * A mandate register that answered still answers 200 and its rows.
	 *
	 * This is the pair the 503 below is only meaningful against: the same
	 * endpoint, the same shape of assertion, on a call that succeeded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAReadableMandateRegisterAnswers200(): void {
		$held = $this->createMock(originalClassName: DecidiqMandates::class);
		$held->method('heldBy')->willReturn([['allocation' => 'd-1', 'acts' => ['wmo-toekennen']]]);

		$response = $this->mandateController(check: $this->createMock(originalClassName: MandaatCheckService::class), held: $held)->applicable('case-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertCount(expectedCount: 1, haystack: (array)$response->getData());
	}//end testAReadableMandateRegisterAnswers200()

	/**
	 * The applicable-mandates list does not fold a refusal into emptiness.
	 *
	 * The endpoint's own `catch (Throwable) { $rows = []; }` answered 200 with
	 * an empty list for a register that could not be read, which reads on
	 * screen as "you hold no mandates".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testTheApplicableListDoesNotSwallowARefusal(): void {
		$held = $this->createMock(originalClassName: DecidiqMandates::class);
		$held->method('heldBy')->willReturn(null);

		$response = $this->mandateController(check: $this->createMock(originalClassName: MandaatCheckService::class), held: $held)->applicable('case-1');

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: 'mandate-register-unreadable', actual: ((array)$response->getData())['error']);
	}//end testTheApplicableListDoesNotSwallowARefusal()

	/**
	 * The decision controller, over a given decision service.
	 *
	 * @param BeschikkingService $service The service mock.
	 *
	 * @return BeschikkingController The controller.
	 */
	private function decisionController(BeschikkingService $service): BeschikkingController {
		return new BeschikkingController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			decisionService: $service,
			userSession: $this->session(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			accessGuard: $this->createMock(originalClassName: \OCA\Dossiq\Service\Access\CaseAccessQuestion::class),
		);
	}//end decisionController()

	/**
	 * An unreadable mandate scheme answers 503, not 403 "insufficient mandaat".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAnUnreadableMandateSchemeAnswers503(): void {
		$service = $this->createMock(originalClassName: BeschikkingService::class);
		$service->method('akkoord')->willThrowException(
			new RefusedException(
				rule: 'mandaat-regeling-unreadable',
				sentence: 'The mandate scheme could not be read, so this approval cannot be checked right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			)
		);

		$response = $this->decisionController(service: $service)->akkoord('decision-1');
		$body = (array)$response->getData();

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: 'mandaat-regeling-unreadable', actual: $body['error']);
	}//end testAnUnreadableMandateSchemeAnswers503()

	/**
	 * A mandate that genuinely does not reach still answers 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAnInsufficientMandateStillAnswers403(): void {
		$service = $this->createMock(originalClassName: BeschikkingService::class);
		$service->method('akkoord')->willThrowException(new RuntimeException('mandaat_insufficient'));

		$response = $this->decisionController(service: $service)->akkoord('decision-1');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAnInsufficientMandateStillAnswers403()

	/**
	 * The tenant middleware, over a given authentication service.
	 *
	 * @param TenantAuthenticationService $auth The auth mock.
	 *
	 * @return MandateValidationMiddleware The middleware.
	 */
	private function mandateMiddleware(TenantAuthenticationService $auth): MandateValidationMiddleware {
		return new MandateValidationMiddleware(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $this->session(),
			context: $this->createMock(originalClassName: TenantContext::class),
			authService: $auth,
			tenantService: $this->createMock(originalClassName: TenantService::class),
			auditTrail: $this->createMock(originalClassName: \OCA\Dossiq\Service\TenantAuditTrailService::class),
		);
	}//end mandateMiddleware()

	/**
	 * A mandate matrix that could not be read leaves the middleware as 503.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAnUnreadableMandateMatrixAnswers503(): void {
		$middleware = $this->mandateMiddleware(auth: $this->createMock(originalClassName: TenantAuthenticationService::class));

		$response = $middleware->afterException(
			$this->createMock(originalClassName: Controller::class),
			'update',
			new RefusedException(
				rule: 'tenant-mandate-matrix-unreadable',
				sentence: 'The mandate matrix could not be read, so this action cannot be checked right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			)
		);
		$body = (array)$response->getData();

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: 'tenant-mandate-matrix-unreadable', actual: $body['error']);
		self::assertSame(expected: 'tenant_mandate_matrix_unreadable', actual: $body['code']);
	}//end testAnUnreadableMandateMatrixAnswers503()

	/**
	 * A mandate matrix that ran and denied still answers 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testADeniedMandateStillAnswers403(): void {
		$middleware = $this->mandateMiddleware(auth: $this->createMock(originalClassName: TenantAuthenticationService::class));

		$response = $middleware->afterException(
			$this->createMock(originalClassName: Controller::class),
			'update',
			new MandateDeniedException(message: 'Role reader is not authorised for action edit', code: 403)
		);

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testADeniedMandateStillAnswers403()

	/**
	 * The exception itself: rule, sentence, status and the code the UI reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testTheRefusalCarriesAllFourFacts(): void {
		$refusal = new RefusedException(
			rule: 'transition-conflict',
			sentence: 'Another change reached this case first. Reload it and try again.',
		);

		self::assertSame(expected: 'transition-conflict', actual: $refusal->getRule());
		self::assertSame(expected: 'transition_conflict', actual: $refusal->getMessage());
		self::assertSame(expected: 409, actual: $refusal->getStatus());
		self::assertStringContainsString(needle: 'Reload it', haystack: $refusal->getSentence());

		$indeterminate = new RefusedException(rule: 'x-unreadable', sentence: 'Could not tell.', status: RefusedException::STATUS_INDETERMINATE);
		self::assertSame(expected: 503, actual: $indeterminate->getStatus());
	}//end testTheRefusalCarriesAllFourFacts()
}//end class
