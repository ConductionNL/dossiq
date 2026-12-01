<?php

/**
 * Dossiq Case Claim Rule
 *
 * Blocks a case's moves for a reader who is not its handler: claim it first.
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * Whether the reader of a case may take its moves, or must claim it first.
 *
 * A handling-team member opens an unclaimed case of their team, but only its
 * handler acts on it (REQ-ACC-11). The act menu already says so; the move list
 * OpenRegister publishes for the case's transition buttons did not, so a team
 * member was offered a move as open and then met OpenRegister's generic
 * permission error. This rule blocks the moves with the act menu's sentence.
 *
 * Every collaborator is optional: without the guard or the user manager the
 * rule cannot tell, and leaves the list as it was.
 *
 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
 */
class CaseClaimRule {

	/**
	 * The sentence a blocked move carries, the same one the act menu says.
	 */
	public const CLAIM_FIRST = 'Claim this case first: only its handler acts on it.';

	/**
	 * Constructor.
	 *
	 * @param CaseAccessGuardInterface|null $access Whether the caller may act on the case, not only read it.
	 * @param IUserManager|null             $users  Resolves the caller's uid to the user the guard asks about.
	 * @param IL10N|null                    $l10n   Translates the sentence; without it the sentence is English.
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function __construct(
		private readonly ?CaseAccessGuardInterface $access=null,
		private readonly ?IUserManager $users=null,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The moves, blocked with "claim it first" when the caller is not the case's handler.
	 *
	 * The case's own assignee is let through on the payload, without a read;
	 * anyone else is asked of the access guard, which lets an administrator
	 * through. No caller (the session decides) or no guard: the list is
	 * unchanged.
	 *
	 * @param list<array<string, mixed>> $actions The moves as published.
	 * @param array<string, mixed>       $object  The loaded case payload.
	 * @param string                     $caseId  The case UUID.
	 * @param string|null                $userId  The caller's uid, or null when the session decides.
	 *
	 * @return list<array<string, mixed>> The moves, blocked when the caller may not act.
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function blockUnlessHandler(array $actions, array $object, string $caseId, ?string $userId): array {
		if ($this->callerMayAct(object: $object, caseId: $caseId, userId: $userId) === true) {
			return $actions;
		}

		$sentence = $this->sentence();
		$blocked  = [];
		foreach ($actions as $action) {
			$action['blocked']     = true;
			$action['description'] = $sentence;
			$blocked[] = $action;
		}

		return $blocked;
	}//end blockUnlessHandler()

	/**
	 * Whether the caller may take the case's moves, or the rule cannot tell.
	 *
	 * @param array<string, mixed> $object The loaded case payload.
	 * @param string               $caseId The case UUID.
	 * @param string|null          $userId The caller's uid, or null when the session decides.
	 *
	 * @return bool True to leave the moves as they are.
	 */
	private function callerMayAct(array $object, string $caseId, ?string $userId): bool {
		if ($userId === null || $this->access === null || $this->users === null) {
			return true;
		}

		if ((string)($object['assignee'] ?? '') === $userId) {
			return true;
		}

		$user = $this->users->get($userId);

		return $user !== null && $this->access->hasCaseMutationAccess(caseId: $caseId, user: $user) === true;
	}//end callerMayAct()

	/**
	 * The sentence, translated when a translator is there.
	 *
	 * @return string
	 */
	private function sentence(): string {
		if ($this->l10n === null) {
			return self::CLAIM_FIRST;
		}

		return $this->l10n->t('Claim this case first: only its handler acts on it.');
	}//end sentence()
}//end class
