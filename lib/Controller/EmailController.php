<?php

/**
 * Dossiq Email Controller
 *
 * REST API for case email integration.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use Closure;
use OCA\Dossiq\Exception\RecipientOptedOutException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseEmailServiceInterface;
use OCA\Dossiq\Kernel\Contracts\OptOutGateInterface;
use OCA\Dossiq\Kernel\Contracts\OutboundStateInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller for case email operations.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class EmailController extends Controller {

	/**
	 * The categories a handler may pick in the case mail dialog.
	 */
	private const HANDLER_CATEGORIES = [OptOutGateInterface::CATEGORY_CASE_UPDATE, OptOutGateInterface::CATEGORY_BESLUIT];
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request
	 * @param CaseEmailServiceInterface $emailService The email service
	 * @param IUserSession $userSession The user session
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseEmailServiceInterface $emailService,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Send an email from case context.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse Send result
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function send(string $caseId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->guarded(send: fn (): JSONResponse => $this->sendComposed(caseId: $caseId));
	}//end send()

	/**
	 * Send the message the handler composed, in a category a handler may send.
	 *
	 * @param string $caseId The case.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function sendComposed(string $caseId): JSONResponse {
		$data = $this->readJsonBody();

		// A handler sends a case update or a besluit, nothing else.
		// statutory is for templates; marketing never comes from here.
		$category = (string)($data['category'] ?? OptOutGateInterface::CATEGORY_CASE_UPDATE);
		if (in_array($category, self::HANDLER_CATEGORIES, true) === false) {
			return new JSONResponse(['error' => 'invalid-category'], Http::STATUS_BAD_REQUEST);
		}

		$result = $this->emailService->sendEmail(
			$caseId,
			$data['to'] ?? '',
			$data['subject'] ?? '',
			$data['body'] ?? '',
			$data['attachments'] ?? [],
			$category,
		);
		return $this->answer(result: $result);
	}//end sendComposed()

	/**
	 * Run a send and answer its refusals: an opted-out recipient, a refused send, or a bad request.
	 *
	 * @param Closure(): JSONResponse $send The send.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function guarded(Closure $send): JSONResponse {
		try {
			return $send();
		} catch (RecipientOptedOutException $e) {
			return $this->refused(exception: $e);
		} catch (RefusedException $e) {
			return $this->refusedSend(exception: $e);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}//end try
	}//end guarded()

	/**
	 * Send email using a template.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse Send result
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function sendFromTemplate(string $caseId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->guarded(
			send: function () use ($caseId): JSONResponse {
				$data = $this->readJsonBody();

				return $this->answer(
					result: $this->emailService->sendFromTemplate(
						$caseId,
						$data['templateId'] ?? '',
						$data['to'] ?? '',
					)
				);
			}
		);
	}//end sendFromTemplate()

	/**
	 * Preview a template with case data.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse Resolved template preview
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $caseId is a URL segment of the
	 * route `/api/email/{caseId}/preview` and is bound positionally by the dispatcher.
	 * It is not read yet because the case-data lookup is still a stub (see the
	 * `// Would load from case.` marker below); the parameter cannot be dropped
	 * without changing the route.
	 *
	 * @no-admin-idor-exempt Reads NO case. The method renders the caller's OWN
	 * posted body against an EMPTY variable map — `$caseData = []` two lines
	 * down, and `$caseId` is never passed to anything — so the response is a
	 * pure function of the request payload and cannot disclose another user's
	 * data for any value of the id. The docblock above already records that the
	 * case-data lookup is still a stub. THIS EXEMPTION EXPIRES THE MOMENT THAT
	 * STUB IS FILLED IN: loading the case here makes it a per-object read and
	 * it must then take the same CaseAccessQuestion check as its siblings.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function preview(string $caseId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$data = $this->readJsonBody();
		$template = $data['body'] ?? '';
		$caseData = [];
		// Would load from case.
		$resolved = $this->emailService->resolveVariables($template, $caseData);
		$unresolved = $this->emailService->findUnresolvedVariables($template, $caseData);

		return new JSONResponse(
			[
				'resolved' => $resolved,
				'unresolved' => $unresolved,
			]
		);
	}//end preview()

	/**
	 * Get email templates for a case type.
	 *
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return JSONResponse List of templates
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Configuration catalogue of mail templates per case type: no case or personal data, open to every signed-in user by design.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function templates(string $caseTypeId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$templates = $this->emailService->getTemplatesForCaseType($caseTypeId);
		return new JSONResponse(['results' => $templates]);
	}//end templates()

	/**
	 * The answer to a mail integriq said may not go out: 409 with the code.
	 *
	 * @param RecipientOptedOutException $exception The refusal.
	 *
	 * @return JSONResponse The 409.
	 *
	 * @spec openspec/specs/case-message-opt-out/spec.md#requirement-case-mail-asks-integriq-before-it-is-sent-req-coo-001
	 */
	private function refused(RecipientOptedOutException $exception): JSONResponse {
		return new JSONResponse(
			['error' => $exception->getReasonCode(), 'message' => $exception->getMessage(), 'sent' => false],
			Http::STATUS_CONFLICT
		);
	}//end refused()

	/**
	 * Answer a send the Mail account took.
	 *
	 * A message the account took but could not send yet is queued there and
	 * recorded on the case; the caller still hears that sending is unavailable
	 * right now (503), never a plain 200 (REQ-IMF-11).
	 *
	 * @param array<string, mixed> $result The service's result.
	 *
	 * @return JSONResponse 200 when sent, 503 with `state: queued` when queued.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-outbound-mail-leaves-through-the-same-account-with-no-dossiq-credential-req-imf-11
	 */
	private function answer(array $result): JSONResponse {
		if (($result['state'] ?? OutboundStateInterface::SENT) === OutboundStateInterface::QUEUED) {
			return new JSONResponse(
				['error' => 'mail-account-unavailable', 'sent' => false] + $result,
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return new JSONResponse($result);
	}//end answer()

	/**
	 * Answer a send refused before it reached the Mail account.
	 *
	 * A sender-not-held refusal is 422, mail-account-unavailable is 503. No Mail or
	 * SMTP detail reaches the caller: the sentence is dossiq's own.
	 *
	 * @param RefusedException $exception The refusal.
	 *
	 * @return JSONResponse The refusal, with its rule as `error`.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-a-teams-mail-carries-that-teams-sender-identity-req-imf-12
	 */
	private function refusedSend(RefusedException $exception): JSONResponse {
		return new JSONResponse(
			['error' => $exception->getRule(), 'message' => $exception->getSentence(), 'sent' => false],
			$exception->getStatus()
		);
	}//end refusedSend()

	/**
	 * Read and decode the JSON request body.
	 *
	 * OCP\IRequest::getContent() is protected on the concrete OC request, so
	 * the raw payload is read from php://input instead.
	 *
	 * @return array<string, mixed> The decoded body, or an empty array when absent/invalid
	 */
	private function readJsonBody(): array {
		$content = (string)file_get_contents('php://input');
		if ($content === '') {
			return [];
		}

		$decoded = json_decode($content, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end readJsonBody()
}//end class
