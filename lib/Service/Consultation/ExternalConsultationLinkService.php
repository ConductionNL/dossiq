<?php

/**
 * Dossiq external consultation links.
 *
 * An advisory body outside the organisation is asked for advice on a case, and
 * answers without an account. Until now dossiq offered them a token page that
 * nobody could reach: `AdvisoryBodyService` records in its own source that
 * `issueSecureToken()` was deleted because it had no caller, so the read half
 * served a token nothing had ever minted.
 *
 * The body now receives an OpenRegister access link over the case
 * (openregister#3817) declaring reading and commenting. Their advice is a
 * comment written as the link, `link:<uuid>` on the audit trail, and the
 * handler collects it onto the consultation and names the verdict it carries.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Kernel\Contracts\ExternalConsultationLinkServiceInterface;
use OCA\Dossiq\Service\CaseSharingService;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\Sharing\CaseLinkShares;
use OCA\Dossiq\Service\Sharing\OpenRegisterSharingGateway;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * Invites an external advisory body over a case access link, and collects the
 * comment it writes back onto the consultation.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
 */
class ExternalConsultationLinkService implements ExternalConsultationLinkServiceInterface {
	/**
	 * The actor type OpenRegister writes on a comment made through a link.
	 *
	 * Mirrors `OCA\OpenRegister\Service\Sharing\AccessLinkActs::LINK_ACTOR_TYPE`.
	 *
	 * @var string
	 */
	public const LINK_ACTOR_TYPE = 'openregister_links';

	/**
	 * How many of the case's comments to read when collecting advice.
	 *
	 * @var int
	 */
	private const NOTE_WINDOW = 200;

	/**
	 * Constructor.
	 *
	 * @param ConsultationService $consultations The consultation service.
	 * @param CaseSharingService $shares The case sharing service.
	 * @param CaseLinkShares $linkShares The share records the links are stored on.
	 * @param OpenRegisterSharingGateway $gateway Resolves the OpenRegister services.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly ConsultationService $consultations,
		private readonly CaseSharingService $shares,
		private readonly CaseLinkShares $linkShares,
		private readonly OpenRegisterSharingGateway $gateway,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Invite the advisory body on a consultation, over a case access link.
	 *
	 * The link expires on the consultation's own deadline, so an advisory
	 * body that misses it loses the link rather than keeping the case open
	 * indefinitely.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $userId The handler inviting them.
	 * @param string|null $password An optional password, checked at use.
	 *
	 * @return array<string, mixed> The share, the address to send (`responseUrl`) and the message that carries it.
	 *
	 * @throws RuntimeException When the consultation cannot carry a link.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	#[Override]
	public function invite(string $consultationId, string $userId, ?string $password = null): array {
		[$consultation, $caseId, $body] = $this->invitable(consultationId: $consultationId);

		$invite = ['consultation' => $consultation, 'consultationId' => $consultationId, 'body' => $body, 'caseId' => $caseId];

		return $this->invited(share: $this->mintedLink(invite: $invite, minter: ['userId' => $userId, 'password' => $password]), invite: $invite);
	}//end invite()

	/**
	 * Mint the read-and-comment link on the case for the advisory body, until the consultation's deadline.
	 *
	 * @param array<string, mixed>                         $invite The `consultation`, its `consultationId`, the advisory `body` and the `caseId`.
	 * @param array{userId: string, password: string|null} $minter The `userId` minting it and the link's `password`, or null.
	 *
	 * @return array<string, mixed> What minting the link answered.
	 */
	private function mintedLink(array $invite, array $minter): array {
		return $this->shares->createTokenShare(request: $this->linkRequest(invite: $invite, minter: $minter));
	}//end mintedLink()

	/**
	 * The read-and-comment link to mint for the advisory body, as the sharing service takes it.
	 *
	 * @param array<string, mixed>                         $invite The `consultation`, its `consultationId`, the advisory `body` and the `caseId`.
	 * @param array{userId: string, password: string|null} $minter The `userId` minting it and the link's `password`, or null.
	 *
	 * @return array<string, mixed> The case, label, minter, deadline, capabilities, password and the consultation it serves.
	 */
	private function linkRequest(array $invite, array $minter): array {
		return [
			'caseId' => $invite['caseId'],
			'label' => $invite['body'],
			'createdBy' => $minter['userId'],
			'expiresAt' => $this->deadlineOf(consultation: $invite['consultation']),
			'capabilities' => ['read', 'comment'],
			'password' => $minter['password'],
			'sharedDocuments' => [],
			'extra' => $this->linkExtra(invite: $invite),
		];
	}//end linkRequest()

	/**
	 * The consultation fields the share record carries: the advisory body, the consultation and, under the task store, its task.
	 *
	 * @param array<string, mixed> $invite The `consultation`, its `consultationId` and the advisory `body`.
	 *
	 * @return array<string, string> The extra share fields.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function linkExtra(array $invite): array {
		$extra = [
			'advisoryBody' => $invite['body'],
			'consultationId' => $invite['consultationId'],
		];

		// A consultation read from its advice task names that task (advice-onto-task 4.10d).
		$task = trim((string)($invite['consultation']['task'] ?? ''));
		if ($task !== '') {
			$extra['adviceTask'] = $task;
		}

		return $extra;
	}//end linkExtra()

	/**
	 * The minted link with where it goes, refusing when the share could not be minted.
	 *
	 * @param array<string, mixed> $share  What minting the link answered.
	 * @param array<string, mixed> $invite The `consultation`, its `consultationId` and the advisory `body`.
	 *
	 * @return array<string, mixed> The link, with the address it goes to.
	 *
	 * @throws RuntimeException When the share answered an error.
	 */
	private function invited(array $share, array $invite): array {
		if (isset($share['error']) === true) {
			throw new RuntimeException((string)$share['error']);
		}

		$this->logger->info(
			'Dossiq: an external advisory body was invited over a case access link',
			['consultationId' => $invite['consultationId'], 'advisoryBody' => $invite['body']]
		);

		return $this->withAddress(share: $share, consultation: $invite['consultation']);
	}//end invited()

	/**
	 * The consultation, its case and its advisory body, when it can carry a link.
	 *
	 * @param string $consultationId The consultation UUID.
	 *
	 * @return array{0: array<string, mixed>, 1: string, 2: string} The consultation, the case id and the advisory body.
	 *
	 * @throws RuntimeException When the consultation cannot carry a link.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function invitable(string $consultationId): array {
		$consultation = $this->consultations->getConsultation(consultationId: $consultationId);
		if ($consultation === null) {
			throw new RuntimeException('That consultation is not there');
		}

		$caseId = trim((string)($consultation['parentCase'] ?? ''));
		if ($caseId === '') {
			throw new RuntimeException('A consultation without a case has nothing to publish');
		}

		$body = trim((string)($consultation['adviceAuthority'] ?? ''));
		if ($body === '') {
			throw new RuntimeException('Name the advisory body before you invite it');
		}

		return [$consultation, $caseId, $body];
	}//end invitable()

	/**
	 * The share with the address to send and the message that carries it.
	 *
	 * @param array<string, mixed> $share        The created share.
	 * @param array<string, mixed> $consultation The consultation.
	 *
	 * @return array<string, mixed> The share with `responseUrl` and `message`.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function withAddress(array $share, array $consultation): array {
		// The address to send: the configured response address, else the link.
		$terms = $this->consultations->terms();
		$share['responseUrl'] = $terms->responseAddress(linkUrl: (string)($share['url'] ?? ''));
		$share['message'] = $terms->invitationMessage(consultation: $consultation, address: $share['responseUrl']);

		return $share;
	}//end withAddress()

	/**
	 * Collect the advisory body's comment onto the consultation.
	 *
	 * Only comments written as this consultation's own link count. A
	 * colleague's note on the same case is not advice, and a comment already
	 * collected is not collected twice.
	 *
	 * The verdict is the handler's to name: the body writes prose, and one of
	 * four codified outcomes is a judgement about that prose. The prose is
	 * stored verbatim beside it, so the classification can always be checked
	 * against what was actually written.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $advice The codified outcome the handler reads in the comment.
	 *
	 * @return array<string, mixed> What was recorded, or `collected => false` when there was nothing new.
	 *
	 * @throws RuntimeException When the consultation or its share is not there, or its portal task was already completed.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	#[Override]
	public function collect(string $consultationId, string $advice): array {
		$consultation = $this->consultations->getConsultation(consultationId: $consultationId);
		if ($consultation === null) {
			throw new RuntimeException('That consultation is not there');
		}

		$caseId = trim((string)($consultation['parentCase'] ?? ''));
		$share = $this->requireShare(consultationId: $consultationId, caseId: $caseId);
		$newest = $this->newestFromLink(caseId: $caseId, share: $share);

		if ($newest === null) {
			return ['collected' => false];
		}

		return $this->recordAdvice(answer: ['consultationId' => $consultationId, 'advice' => $advice], link: ['share' => $share, 'newest' => $newest]);
	}//end collect()

	/**
	 * The share this consultation was published through, or an exception when it has none.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $caseId         The case the consultation hangs off.
	 *
	 * @return array<string, mixed> The share.
	 *
	 * @throws RuntimeException When the consultation carries no link, or its portal task was already completed.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function requireShare(string $consultationId, string $caseId): array {
		if ($this->consultations->isAnsweredInPortal(caseId: $caseId, consultationId: $consultationId) === true) {
			throw new RuntimeException('The advisory body already answered this consultation in the portal, so the case link takes no answer');
		}

		$share = $this->shareFor(consultationId: $consultationId, caseId: $caseId);
		if ($share === null) {
			throw new RuntimeException('That consultation carries no link, so nobody outside can have answered it');
		}

		return $share;
	}//end requireShare()

	/**
	 * The newest comment written through the share's link and not collected yet.
	 *
	 * @param string               $caseId The case the consultation hangs off.
	 * @param array<string, mixed> $share  The share.
	 *
	 * @return array<string, mixed>|null The comment, or null when there is nothing new.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function newestFromLink(string $caseId, array $share): ?array {
		$cursor = new LinkCommentCursor(
			actorId: 'link:' . trim((string)($share['accessLinkUuid'] ?? '')),
			after: (int)($share['lastCollectedNote'] ?? 0)
		);

		return $this->newestComment(caseId: $caseId, cursor: $cursor);
	}//end newestFromLink()

	/**
	 * Record the comment as the consultation's response, and mark it collected on the share.
	 *
	 * @param array{consultationId: string, advice: string}                    $answer The consultation UUID and the codified outcome
	 *                                                                                 the handler reads in the comment.
	 * @param array{share: array<string, mixed>, newest: array<string, mixed>} $link   The share and the comment.
	 *
	 * @return array<string, mixed> What was recorded.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function recordAdvice(array $answer, array $link): array {
		$share = $link['share'];
		$newest = $link['newest'];
		$notes = (string)($share['advisoryBody'] ?? '') . ': ' . (string)$newest['message'];
		$recorded = $this->consultations->submitResponse(
			consultationId: $answer['consultationId'],
			response: ['advice' => $answer['advice'], 'notes' => $notes, 'answeredOutside' => true]
		);

		$this->linkShares->markCollected(shareId: (string)($share['id'] ?? $share['uuid'] ?? ''), noteId: (int)$newest['id']);

		return [
			'collected' => true,
			'advisoryBody' => (string)($share['advisoryBody'] ?? ''),
			'noteId' => (int)$newest['id'],
			'consultation' => $recorded,
		];
	}//end recordAdvice()

	/**
	 * The share this consultation was published through.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $caseId The case the consultation hangs off.
	 *
	 * @return array<string, mixed>|null The share, or null.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function shareFor(string $consultationId, string $caseId): ?array {
		if ($caseId === '') {
			return null;
		}

		foreach ($this->linkShares->listForCase(caseId: $caseId) as $share) {
			if ((string)($share['consultationId'] ?? '') === $consultationId) {
				return $share;
			}
		}

		return null;
	}//end shareFor()

	/**
	 * The newest comment on the case written as this link, later than the one
	 * already collected.
	 *
	 * @param string            $caseId The case UUID.
	 * @param LinkCommentCursor $cursor The link principal and the id already collected.
	 *
	 * @return array<string, mixed>|null The comment, or null when there is nothing new.
	 *
	 * @throws RuntimeException When the comments cannot be read at all.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function newestComment(string $caseId, LinkCommentCursor $cursor): ?array {
		// A read that could not be made must not answer "nothing new". The
		// handler would read that as "the body has not replied", press on, and
		// close a consultation whose advice was sitting there unread.
		$notes = $this->gateway->noteService();
		if ($notes === null) {
			throw new RuntimeException('This instance cannot read the comments on a case, so advice cannot be collected');
		}

		return $this->newestOf(rows: $this->commentRows(notes: $notes, caseId: $caseId), cursor: $cursor);
	}//end newestComment()

	/**
	 * The comments on a case, within the note window.
	 *
	 * @param object $notes  OpenRegister's note service.
	 * @param string $caseId The case uuid.
	 *
	 * @return mixed The comment rows.
	 *
	 * @throws RuntimeException When the comments could not be read.
	 */
	private function commentRows(object $notes, string $caseId): mixed {
		try {
			$rows = $notes->listNotes(new ObjectNotesQuery(objectUuid: $caseId, page: new ListQuery(limit: self::NOTE_WINDOW, offset: 0)));
		} catch (\Throwable $failure) {
			$this->logger->error(
				'ExternalConsultationLinkService: could not read the case comments',
				['caseId' => $caseId, 'exception' => $failure->getMessage()]
			);
			throw new RuntimeException('The comments on this case could not be read, so advice cannot be collected');
		}

		return $rows;
	}//end commentRows()

	/**
	 * The newest link comment not collected yet.
	 *
	 * @param mixed             $rows   The comment rows.
	 * @param LinkCommentCursor $cursor The consultation link's actor id and the id the last collected comment had.
	 *
	 * @return array<string, mixed>|null
	 */
	private function newestOf(mixed $rows, LinkCommentCursor $cursor): ?array {
		$newest = null;
		foreach ((array)$rows as $row) {
			if ($this->isUncollectedLinkComment(row: $row, cursor: $cursor) === false) {
				continue;
			}

			if ($this->isNewer(row: $row, newest: $newest) === true) {
				$newest = $row;
			}
		}

		return $newest;
	}//end newestOf()

	/**
	 * Whether a comment is newer than the newest one found so far.
	 *
	 * @param array<string, mixed>      $row    The comment.
	 * @param array<string, mixed>|null $newest The newest so far, null when none.
	 *
	 * @return bool
	 */
	private function isNewer(array $row, ?array $newest): bool {
		return $newest === null || (int)$row['id'] > (int)$newest['id'];
	}//end isNewer()

	/**
	 * Whether one comment is this link's, and newer than the one already
	 * collected.
	 *
	 * @param mixed             $row    The comment as OpenRegister returned it.
	 * @param LinkCommentCursor $cursor The link principal and the id already collected.
	 *
	 * @return bool True when it counts as advice nobody has recorded yet.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function isUncollectedLinkComment(mixed $row, LinkCommentCursor $cursor): bool {
		if (is_array($row) === false) {
			return false;
		}

		if ((string)($row['actorType'] ?? '') !== self::LINK_ACTOR_TYPE) {
			return false;
		}

		if ((string)($row['actorId'] ?? '') !== $cursor->actorId) {
			return false;
		}

		return ((int)($row['id'] ?? 0) > $cursor->after);
	}//end isUncollectedLinkComment()

	/**
	 * The date the link should stop opening.
	 *
	 * The consultation's own latest response date, when it carries one. The
	 * link service supplies its own default when it does not.
	 *
	 * @param array<string, mixed> $consultation The consultation.
	 *
	 * @return string|null The deadline, or null.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-an-external-consultation-rides-the-links-comment-capability-req-cal-03
	 */
	private function deadlineOf(array $consultation): ?string {
		$deadline = trim((string)($consultation['latestResponseDate'] ?? ''));
		if ($deadline === '') {
			return null;
		}

		return $deadline;
	}//end deadlineOf()
}//end class
