<?php

/**
 * Dossiq Portal Woo Request Controller
 *
 * The receiving end of the portal action `startWooVerzoek` (hydra
 * woo-citizen-journey C5). portaliq forwards the resident's form here
 * server-to-server with a signed `X-Portal-Subject` assertion. The route is
 * public and CSRF-free because the caller is portaliq's backend, not a
 * browser: the assertion IS the authentication, and there is no Nextcloud
 * session fallback, so there is one auth path.
 *
 * Order, fail-closed: verify (401), audience (403), then the intake, which
 * validates (400) and checks the dossier is the resident's (404). The
 * resident comes from the verified `sub` claim only; a `subjectRef` or
 * `origin` in the body is never read.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\SubmissionMadeOnce;
use OCA\Dossiq\Controller\Support\VerifiesPortalAssertions;
use OCA\Dossiq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Dossiq\Disclosure\DisclosureRequestRefused;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\L10N\IFactory;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;

/**
 * Starts a Woo request for the resident portaliq vouches for.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
 */
class PortalWooRequestController extends Controller {
	use VerifiesPortalAssertions;

	/**
	 * The brute-force action a rejected assertion counts against.
	 */
	private const THROTTLE_ACTION = 'dossiq_portal_assertion';

	/**
	 * The portal audiences this action is offered to (DigiD arrives as client).
	 */
	private const AUDIENCES = ['citizen', 'client', 'business'];

	/**
	 * The form fields the action forwards.
	 */
	private const FIELDS = [
		'collectionId',
		'onderwerp',
		'omschrijving',
		'periodeVan',
		'periodeTot',
		// The answers of steps 2 and 3 (site-woo-request-in-steps). A field
		// that is not on this list never reaches the intake, whatever the
		// browser sends, which is why the new ones have to be named here as
		// well as in the action.
		'documentSoorten',
		'toelichting',
		'verzoekerNaam',
		'verzoekerEmail',
		'verzoekerType',
	];

	/**
	 * The status each refusal answers with.
	 */
	private const STATUS = [
		DisclosureRequestRefused::INVALID => Http::STATUS_BAD_REQUEST,
		DisclosureRequestRefused::NOT_FOUND => Http::STATUS_NOT_FOUND,
		DisclosureRequestRefused::UNAVAILABLE => Http::STATUS_SERVICE_UNAVAILABLE,
	];

	/**
	 * Constructor.
	 *
	 * @param string                           $appName     The app name.
	 * @param IRequest                         $request     The request.
	 * @param PortalAssertionVerifierInterface $verifier    Verifies portaliq's assertion.
	 * @param SubmissionMadeOnce               $submissions Opens the case through the one creation path, once
	 *                                                      per submission key (REQ-PSM-001).
	 * @param IThrottler                       $throttler   Counts rejected assertions.
	 * @param LoggerInterface                  $logger      Logger.
	 * @param IFactory|null                    $l10n        Gives the translator a refusal is worded in.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly SubmissionMadeOnce $submissions,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
		private readonly ?IFactory $l10n = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Start a Woo request from the portal.
	 *
	 * @return JSONResponse 201 `{caseId, caseUrl}`, also for a resend with the same submission key;
	 *                      409 `submission_processing` while the first send is busy; 401, 403, 400,
	 *                      404 or 503 `{error, message}`.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
	 * @spec openspec/changes/archive/2026-11-28-portal-submission-is-made-once/specs/portal-contribution/spec.md#requirement-a-repeated-portal-submission-returns-the-first-ones-answer-req-psm-001
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function start(): JSONResponse {
		$claims = $this->portalClaims();
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		$request = $this->intakeRequest(claims: $claims);

		// ONE CASE PER SUBMISSION. A resend with the key of a send that made a
		// case gets that case back; one that comes while the first is still
		// being made hears so, instead of making a second (REQ-PSM-001).
		$key = $this->submissions->key(request: $this->request);
		$replay = $this->submissions->replay(subjectRef: $request['subjectRef'], key: $key);
		if ($replay !== null) {
			return $replay;
		}

		return $this->open(request: $request, key: $key);
	}//end start()

	/**
	 * What the intake reads: the resident, the branch and the audience (how
	 * they logged in) from the verified assertion only, the whitelisted
	 * fields from the body.
	 *
	 * @param array<string, mixed> $claims The verified assertion.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
	 * @spec openspec/specs/requester-identified-at-intake/spec.md#requirement-a-portal-intake-records-how-the-requester-logged-in-and-where
	 */
	private function intakeRequest(array $claims): array {
		$request = ['subjectRef' => (string)$claims['sub']];
		// The branch a company session is restricted to comes from the signed
		// assertion only, like the subject; a branch in the body is never read
		// (portal-case-list-declarations D3).
		$branch = trim((string)($claims['branch'] ?? ''));
		if ($branch !== '') {
			$request['branch'] = $branch;
		}

		foreach (self::FIELDS as $field) {
			$request[$field] = $this->request->getParam($field);
		}

		$request['origin'] = 'portal';
		$request['originReference'] = null;
		$request['audience'] = (string)($claims['audience'] ?? '');

		return $request;
	}//end intakeRequest()

	/**
	 * Open the case, keep its answer for a resend, and let the key go when nothing was made.
	 *
	 * @param array<string, mixed> $request What the intake reads.
	 * @param string               $key     The key, or ''.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-28-portal-submission-is-made-once/specs/portal-contribution/spec.md#requirement-a-repeated-portal-submission-returns-the-first-ones-answer-req-psm-001
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function open(array $request, string $key): JSONResponse {
		try {
			$answer = $this->submissions->open(request: $request, key: $key);
		} catch (DisclosureRequestRefused $refused) {
			return new JSONResponse(
				$this->refusalBody(refused: $refused),
				(self::STATUS[$refused->getReason()] ?? Http::STATUS_BAD_REQUEST)
			);
		}

		return new JSONResponse($answer, Http::STATUS_CREATED);
	}//end open()

	/**
	 * The answer to a refused request: the reason as a code, the sentence in
	 * the resident's language, and that sentence under the field it is about.
	 *
	 * Portaliq puts an `errors` entry on the field of that name and lists it
	 * in the form's error summary (site-action-forms), so the resident reads
	 * which answer to change instead of "Niet alles is goed ingevuld".
	 *
	 * @param DisclosureRequestRefused $refused The refusal.
	 *
	 * @return array<string, mixed> The body.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-a-refused-woo-request-names-the-field-in-the-residents-language-req-wdi-002
	 */
	private function refusalBody(DisclosureRequestRefused $refused): array {
		$sentence = $refused->getDetail();
		if ($sentence !== '' && $this->l10n !== null) {
			$sentence = (string)$this->l10n->get($this->appName, $this->readerLanguage())->t($sentence);
		}

		$body = ['error' => $refused->getReason(), 'message' => $sentence];
		if ($refused->getField() !== '') {
			$body['errors'] = [$refused->getField() => $sentence];
		}

		return $body;
	}//end refusalBody()

	/**
	 * The language a refusal is worded in.
	 *
	 * The route has no signed-in user, so there is no user language to
	 * follow. English when the forwarded request asks for it first, Dutch
	 * otherwise: the portal a resident files through speaks Dutch.
	 *
	 * @return string The language code.
	 */
	private function readerLanguage(): string {
		$asked = strtolower(trim((string)$this->request->getHeader('Accept-Language')));
		if (str_starts_with($asked, 'en') === true) {
			return 'en';
		}

		return 'nl';
	}//end readerLanguage()
}//end class
