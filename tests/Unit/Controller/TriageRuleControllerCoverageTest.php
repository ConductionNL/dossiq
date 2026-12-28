<?php

/**
 * TriageRuleController coverage tests
 *
 * Over a doubled rule set: no user, a conditions parameter that is not a
 * list, a refused apply, and the sentence every refusal rule answers with.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\TriageRuleController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\TriageRulesInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Coverage tests for TriageRuleController.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\TriageRuleController::class)]
class TriageRuleControllerCoverageTest extends TestCase {

	/**
	 * @var TriageRulesInterface&MockObject
	 */
	private TriageRulesInterface $rules;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rules = $this->createMock(originalClassName: TriageRulesInterface::class);
	}//end setUp()

	/**
	 * A controller with full access, or no user.
	 *
	 * @param bool                 $loggedIn Whether a user is logged in.
	 * @param array<string, mixed> $params   The request parameters.
	 *
	 * @return TriageRuleController
	 */
	private function controller(bool $loggedIn = true, array $params = []): TriageRuleController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($loggedIn === true ? $this->createMock(originalClassName: IUser::class) : null);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);
		$guard->method('allowsHandle')->willReturn(true);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TriageRuleController(
			request: $request,
			rules: $this->rules,
			caseAccessGuard: $guard,
			userSession: $session,
			l10n: $l10n,
		);
	}//end controller()

	/**
	 * Without a user the answer is 401 and the rules are not read.
	 *
	 * @return void
	 */
	public function testWithoutAUserIs401(): void {
		$this->rules->expects($this->never())->method('forCase');

		$response = $this->controller(loggedIn: false)->index(id: 'case-x');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not-authenticated'], actual: $response->getData());
	}//end testWithoutAUserIs401()

	/**
	 * A conditions parameter that is not a list is saved as an empty list, and active is a boolean.
	 *
	 * @return void
	 */
	public function testNonListConditionsAreSavedEmpty(): void {
		$this->rules->expects($this->once())
			->method('save')
			->with('case-x', ['name' => 'Nieuwsbrief', 'conditions' => [], 'active' => false])
			->willReturn(['id' => 'rule-1']);

		$response = $this->controller(params: ['name' => 'Nieuwsbrief', 'conditions' => 'domain', 'active' => 'false'])->create(id: 'case-x');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'rule-1'], actual: $response->getData());
	}//end testNonListConditionsAreSavedEmpty()

	/**
	 * Every refusal rule answers its own sentence, with the refusal's status, on apply.
	 *
	 * @param string $rule     The refusal rule.
	 * @param string $sentence The sentence it answers.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusedApplyAnswersItsSentence(string $rule, string $sentence): void {
		$this->rules->method('apply')->willThrowException(
			new RefusedException(rule: $rule, sentence: 'internal', status: RefusedException::STATUS_UNPROCESSABLE)
		);

		$response = $this->controller()->apply(id: 'case-x');

		$this->assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => $rule, 'message' => $sentence], actual: $response->getData());
	}//end testARefusedApplyAnswersItsSentence()

	/**
	 * The refusal rules and their sentences.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refusals(): array {
		return [
			'name required' => ['triage-rule-name-required', 'Give the rule a name.'],
			'name taken' => ['triage-rule-name-taken', 'Another rule of this case has that name.'],
			'effect' => ['triage-rule-effect-required', 'Choose whether the rule marks documents in scope or out of scope.'],
			'condition required' => ['triage-rule-condition-required', 'Give the rule at least one condition, or it would mark every document.'],
			'condition unknown' => ['triage-rule-condition-unknown', 'A rule can ask for custodian, source system, file type, a date range, sender domain, or text in the document.'],
			'date' => ['triage-rule-date-invalid', 'Give the dates of a rule as a day, month and year.'],
			'unknown rule' => ['triage-rule-unknown', 'This case has no such rule.'],
			'anything else' => ['triage-rules-unavailable', 'The triage rules cannot be stored or applied, so nothing was marked.'],
		];
	}//end refusals()
}//end class
