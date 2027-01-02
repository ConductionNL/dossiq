<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\FileRequestServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PartyIndicatorReaderInterface;
use OCA\Dossiq\Kernel\Contracts\PersonLinkReaderInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Asks a party of a case for a file, and says who can be asked.
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-005-a-file-request-shall-be-addressed-to-a-party-of-the-case
 */
class FileRequestController extends Controller {

	/**
	 * @param IRequest $request The request.
	 * @param PersonLinkReaderInterface $people The people on the case.
	 * @param FileRequestServiceInterface $fileRequests Sends the request.
	 * @param PartyIndicatorReaderInterface $indicators What the parties' indicators refuse.
	 * @param CaseAccessQuestionInterface $access Whether this handler may see this case at all.
	 * @param IUserSession $userSession The signed-in handler.
	 */
	public function __construct(
		IRequest $request,
		private readonly PersonLinkReaderInterface $people,
		private readonly FileRequestServiceInterface $fileRequests,
		private readonly PartyIndicatorReaderInterface $indicators,
		private readonly CaseAccessQuestionInterface $access,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The parties of a case, each with whether a file can be requested from them.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse The parties.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-005-a-file-request-shall-be-addressed-to-a-party-of-the-case
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-an-indicator-on-a-party-is-surfaced-where-the-act-is-offered-req-role-013
	 */
	public function parties(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		// Who is on a case is as sensitive as the case: scope it to this
		// handler's own access rather than to being signed in at all.
		if ($this->access->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		$parties = [];
		foreach ($this->people->peopleOn(caseId: $caseId) as $person) {
			$parties[] = $this->partyEntry(person: $person);
		}

		return new JSONResponse(['parties' => $parties]);
	}//end parties()

	/**
	 * One party of a case as the ask dialog lists it.
	 *
	 * A party carrying a refuse-send indicator is listed and cannot be asked,
	 * the same way a party with no address is: a recipient list that is quietly
	 * shorter than the party list is a bug nobody can see.
	 *
	 * @param array<string,mixed> $person The party's link to the case.
	 *
	 * @return array<string,mixed>
	 */
	private function partyEntry(array $person): array {
		$email = $this->people->emailOf(link: $person);
		$refusal = $this->indicators->sendRefusalFor(
			partyUuid: $this->indicators->partyUuidOf(link: $person)
		);

		return [
			'id' => (string)($person['contactUid'] ?? ''),
			'name' => $this->people->nameOf(link: $person),
			'email' => $email,
			'role' => (string)($person['role'] ?? ''),
			'kind' => (string)($person['kind'] ?? 'contact'),
			'canBeAsked' => ($email !== '' && $refusal === null),
			// The indicator's own label, not a sentence: the dialog writes
			// the sentence, so it is translated in the reader's language
			// rather than in whichever one the request carried.
			'sendRefusal' => $refusal,
		];
	}//end partyEntry()

	/**
	 * Ask one party for a file.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $personId The party's uid.
	 * @param string $note What they are asked for.
	 * @param int $days How long the request stands.
	 *
	 * @return JSONResponse The recipient and the request.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-005-a-file-request-shall-be-addressed-to-a-party-of-the-case
	 */
	public function create(string $caseId, string $personId = '', string $note = '', int $days = 0): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		// Asking a party for a file shares this case's folder with them, so it
		// takes the same access as changing the case, and a handler who cannot
		// see the case is told it does not exist rather than that it does.
		if ($this->access->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		if (trim($personId) === '') {
			return new JSONResponse(['error' => 'Name the party to ask'], Http::STATUS_BAD_REQUEST);
		}

		return $this->sendRequest(caseId: $caseId, ask: ['personUid' => trim($personId), 'note' => trim($note), 'days' => $days]);
	}//end create()

	/**
	 * Send the file request; a refused request answers with the status its code names.
	 *
	 * @param string                                          $caseId The case uuid.
	 * @param array{personUid: string, note: string, days: int} $ask    Who is asked, for what, and for how long.
	 *
	 * @return JSONResponse The recipient and the request.
	 */
	private function sendRequest(string $caseId, array $ask): JSONResponse {
		try {
			$sent = $this->fileRequests->request(
				caseId: $caseId,
				personUid: $ask['personUid'],
				note: $ask['note'],
				days: $ask['days'],
			);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], $this->statusOf(code: (int)$e->getCode()));
		}

		return new JSONResponse($sent, Http::STATUS_CREATED);
	}//end sendRequest()

	/**
	 * A service code as an HTTP status.
	 *
	 * @param int $code The exception's code.
	 *
	 * @return int The status.
	 */
	private function statusOf(int $code): int {
		if (in_array($code, [400, 401, 403, 404, 422], true) === true) {
			return $code;
		}

		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end statusOf()
}//end class
