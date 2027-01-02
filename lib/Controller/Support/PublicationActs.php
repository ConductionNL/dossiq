<?php

/**
 * Dossiq PublicationActs
 *
 * Publishes or withdraws a case's decision as the system, for its handler, and answers each refusal.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use Closure;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\HandlerActsAsSystemInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosurePublicationServiceInterface;
use OCA\Dossiq\Service\Cases\HandlerAct;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IUser;

/**
 * The publication acts of a case's decision.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class PublicationActs {

	/**
	 * Constructor.
	 *
	 * @param HandlerActsAsSystemInterface   $handlerActs        Runs a publish or withdraw as the system, for the
	 *        case's handler at the publication step.
	 * @param DisclosurePublicationServiceInterface $publicationService Publishes and withdraws through OpenCatalogi.
	 * @param IL10N                          $l10n               Translations for the refusal a header action shows.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly HandlerActsAsSystemInterface $handlerActs,
		private readonly DisclosurePublicationServiceInterface $publicationService,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Publish the case's decision as its handler, at the ready or published step.
	 *
	 * Without a decision id the service uses the case's one Woo decision (design D-1), so a
	 * header action that knows only the case can publish.
	 *
	 * @param string $caseId     The case.
	 * @param IUser  $user       The caller.
	 * @param string $decisionId The decision, or ''.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function requireHandlerToPublish(string $caseId, IUser $user, string $decisionId): JSONResponse {
		return $this->requireHandlerAndRun(
			caseId: $caseId,
			user: $user,
			decisionId: $decisionId,
			act: [
				'stepIn' => ['ready', 'published'],
				'operation' => fn (string $decisionId): array => $this->publicationService->publish(caseId: $caseId, decisionId: $decisionId),
			],
		);
	}//end requireHandlerToPublish()

	/**
	 * Withdraw the case's published decision as its handler.
	 *
	 * @param string $caseId     The case.
	 * @param IUser  $user       The caller.
	 * @param string $decisionId The decision, or ''.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function requireHandlerToWithdraw(string $caseId, IUser $user, string $decisionId): JSONResponse {
		return $this->requireHandlerAndRun(
			caseId: $caseId,
			user: $user,
			decisionId: $decisionId,
			act: [
				'stepIn' => ['published'],
				'operation' => fn (string $decisionId): array => $this->publicationService->withdraw(decisionId: $decisionId, caseId: $caseId),
			],
		);
	}//end requireHandlerToWithdraw()

	/**
	 * Run a publish or a withdraw as the system for the case's handler at the publication step.
	 *
	 * The caller must be the case's handler: anyone else is refused with the handler rule.
	 *
	 * @param string                                          $caseId     The case.
	 * @param IUser                                           $user       The caller.
	 * @param string                                          $decisionId The decision, or '' for the case's one decision.
	 * @param array{stepIn: list<string>, operation: Closure} $act        The steps it may run in, and the operation.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	private function requireHandlerAndRun(string $caseId, IUser $user, string $decisionId, array $act): JSONResponse {
		try {
			// The handler decides; dossiq writes the publication, which the
			// handler holds no create on in OpenCatalogi.
			$result = $this->handlerActs->run(
				act: new HandlerAct(caseId: $caseId, user: $user, stepField: 'wooPublicationStatus', stepIn: $act['stepIn']),
				operation: fn (): array => $act['operation']($decisionId),
			);
			return $this->publicationResponse(result: $result);
		} catch (RefusedException $e) {
			return $this->handlerRefusal(e: $e);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end requireHandlerAndRun()

	/**
	 * The service's answer as a response: 200 when it went through, the
	 * refusal's status and sentence when it did not.
	 *
	 * @param array<string, mixed> $result The service's answer.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
	 */
	private function publicationResponse(array $result): JSONResponse {
		if (($result['available'] ?? false) === true) {
			return new JSONResponse($result);
		}

		$refusal = $this->refusal(reason: (string)($result['reason'] ?? ''));
		$result['message'] = $refusal[1];

		return new JSONResponse($result, $refusal[0]);
	}//end publicationResponse()

	/**
	 * The status a publish or withdraw refusal answers with, and the sentence
	 * the header action shows in the user's language (it reads `message` from
	 * a non-2xx answer). Each sentence is a literal inside `t()`, so the
	 * translation tooling finds it.
	 *
	 * @param string $reason The service's refusal reason.
	 *
	 * @return array{0: int, 1: string}
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-action-shows-only-to-whoever-may-publish-and-says-what-happened-req-wpi-009
	 */
	private function refusal(string $reason): array {
		return match ($reason) {
			'no_woo_decision' => [Http::STATUS_CONFLICT, $this->l10n->t('This case has no Woo decision yet. Assemble the decision first.')],
			'several_woo_decisions' => [Http::STATUS_CONFLICT, $this->l10n->t('This case has more than one Woo decision. Publish one by its decision id.')],
			'pages_unseen' => [Http::STATUS_CONFLICT, $this->l10n->t('Publishing waits until every required page has been seen.')],
			'no_publishable_documents' => [Http::STATUS_CONFLICT, $this->l10n->t('Nothing can be published yet: no document is assessed as public.')],
			'documents_unreadable' => [
				Http::STATUS_CONFLICT,
				$this->l10n->t('A document that may be made public could not be read, so nothing was published. Check its file on the case and try again.'),
			],
			'no_publication' => [Http::STATUS_CONFLICT, $this->l10n->t('This decision has not been published.')],
			'opencatalogi_not_installed' => [Http::STATUS_SERVICE_UNAVAILABLE, $this->l10n->t('OpenCatalogi is not installed, so nothing can be published.')],
			'openregister_unavailable' => [Http::STATUS_SERVICE_UNAVAILABLE, $this->l10n->t('OpenRegister is not available.')],
			'delivered_set_not_written' => [
				Http::STATUS_SERVICE_UNAVAILABLE,
				$this->l10n->t('What would be delivered could not be recorded first, so nothing was published. Try again later.'),
			],
			'opencatalogi_api_error' => [Http::STATUS_SERVICE_UNAVAILABLE, $this->l10n->t('OpenCatalogi did not accept the publication. Try again later.')],
			default => [Http::STATUS_CONFLICT, $this->l10n->t('The publication could not be changed.')],
		};
	}//end refusal()

	/**
	 * A refused handler check, in the user's language.
	 *
	 * @param RefusedException $e The refusal.
	 *
	 * @return JSONResponse `{message, error}` with the refusal's own status.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function handlerRefusal(RefusedException $e): JSONResponse {
		$message = match ($e->getRule()) {
			'not-the-handler' => $this->l10n->t('Claim this case first: only its handler can do this.'),
			default => $this->l10n->t('This case is not at the step where this can be done.'),
		};

		return new JSONResponse(['message' => $message, 'error' => $e->getRule()], $e->getStatus());
	}//end handlerRefusal()
}//end class
