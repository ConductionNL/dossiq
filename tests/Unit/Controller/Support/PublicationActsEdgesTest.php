<?php

/**
 * PublicationActs edges: every refusal reason, the withdraw path, handler refusals and a failed run.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DisclosurePublicationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\HandlerActsAsSystemInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests the edges of the publication acts of a case's decision.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\PublicationActs::class)]
final class PublicationActsEdgesTest extends TestCase {

	/**
	 * Runs the act as the system.
	 *
	 * @var HandlerActsAsSystemInterface&MockObject
	 */
	private HandlerActsAsSystemInterface $handlerActs;

	/**
	 * Publishes and withdraws.
	 *
	 * @var DisclosurePublicationServiceInterface&MockObject
	 */
	private DisclosurePublicationServiceInterface $publications;

	/**
	 * The acts under test.
	 *
	 * @var PublicationActs
	 */
	private PublicationActs $acts;

	/**
	 * The caller.
	 *
	 * @var IUser&MockObject
	 */
	private IUser $user;

	/**
	 * Build the acts over an l10n that marks every sentence it translated.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->handlerActs = $this->createMock(originalClassName: HandlerActsAsSystemInterface::class);
		$this->publications = $this->createMock(originalClassName: DisclosurePublicationServiceInterface::class);
		$this->user = $this->createMock(originalClassName: IUser::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);

		$this->acts = new PublicationActs(handlerActs: $this->handlerActs, publicationService: $this->publications, l10n: $l10n);
	}//end setUp()

	/**
	 * Every refusal reason answers with its own status and its own translated sentence.
	 *
	 * @return array<string, array{0: string|null, 1: int, 2: string}>
	 */
	public static function refusalProvider(): array {
		return [
			'no woo decision' => ['no_woo_decision', Http::STATUS_CONFLICT, 'This case has no Woo decision yet. Assemble the decision first.'],
			'several woo decisions' => ['several_woo_decisions', Http::STATUS_CONFLICT, 'This case has more than one Woo decision. Publish one by its decision id.'],
			'pages unseen' => ['pages_unseen', Http::STATUS_CONFLICT, 'Publishing waits until every required page has been seen.'],
			'no publishable documents' => ['no_publishable_documents', Http::STATUS_CONFLICT, 'Nothing can be published yet: no document is assessed as public.'],
			'documents unreadable' => [
				'documents_unreadable',
				Http::STATUS_CONFLICT,
				'A document that may be made public could not be read, so nothing was published. Check its file on the case and try again.',
			],
			'no publication' => ['no_publication', Http::STATUS_CONFLICT, 'This decision has not been published.'],
			'opencatalogi not installed' => ['opencatalogi_not_installed', Http::STATUS_SERVICE_UNAVAILABLE, 'OpenCatalogi is not installed, so nothing can be published.'],
			'openregister unavailable' => ['openregister_unavailable', Http::STATUS_SERVICE_UNAVAILABLE, 'OpenRegister is not available.'],
			'delivered set not written' => [
				'delivered_set_not_written',
				Http::STATUS_SERVICE_UNAVAILABLE,
				'What would be delivered could not be recorded first, so nothing was published. Try again later.',
			],
			'opencatalogi api error' => ['opencatalogi_api_error', Http::STATUS_SERVICE_UNAVAILABLE, 'OpenCatalogi did not accept the publication. Try again later.'],
			'unknown reason' => ['something_else', Http::STATUS_CONFLICT, 'The publication could not be changed.'],
			'no reason at all' => [null, Http::STATUS_CONFLICT, 'The publication could not be changed.'],
		];
	}//end refusalProvider()

	/**
	 * A withdraw that the service refuses answers with the reason's status and sentence, keeping the service's answer.
	 *
	 * @param string|null $reason  The service's reason, or null when it gives none.
	 * @param int         $status  The status expected.
	 * @param string      $message The sentence expected, untranslated.
	 *
	 * @return void
	 */
	#[DataProvider('refusalProvider')]
	public function testARefusalAnswersWithItsStatusAndSentence(?string $reason, int $status, string $message): void {
		$answer = ['available' => false, 'extra' => 'kept'];
		if ($reason !== null) {
			$answer['reason'] = $reason;
		}

		$this->runsTheOperation();
		$this->publications->method('withdraw')->willReturn($answer);

		$response = $this->acts->requireHandlerToWithdraw(caseId: 'c-1', user: $this->user, decisionId: 'd-1');

		self::assertSame(expected: $status, actual: $response->getStatus());
		self::assertSame(expected: array_merge($answer, ['message' => 'T:' . $message]), actual: $response->getData());
	}//end testARefusalAnswersWithItsStatusAndSentence()

	/**
	 * A withdraw runs only at the published step, as the case's handler, with the decision and case passed through.
	 *
	 * @return void
	 */
	public function testAWithdrawRunsAtThePublishedStepAndAnswers200(): void {
		$this->handlerActs->expects($this->once())->method('run')
			->with('c-2', $this->identicalTo($this->user), 'wooPublicationStatus', ['published'], $this->isInstanceOf(\Closure::class))
			->willReturnCallback(static fn (string $caseId, IUser $user, string $field, array $stepIn, callable $operation): mixed => $operation());
		$this->publications->expects($this->never())->method('publish');
		$this->publications->expects($this->once())->method('withdraw')->with('d-2', 'c-2')
			->willReturn(['available' => true, 'publicationId' => 'p-9']);

		$response = $this->acts->requireHandlerToWithdraw(caseId: 'c-2', user: $this->user, decisionId: 'd-2');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['available' => true, 'publicationId' => 'p-9'], actual: $response->getData());
	}//end testAWithdrawRunsAtThePublishedStepAndAnswers200()

	/**
	 * A publish that went through answers 200 with the service's answer untouched; an empty decision id is passed on as ''.
	 *
	 * @return void
	 */
	public function testAPublishThatWentThroughAnswers200(): void {
		$this->runsTheOperation();
		$this->publications->expects($this->once())->method('publish')->with('c-3', '')
			->willReturn(['available' => true, 'reason' => 'ignored']);

		$response = $this->acts->requireHandlerToPublish(caseId: 'c-3', user: $this->user, decisionId: '');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['available' => true, 'reason' => 'ignored'], actual: $response->getData());
	}//end testAPublishThatWentThroughAnswers200()

	/**
	 * An `available` that is truthy but not true is still a refusal.
	 *
	 * @return void
	 */
	public function testOnlyAvailableTrueCountsAsDone(): void {
		$this->runsTheOperation();
		$this->publications->method('publish')->willReturn(['available' => 1, 'reason' => 'pages_unseen']);

		$response = $this->acts->requireHandlerToPublish(caseId: 'c-3', user: $this->user, decisionId: 'd-3');

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
	}//end testOnlyAvailableTrueCountsAsDone()

	/**
	 * A caller who is not the handler is told to claim the case, with the refusal's own status and rule.
	 *
	 * @return void
	 */
	public function testNotTheHandlerIsToldToClaimTheCase(): void {
		$this->handlerActs->method('run')->willThrowException(
			new RefusedException(rule: 'not-the-handler', sentence: 'x', status: RefusedException::STATUS_FORBIDDEN)
		);
		$this->publications->expects($this->never())->method('publish');

		$response = $this->acts->requireHandlerToPublish(caseId: 'c-4', user: $this->user, decisionId: 'd-4');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		self::assertSame(
			expected: ['message' => 'T:Claim this case first: only its handler can do this.', 'error' => 'not-the-handler'],
			actual: $response->getData()
		);
	}//end testNotTheHandlerIsToldToClaimTheCase()

	/**
	 * Any other refused rule is the wrong step, answered with that refusal's status.
	 *
	 * @return void
	 */
	public function testAnotherRefusedRuleIsTheWrongStep(): void {
		$this->handlerActs->method('run')->willThrowException(new RefusedException(rule: 'wrong-step', sentence: 'x'));

		$response = $this->acts->requireHandlerToWithdraw(caseId: 'c-5', user: $this->user, decisionId: 'd-5');

		self::assertSame(expected: RefusedException::STATUS_REFUSED, actual: $response->getStatus());
		self::assertSame(
			expected: ['message' => 'T:This case is not at the step where this can be done.', 'error' => 'wrong-step'],
			actual: $response->getData()
		);
	}//end testAnotherRefusedRuleIsTheWrongStep()

	/**
	 * Any other runtime failure is a 400 carrying its message.
	 *
	 * @return void
	 */
	public function testARuntimeFailureIs400WithItsMessage(): void {
		$this->runsTheOperation();
		$this->publications->method('publish')->willThrowException(new \RuntimeException('catalogue gone'));

		$response = $this->acts->requireHandlerToPublish(caseId: 'c-6', user: $this->user, decisionId: 'd-6');

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'catalogue gone'], actual: $response->getData());
	}//end testARuntimeFailureIs400WithItsMessage()

	/**
	 * Let the handler check pass and run the operation it is handed.
	 *
	 * @return void
	 */
	private function runsTheOperation(): void {
		$this->handlerActs->method('run')->willReturnCallback(
			static fn (string $caseId, IUser $user, string $field, array $stepIn, callable $operation): mixed => $operation()
		);
	}//end runsTheOperation()
}//end class
