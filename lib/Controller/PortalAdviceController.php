<?php

/**
 * Dossiq Portal Advice Controller
 *
 * The receiving end of the portal action `completeAdviceTask` (change
 * advice-onto-task, task 4.5b, design D7). An advisory body's portal account
 * opens its advice task in portaliq's task list; because the task names this
 * action in `metadata.completeVia`, portaliq shows the action's form with the
 * task uuid preset under `taskId` and forwards the answer here
 * server-to-server with a signed `X-Portal-Subject` assertion. The route is
 * public and CSRF-free because the caller is portaliq's backend: the
 * assertion is the authentication, and there is no session fallback.
 *
 * Order, fail-closed: verify (401), audience (403), then
 * ExternalAdviceCompletion, which checks the conclusion (422) and the task's
 * stored party reference against the assertion's subject (404) before it
 * completes the task.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/advice-onto-task/design.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\VerifiesPortalAssertions;
use OCA\Dossiq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Dossiq\Service\Advice\AdvicePortalParty;
use OCA\Dossiq\Service\Advice\ExternalAdviceCompletion;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;

/**
 * Completes the advice task of the advisory body portaliq vouches for.
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */
class PortalAdviceController extends Controller {
	use VerifiesPortalAssertions;

	/**
	 * The brute-force action a rejected assertion counts against.
	 */
	private const THROTTLE_ACTION = 'dossiq_portal_assertion';

	/**
	 * The portal audiences this action is offered to: an account made for a register object is a `supplier`.
	 *
	 * Protected, not private, like the verifier, throttler and logger: only the
	 * trait VerifiesPortalAssertions reads them, and the diff-scoped phpstan run
	 * does not analyse the trait, so it reported them unused.
	 */
	protected const AUDIENCES = ['supplier'];

	/**
	 * Constructor.
	 *
	 * @param string                           $appName   The app name.
	 * @param IRequest                         $request   The request.
	 * @param PortalAssertionVerifierInterface $verifier  Verifies portaliq's assertion.
	 * @param ExternalAdviceCompletion         $advice    Completes the external advice task.
	 * @param IThrottler                       $throttler Counts rejected assertions.
	 * @param LoggerInterface                  $logger    Logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		protected readonly PortalAssertionVerifierInterface $verifier,
		private readonly ExternalAdviceCompletion $advice,
		protected readonly IThrottler $throttler,
		protected readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Complete the advisory body's own advice task with its conclusion.
	 *
	 * @return JSONResponse 200 the task and conclusion; 401, 403, 400, 404, 409, 422 or 503 `{error}`.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[NoCSRFRequired]
	#[PublicPage]
	public function complete(): JSONResponse {
		$claims = $this->portalClaims();
		if (is_array($claims) === true) {
			$claims = $this->answer(claims: $claims);
		}

		return $claims;
	}//end complete()

	/**
	 * Complete the task for a verified subject, or refuse a document PHP did not receive whole.
	 *
	 * @param array<string, mixed> $claims The verified assertion claims.
	 *
	 * @return JSONResponse 200 the task and conclusion; 422 when the document failed to arrive, or the completion's refusal.
	 */
	private function answer(array $claims): JSONResponse {
		if (self::uploadFailed(uploaded: $this->request->getUploadedFile(AdvicePortalParty::DOCUMENT_FIELD)) === true) {
			return new JSONResponse(
				['error' => 'invalid', 'message' => 'The document did not arrive whole. Add it again.'],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$result = $this->advice->complete(claims: $claims, request: $this->answerRequest());
		return new JSONResponse($result['body'], $result['status']);
	}//end answer()

	/**
	 * Whether a part of the upload failed to arrive; a part without a file (UPLOAD_ERR_NO_FILE) is no document, not a failure.
	 *
	 * @param mixed $uploaded What `IRequest::getUploadedFile()` answered.
	 *
	 * @return bool True when a part failed.
	 */
	private static function uploadFailed(mixed $uploaded): bool {
		if (is_array($uploaded) === false || isset($uploaded['error']) === false) {
			return false;
		}

		foreach ((array)$uploaded['error'] as $error) {
			if (in_array((int)$error, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true) === false) {
				return true;
			}
		}

		return false;
	}//end uploadFailed()

	/**
	 * The forwarded answer: the task id, the conclusion, the explanation and the document.
	 *
	 * @return array<string, mixed> The request.
	 */
	private function answerRequest(): array {
		return [
			'taskId' => $this->request->getParam('taskId', ''),
			'conclusion' => $this->request->getParam('conclusion'),
			'comment' => $this->request->getParam('comment'),
			'files' => self::uploadEntries(uploaded: $this->request->getUploadedFile(AdvicePortalParty::DOCUMENT_FIELD)),
		];
	}//end answerRequest()

	/**
	 * The advice document portaliq forwarded, one upload or PHP's parallel-array shape, as a list of entries.
	 *
	 * @param mixed $uploaded What `IRequest::getUploadedFile()` answered.
	 *
	 * @return list<array{name: string, type: string, size: int, tmp_name: string}> The entries.
	 */
	private static function uploadEntries(mixed $uploaded): array {
		if (is_array($uploaded) === false || isset($uploaded['tmp_name']) === false) {
			return [];
		}

		// One upload: its parts are plain values, so wrap each in a list.
		if (is_array($uploaded['tmp_name']) === false) {
			$uploaded = array_map(static fn (mixed $part): array => [$part], $uploaded);
		}

		return array_map(
			static fn (int|string $key): array => self::uploadEntry(uploaded: $uploaded, key: $key),
			self::receivedKeys(uploaded: $uploaded)
		);
	}//end uploadEntries()

	/**
	 * The keys of the parts PHP received whole; a part without a file is dropped (a failed one is refused before this).
	 *
	 * @param array<string, mixed> $uploaded The upload, every part a list.
	 *
	 * @return list<int|string> The keys.
	 */
	private static function receivedKeys(array $uploaded): array {
		return array_values(
			array_filter(
				array_keys((array)$uploaded['tmp_name']),
				static fn (int|string $key): bool => ($uploaded['error'][$key] ?? UPLOAD_ERR_OK) === UPLOAD_ERR_OK
			)
		);
	}//end receivedKeys()

	/**
	 * One entry of PHP's parallel-array upload shape.
	 *
	 * @param array<string, mixed> $uploaded The upload, every part a list.
	 * @param int|string           $key      The entry's key.
	 *
	 * @return array{name: string, type: string, size: int, tmp_name: string} The entry.
	 */
	private static function uploadEntry(array $uploaded, int|string $key): array {
		return [
			'name' => basename((string)($uploaded['name'][$key] ?? '')),
			'type' => (string)($uploaded['type'][$key] ?? ''),
			'size' => (int)($uploaded['size'][$key] ?? 0),
			'tmp_name' => (string)($uploaded['tmp_name'][$key] ?? ''),
		];
	}//end uploadEntry()
}//end class
