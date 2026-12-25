<?php

/**
 * Dossiq Advice Portal Party.
 *
 * Addresses an advice task to the portal account of the advisory body asked,
 * when that body holds one (advice-onto-task 4.5b, design D7).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
use OCA\Dossiq\Portal\PortalTaskSeam;

/**
 * Turns a built advice task into the portal task of an advisory body's portal account.
 *
 * The task gets the shape the external inspection run uses: performer type
 * `external`, `party:<subjectRef>` as assignee, and dossiq's portal action in
 * `metadata.completeVia`. A body that is unknown, inactive or holds no usable
 * `portalSubject` leaves the task as it was, so its answer keeps coming in
 * through the case link (REQ-ADV-TASK-07).
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */
class AdvicePortalParty {

	/**
	 * OpenRegister's prefix for a party acting through the portal.
	 *
	 * @var string
	 */
	public const PARTY_PREFIX = 'party:';

	/**
	 * The portal action an advisory body's portal account completes its advice task with.
	 *
	 * @var string
	 */
	public const ACTION = 'completeAdviceTask';

	/**
	 * The multipart field the advice document comes in under.
	 *
	 * @var string
	 */
	public const DOCUMENT_FIELD = 'adviesdocument';

	/**
	 * The largest advice document accepted, in bytes (10 MB).
	 *
	 * @var integer
	 */
	public const DOCUMENT_MAX_BYTES = 10485760;

	/**
	 * What OpenRegister accepts as the advice task's evidence: one optional PDF.
	 *
	 * @var array<string, mixed>
	 */
	public const UPLOAD = [
		'required' => false,
		'maxFiles' => 1,
		'acceptedTypes' => ['application/pdf'],
		'maxSizeBytes' => self::DOCUMENT_MAX_BYTES,
	];

	/**
	 * Constructor.
	 *
	 * @param AdvisoryBodyServiceInterface|null $bodies The advisory bodies; none wired keeps every task as built.
	 */
	public function __construct(
		private readonly ?AdvisoryBodyServiceInterface $bodies = null,
	) {
	}//end __construct()

	/**
	 * The built task, addressed to the body's portal account when it holds one.
	 *
	 * @param array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string} $built  The built task.
	 * @param string                                                                                         $bodyId The advisory body's uuid.
	 *
	 * @return array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string}
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function address(array $built, string $bodyId): array {
		$subject = $this->subjectOf(bodyId: $bodyId);
		if ($subject === null) {
			return $built;
		}

		$party = self::PARTY_PREFIX . $subject;
		$built['task']['performerType']      = 'external';
		$built['task']['assignee']           = $party;
		$built['metadata']['completeVia']    = ['app' => 'dossiq', 'action' => self::ACTION];
		$built['metadata']['partyReference'] = $party;
		$built['metadata']['upload']         = self::UPLOAD;

		return $built;
	}//end address()

	/**
	 * The portal account of an active advisory body, or null when it holds none.
	 *
	 * @param string $bodyId The advisory body's uuid.
	 *
	 * @return string|null The subject reference: non-empty, no whitespace, not over-long.
	 */
	private function subjectOf(string $bodyId): ?string {
		$body = $this->activeBody(bodyId: trim($bodyId));
		if ($body === null) {
			return null;
		}

		return (new PortalTaskSeam())->subjectRef(value: (string)($body['portalSubject'] ?? ''));
	}//end subjectOf()

	/**
	 * The advisory body, when it exists and is active.
	 *
	 * @param string $bodyId The advisory body's uuid.
	 *
	 * @return array<string, mixed>|null The body.
	 */
	private function activeBody(string $bodyId): ?array {
		if ($bodyId === '' || $this->bodies === null) {
			return null;
		}

		$body = $this->bodies->findById(id: $bodyId);
		if ($body === null || ($body['active'] ?? true) === false) {
			return null;
		}

		return $body;
	}//end activeBody()
}//end class
