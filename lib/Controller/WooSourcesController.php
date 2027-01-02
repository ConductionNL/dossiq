<?php

/**
 * Dossiq Woo sources controller
 *
 * Gather documents on a Woo case (woo-requests-gather-documents-from-sources,
 * design D-2 and D-3): which sources there are, a search of integriq's
 * Microsoft 365 connection, and adding picked results to the case. The two
 * platform sources (files, cases) are searched by the dialog itself through
 * Nextcloud's unified search, per ADR-022, so they have no search endpoint
 * here.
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
 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionQueriesInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureGatherAddInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSearchPlansInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSourcesInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The three Gather documents endpoints, each behind a per-case guard.
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
 */
class WooSourcesController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string          $appName     The app name.
	 * @param IRequest        $request     The request.
	 * @param DisclosureSourcesInterface      $sources     The sources, and integriq's search.
	 * @param DisclosureGatherAddInterface    $gatherAdd   Adds picks to the case.
	 * @param CaseAccessQuestionInterface $accessGuard Per-case read and change access, failing closed.
	 * @param IUserSession    $userSession The caller.
	 * @param IL10N           $l10n        Refusal sentences.
	 * @param DisclosureSearchPlansInterface  $plans       The recorded search plan collection waits for (woo-request-corpus-collection).
	 * @param DisclosureCollectionQueriesInterface $queries Stores every search as a query someone else can re-run.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DisclosureSourcesInterface $sources,
		private readonly DisclosureGatherAddInterface $gatherAdd,
		private readonly CaseAccessQuestionInterface $accessGuard,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
		private readonly DisclosureSearchPlansInterface $plans,
		private readonly DisclosureCollectionQueriesInterface $queries,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The sources a handler can search from this case, each with whether it can answer now.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse `{sources}`, or 401/403.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->accessGuard->allowsRead(caseId: $id, user: $user) === false) {
			return $this->forbidden();
		}

		return new JSONResponse(['sources' => $this->sources->list()]);
	}//end index()

	/**
	 * Search integriq's connection; the platform sources are searched by the dialog directly.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse `{source, rows, remaining, notices}`, or a refusal.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	#[NoAdminRequired]
	public function search(string $id): JSONResponse {
		$user = $this->changer(caseId: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		if ($this->plans->recorded(caseId: $id) === null) {
			return $this->noPlan();
		}

		$search = $this->requestedSearch(caseId: $id, user: $user);
		$refusal = $this->searchRefusal(search: $search);
		if ($refusal !== null) {
			return $refusal;
		}

		$answer = $this->sources->searchMicrosoft365(terms: $search->terms, from: $search->from, to: $search->until, userId: $search->userId);
		if ($answer['refusal'] !== '') {
			return new JSONResponse(
				['error' => $answer['refusal'], 'message' => $this->l10n->t('SharePoint, Teams and mail cannot be searched now.')],
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return $this->searchAnswer(search: $search, answer: $answer);
	}//end search()

	/**
	 * The search the request asks for.
	 *
	 * @param string $caseId The Woo case.
	 * @param IUser  $user   Who searches.
	 *
	 * @return WooSourceSearch
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	private function requestedSearch(string $caseId, IUser $user): WooSourceSearch {
		$search = new WooSourceSearch();
		$search->caseId = $caseId;
		$search->source = (string)$this->request->getParam('source', '');
		$search->terms = trim((string)$this->request->getParam('terms', ''));
		$search->from = $this->dateParam(name: 'from');
		$search->until = $this->dateParam(name: 'to');
		$search->userId = $user->getUID();

		return $search;
	}//end requestedSearch()

	/**
	 * Refuse a search of a source searched elsewhere, or a search for nothing.
	 *
	 * @param WooSourceSearch $search The search.
	 *
	 * @return JSONResponse|null The 400, or null when the search may run.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	private function searchRefusal(WooSourceSearch $search): ?JSONResponse {
		if ($search->source !== DisclosureSourcesInterface::SOURCE_MICROSOFT365) {
			return new JSONResponse(
				['error' => 'unsupported_source', 'message' => $this->l10n->t('This source is searched through the Nextcloud search, not here.')],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($search->terms === '') {
			return new JSONResponse(['error' => 'terms_required', 'message' => $this->l10n->t('Enter what to search for.')], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end searchRefusal()

	/**
	 * Record the search on the case and answer its rows.
	 *
	 * @param WooSourceSearch      $search The search.
	 * @param array<string, mixed> $answer The source's answer: rows, remaining and notices.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	private function searchAnswer(WooSourceSearch $search, array $answer): JSONResponse {
		$query = $this->queries->store(
			caseId: $search->caseId,
			search: [
				'source' => $search->source,
				'terms' => $search->terms,
				'periodFrom' => (string)$search->from,
				'periodTo' => (string)$search->until,
				'resultKeys' => array_column($answer['rows'], 'key'),
			],
			userId: $search->userId,
		);

		return new JSONResponse(
			[
				'source' => $search->source,
				'queryId' => (string)($query['id'] ?? ''),
				'rows' => $answer['rows'],
				'remaining' => $answer['remaining'],
				'notices' => $answer['notices'],
			]
		);
	}//end searchAnswer()

	/**
	 * Add picked results to the case, each pick answered on its own.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse `{results, added, excluded, refused}`: 200 when at least one was added or recorded as
	 *         an exclusion, 422 when none was, 409 while the case has no recorded search plan.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-picked-results-become-documents-on-the-case-req-woo-013
	 */
	#[NoAdminRequired]
	public function add(string $id): JSONResponse {
		$user = $this->changer(caseId: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$plan = $this->plans->recorded(caseId: $id);
		if ($plan === null) {
			return $this->noPlan();
		}

		$picks = $this->requestedPicks();
		if ($picks === null) {
			return new JSONResponse(['error' => 'picks_required', 'message' => $this->l10n->t('Pick at least one result to add.')], Http::STATUS_BAD_REQUEST);
		}

		$results = $this->gatherAdd->addPicks(
			picks: array_values($picks),
			plan: ['user' => $user] + $this->addContext(caseId: $id, plan: $plan)
		);

		return $this->addAnswer(results: $results);
	}//end add()

	/**
	 * The case, search terms and custodians the picks are added under.
	 *
	 * @param string       $caseId The case uuid.
	 * @param array<mixed> $plan   The case's recorded search plan.
	 *
	 * @return array{caseId: string, terms: string, custodians: array<mixed>}
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-picked-results-become-documents-on-the-case-req-woo-013
	 */
	private function addContext(string $caseId, array $plan): array {
		return [
			'caseId' => $caseId,
			'terms' => trim((string)$this->request->getParam('terms', '')),
			'custodians' => $this->plans->custodianNames(plan: $plan),
		];
	}//end addContext()

	/**
	 * The results the handler picked, or null when they picked none.
	 *
	 * @return array<mixed>|null
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	private function requestedPicks(): ?array {
		$picks = $this->request->getParam('picks', []);
		if (is_string($picks) === true) {
			$picks = (json_decode($picks, true) ?? []);
		}

		if (is_array($picks) === false || $picks === []) {
			return null;
		}

		return $picks;
	}//end requestedPicks()

	/**
	 * Answer each pick; a 422 when none was added or excluded.
	 *
	 * @param array<int, array<string, mixed>> $results Each pick's result.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-a-handler-searches-the-organisations-sources-from-a-woo-case-req-woo-012
	 */
	private function addAnswer(array $results): JSONResponse {
		$counts = array_count_values(array_column($results, 'status'));
		$added = ($counts['added'] ?? 0);
		$excluded = ($counts['excluded'] ?? 0);

		$status = Http::STATUS_OK;
		if (($added + $excluded) === 0) {
			$status = Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		return new JSONResponse(['results' => $results, 'added' => $added, 'excluded' => $excluded, 'refused' => ($counts['refused'] ?? 0)], $status);
	}//end addAnswer()

	/**
	 * The caller when they may change the case, otherwise the refusal to answer.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return IUser|JSONResponse The caller, or 401/403.
	 */
	private function changer(string $caseId): IUser|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->accessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
			return $this->forbidden();
		}

		return $user;
	}//end changer()

	/**
	 * A date parameter as Y-m-d, or null when absent or not a date.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The date.
	 */
	private function dateParam(string $name): ?string {
		$value = trim((string)$this->request->getParam($name, ''));
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
			return null;
		}

		return $value;
	}//end dateParam()

	/**
	 * The answer while the case has no recorded search plan (REQ-WRC-001).
	 *
	 * @return JSONResponse 409.
	 */
	private function noPlan(): JSONResponse {
		$message = $this->l10n->t('Record the search plan before collecting');

		return new JSONResponse(['error' => 'no_search_plan', 'message' => $message], Http::STATUS_CONFLICT);
	}//end noPlan()

	/**
	 * The answer for a caller without access to the case.
	 *
	 * @return JSONResponse 403.
	 */
	private function forbidden(): JSONResponse {
		return new JSONResponse(['error' => 'forbidden', 'message' => $this->l10n->t('You do not have access to this case.')], Http::STATUS_FORBIDDEN);
	}//end forbidden()
}//end class
