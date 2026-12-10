<?php

/**
 * Reads a governance body back from decidiq, with a permanent local fallback.
 *
 * Dossiq raises its committees in decidiq as governance bodies
 * (CommitteeDelegationService). Until this reader existed it still read them
 * from its own copy, so a committee archived in decidiq kept accepting new
 * referrals here. This reader asks decidiq first, over its read seam
 * (`GovernanceBodyStateRequestedEvent`, decidiq#1694), and lays decidiq's answer
 * over the local row: decidiq is the authority for `active`, the name and the
 * roster.
 *
 * 🔴 THREE ANSWERS, KEPT APART. decidiq not answering (absent, or its read
 * failed) is not decidiq saying "no such body". The first falls back to the
 * local row with no error, because a live committee must not read as gone.
 * The second also falls back, because a committee not yet migrated has no body
 * to read. Only a FOUND body overrides the local row.
 *
 * 🔑 THE KEY IS THE ONE THE WRITE USES. decidiq's own id when the row carries
 * `governanceBodyId`, else (`dossiq`, the row's id), which is exactly the pair
 * CommitteeDelegationService raised the body under. A different key would read
 * nothing and fall back forever.
 *
 * Reading through decidiq's register directly is forbidden (ADR-022/066), so
 * the read goes over the typed event seam, the same way the write does.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Governance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/migrate-committees-to-decidiq/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-003-reads-resolve-from-decidiq-falling-back-locally
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Governance;

use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a local governance body row through decidiq.
 *
 * @spec openspec/changes/migrate-committees-to-decidiq/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-003-reads-resolve-from-decidiq-falling-back-locally
 */
class GovernanceBodyReader {

	/**
	 * decidiq's read event. One spelling only: it was added after the
	 * OCA\Decidesk rename.
	 *
	 * @var string
	 */
	private const STATE_EVENT = '\\OCA\\Decidiq\\Event\\GovernanceBodyStateRequestedEvent';

	/**
	 * This app's id as decidiq knows it. Frozen: it is half of the key the
	 * write raised the body under (CommitteeDelegationService::SOURCE_APP).
	 *
	 * @var string
	 */
	private const SOURCE_APP = 'dossiq';

	/**
	 * Where a resolved row says its fields came from.
	 *
	 * @var string
	 */
	public const SOURCE_KEY = 'governanceBodySource';

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $eventDispatcher Carries the read to decidiq.
	 * @param LoggerInterface  $logger          Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The local row with decidiq's answer laid over it, or the local row as it
	 * is when decidiq cannot or does not answer.
	 *
	 * @param array<string, mixed> $row The local committee row.
	 *
	 * @return array<string, mixed> The resolved row, carrying SOURCE_KEY `decidiq` or `local`.
	 *
	 * @spec openspec/changes/migrate-committees-to-decidiq/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-003-reads-resolve-from-decidiq-falling-back-locally
	 */
	public function resolve(array $row): array {
		$body = $this->ask(row: $row);
		if ($body === null) {
			$row[self::SOURCE_KEY] = 'local';
			return $row;
		}

		if (is_bool($body['active'] ?? null) === true) {
			$row['active'] = $body['active'];
		}

		$name = trim((string)($body['name'] ?? ''));
		if ($name !== '') {
			$row['name'] = $name;
		}

		if (is_array($body['members'] ?? null) === true) {
			$row = $this->withRoster(row: $row, members: $body['members']);
		}

		$row['governanceBodyId'] = (string)($body['id'] ?? ($row['governanceBodyId'] ?? ''));
		$row[self::SOURCE_KEY] = 'decidiq';

		return $row;
	}//end resolve()

	/**
	 * Whether decidiq knows a governance body by its own id.
	 *
	 * True when decidiq found it, false only when decidiq answered and holds no
	 * such body, null when decidiq is absent or its read failed: an outage is
	 * not a "no".
	 *
	 * @param string $bodyId decidiq's governance body id.
	 *
	 * @return bool|null
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	public function knownToDecidiq(string $bodyId): ?bool {
		$eventClass = self::STATE_EVENT;
		if (trim($bodyId) === '' || class_exists($eventClass) === false) {
			return null;
		}

		try {
			$event = new $eventClass(self::SOURCE_APP, '', trim($bodyId));
			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq governance bodies: the read from decidiq failed',
				['governanceBodyId' => $bodyId, 'error' => $e->getMessage()]
			);
			return null;
		}

		if ($event->isHandled() === false) {
			return null;
		}

		return $event->isFound();
	}//end knownToDecidiq()

	/**
	 * Ask decidiq for the body, or null when it cannot or does not answer.
	 *
	 * @param array<string, mixed> $row The local row.
	 *
	 * @return array<string, mixed>|null The body.
	 */
	private function ask(array $row): ?array {
		$eventClass = self::STATE_EVENT;
		if (class_exists($eventClass) === false) {
			return null;
		}

		$reference = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
		$bodyId = trim((string)($row['governanceBodyId'] ?? ''));
		if ($this->namesABody(reference: $reference, bodyId: $bodyId) === false) {
			return null;
		}

		try {
			$event = new $eventClass(self::SOURCE_APP, $reference, $bodyId);
			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq governance bodies: the read from decidiq failed; using the local row',
				['externalReference' => $reference, 'error' => $e->getMessage()]
			);
			return null;
		}

		return $this->bodyFrom(event: $event);
	}//end ask()

	/**
	 * The governance body a handled state event found, null when nobody answered or it was not found.
	 *
	 * @param object $event The dispatched state event.
	 *
	 * @return array<string, mixed>|null
	 */
	private function bodyFrom(object $event): ?array {
		if ($event->isHandled() === false || $event->isFound() === false) {
			return null;
		}

		return $event->getGovernanceBody();
	}//end bodyFrom()

	/**
	 * Whether the row names a governance body to ask for, by its reference or its body id.
	 *
	 * @param string $reference The row's id.
	 * @param string $bodyId    The row's governanceBodyId.
	 *
	 * @return bool
	 */
	private function namesABody(string $reference, string $bodyId): bool {
		return $reference !== '' || $bodyId !== '';
	}//end namesABody()

	/**
	 * Rebuild the local roster fields from decidiq's members: one chair, one
	 * secretary, and the plain members in order.
	 *
	 * @param array<string, mixed>   $row     The local row.
	 * @param array<int, mixed>      $members decidiq's members.
	 *
	 * @return array<string, mixed> The row with chair, secretary and members from decidiq.
	 */
	private function withRoster(array $row, array $members): array {
		$row['chair'] = '';
		$row['secretary'] = '';
		$row['members'] = [];
		foreach ($members as $member) {
			$row = self::placeMember(row: $row, member: $member);
		}

		return $row;
	}//end withRoster()

	/**
	 * Seat one of decidiq's members: the first chair and the first secretary
	 * take their own field, everyone else joins the plain members in order.
	 *
	 * @param array<string, mixed> $row    The row being rebuilt.
	 * @param mixed                $member One of decidiq's members.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function placeMember(array $row, mixed $member): array {
		$uid = self::uidOf(member: $member);
		if ($uid === '') {
			return $row;
		}

		$seat = self::seatFor(row: $row, role: (string)($member['role'] ?? 'member'));
		if ($seat !== null) {
			$row[$seat] = $uid;
			return $row;
		}

		$row['members'][] = self::plainMember(member: $member, uid: $uid);
		return $row;
	}//end placeMember()

	/**
	 * The uid of a member, or '' for a member that is not a row or has none.
	 *
	 * @param mixed $member One of decidiq's members.
	 *
	 * @return string The uid.
	 */
	private static function uidOf(mixed $member): string {
		if (is_array($member) === false) {
			return '';
		}

		return trim((string)($member['uid'] ?? ''));
	}//end uidOf()

	/**
	 * The field a role takes when it is still empty: `chair` or `secretary`, or null.
	 *
	 * @param array<string, mixed> $row  The row being rebuilt.
	 * @param string               $role The member's role.
	 *
	 * @return string|null The field, or null for a plain member.
	 */
	private static function seatFor(array $row, string $role): ?string {
		if (in_array($role, ['chair', 'secretary'], true) === true && $row[$role] === '') {
			return $role;
		}

		return null;
	}//end seatFor()

	/**
	 * The local member shape: {uid, displayName, role, external}, with role
	 * one of member or deputy (the chair has its own field).
	 *
	 * @param array<string, mixed> $member One of decidiq's members.
	 * @param string               $uid    Its uid.
	 *
	 * @return array{uid: string, displayName: string, role: string, external: bool} The member.
	 */
	private static function plainMember(array $member, string $uid): array {
		$plainRole = 'member';
		if (($member['role'] ?? 'member') === 'deputy') {
			$plainRole = 'deputy';
		}

		return [
			'uid' => $uid,
			'displayName' => (string)($member['name'] ?? ''),
			'role' => $plainRole,
			'external' => (($member['external'] ?? false) === true),
		];
	}//end plainMember()
}//end class
