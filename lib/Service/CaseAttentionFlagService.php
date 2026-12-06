<?php

/**
 * Dossiq case attention flag service.
 *
 * REQ-MRK-01: a case carries an attention flag that is raised with a written
 * reason and cleared with a written reason, each act recording who performed
 * it and when.
 *
 * WHY THE CLEARING IS THE ACT WORTH GOVERNING. Raising a flag is easy to ask
 * for and easy to give. The act that decides whether the flag means anything
 * is the clearing, because that is the one somebody does to make a nuisance go
 * away. So a clearing with no reason is refused exactly as a raising with no
 * reason is, and neither deletes what came before (design D-1).
 *
 * THE HISTORY IS THE SIGNAL, so each act is a ROW rather than a field that
 * toggles. A case flagged once is a case with a problem. A case flagged four
 * times by four people is a different case, and the difference is only visible
 * because no earlier reason was overwritten (design D-2). `needsAttention` is
 * derived from the last row, so the facet the work list reads and the history
 * a handler reads cannot answer differently.
 *
 * Neither the name nor the moment is offered as a field. Both are facts about
 * the act, so both are written from the session, the same way
 * `CasePriorityDerivationListener` stamps an override.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseAttentionFlagServiceInterface;
use OCA\Dossiq\Service\Support\CaseReadAndPatch;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * Raise and clear the attention flag, and keep every reason.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseAttentionFlagService implements CaseAttentionFlagServiceInterface {

	/**
	 * The two acts a history row can record.
	 *
	 * @var array<int, string>
	 */
	public const ACTS = ['raised', 'cleared'];

	/**
	 * The shortest reason either act accepts.
	 *
	 * A reason of one character is a reason nobody can act on, and a required
	 * field satisfied by a full stop is the failure mode this whole
	 * requirement exists to prevent. Three is deliberately low: the point is
	 * to refuse the empty gesture, not to grade the prose.
	 */
	public const MINIMUM_REASON_LENGTH = 3;

	/**
	 * The flag fields the case schema declares readOnly, written as the system.
	 *
	 * @var array<int, string>
	 */
	private const STAMPS = ['needsAttention'];

	/**
	 * Reads and patches the case, naming this service in its warnings.
	 *
	 * @var CaseReadAndPatch
	 */
	private readonly CaseReadAndPatch $cases;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service (OpenRegister access).
	 * @param LoggerInterface $logger          The logger.
	 */
	public function __construct(
		SettingsService $settingsService,
		LoggerInterface $logger,
	) {
		$this->cases = new CaseReadAndPatch(
			settingsService: $settingsService,
			logger: $logger,
			owner: 'CaseAttentionFlagService',
			act: 'attention'
		);
	}//end __construct()

	/**
	 * Where the flag on this case stands, and what it has been through.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{caseId: string, raised: bool, flag: array<string, mixed>,
	 *               history: array<int, array<string, mixed>>, raisings: int,
	 *               clearings: int} The flag, its history and the two counts.
	 *
	 * @throws RuntimeException With code `case_not_found`.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function state(string $caseId): array {
		return $this->describe(caseId: $caseId, case: $this->read(caseId: $caseId));
	}//end state()

	/**
	 * Raise the flag on this case, with a reason and a name.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $userId Who is raising it.
	 * @param string $reason Why the case needs attention.
	 *
	 * @return array{caseId: string, raised: bool, flag: array<string, mixed>,
	 *               history: array<int, array<string, mixed>>, raisings: int,
	 *               clearings: int} The flag, its history and the two counts.
	 *
	 * @throws RuntimeException With code `case_not_found`, `reason_required` or `already_raised`.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function raise(string $caseId, string $userId, string $reason): array {
		$reason = $this->requireReason(reason: $reason);
		$case = $this->read(caseId: $caseId);

		if ($this->isRaised(case: $case) === true) {
			throw new RuntimeException('already_raised');
		}

		return $this->flagged(case: $case, act: ['caseId' => $caseId, 'act' => 'raised', 'reason' => $reason, 'actor' => $userId]);
	}//end raise()

	/**
	 * Clear the flag on this case, with a reason and a name.
	 *
	 * Clearing does not delete the raising: it appends a second row. That is
	 * the whole of design D-2, and it is why this method never unsets
	 * `attentionFlagHistory`.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $userId Who is clearing it.
	 * @param string $reason Why it no longer needs attention.
	 *
	 * @return array{caseId: string, raised: bool, flag: array<string, mixed>,
	 *               history: array<int, array<string, mixed>>, raisings: int,
	 *               clearings: int} The flag, its history and the two counts.
	 *
	 * @throws RuntimeException With code `case_not_found`, `reason_required` or `not_raised`.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function clear(string $caseId, string $userId, string $reason): array {
		$reason = $this->requireReason(reason: $reason);
		$case = $this->read(caseId: $caseId);

		if ($this->isRaised(case: $case) === false) {
			throw new RuntimeException('not_raised');
		}

		return $this->flagged(case: $case, act: ['caseId' => $caseId, 'act' => 'cleared', 'reason' => $reason, 'actor' => $userId]);
	}//end clear()

	/**
	 * Write the raising or clearing act onto the case, with its moment, and describe the case after it.
	 *
	 * @param array<string, mixed>  $case The case as read.
	 * @param array<string, string> $act  The `caseId`, the `act` (`raised` or `cleared`), the `reason` and the `actor`.
	 *
	 * @return array<string, mixed> The case's flag as it now stands.
	 */
	private function flagged(array $case, array $act): array {
		$caseId = $act['caseId'];
		$entry = ['act' => $act['act'], 'reason' => $act['reason'], 'actor' => $act['actor'], 'moment' => (new DateTimeImmutable())->format('c')];
		$changes = match ($act['act']) {
			'raised' => $this->raisedChanges(case: $case, act: $entry),
			default => [
				'needsAttention' => false,
				'attentionFlag' => null,
				'attentionFlagHistory' => $this->historyWith(case: $case, act: $entry),
			],
		};

		$this->write(caseId: $caseId, changes: $changes);

		return $this->describe(caseId: $caseId, case: array_merge($case, $changes));
	}//end flagged()

	/**
	 * The changes that raise the flag, with the raising act appended to the history.
	 *
	 * @param array<string, mixed>                                            $case The case as read.
	 * @param array{act: string, reason: string, actor: string, moment: string} $act  The raising act.
	 *
	 * @return array<string, mixed> The case fields to write.
	 */
	private function raisedChanges(array $case, array $act): array {
		return [
			'needsAttention' => true,
			'attentionFlag' => [
				'reason' => $act['reason'],
				'raisedBy' => $act['actor'],
				'raisedAt' => $act['moment'],
			],
			'attentionFlagHistory' => $this->historyWith(case: $case, act: $act),
		];
	}//end raisedChanges()

	/**
	 * The case's flag history with one more act at the end.
	 *
	 * @param array<string, mixed>                                            $case The case as read.
	 * @param array{act: string, reason: string, actor: string, moment: string} $act  The act.
	 *
	 * @return array<int, array<string, mixed>> The history.
	 */
	private function historyWith(array $case, array $act): array {
		$history = $this->history(case: $case);
		$history[] = $act;

		return $history;
	}//end historyWith()

	/**
	 * The reason both acts require, or the refusal that names what is missing.
	 *
	 * @param string $reason What the caller sent.
	 *
	 * @return string The trimmed reason.
	 *
	 * @throws RuntimeException With code `reason_required`.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requireReason(string $reason): string {
		$reason = trim($reason);
		if (mb_strlen($reason) < self::MINIMUM_REASON_LENGTH) {
			throw new RuntimeException('reason_required');
		}

		return $reason;
	}//end requireReason()

	/**
	 * The flag as a reader sees it, counts included.
	 *
	 * One shape for all three gestures, so the state after a raising and the
	 * state a page reloads cannot describe the same case differently.
	 *
	 * @param string               $caseId The case UUID.
	 * @param array<string, mixed> $case   The stored case.
	 *
	 * @return array{caseId: string, raised: bool, flag: array<string, mixed>,
	 *               history: array<int, array<string, mixed>>, raisings: int,
	 *               clearings: int} The flag, its history and the two counts.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function describe(string $caseId, array $case): array {
		$history = $this->history(case: $case);
		$acts = array_column($history, 'act');

		return [
			'caseId' => $caseId,
			'raised' => $this->isRaised(case: $case),
			'flag' => (array)($case['attentionFlag'] ?? []),
			'history' => $history,
			'raisings' => count(array_keys($acts, 'raised', true)),
			'clearings' => count(array_keys($acts, 'cleared', true)),
		];
	}//end describe()

	/**
	 * Whether the flag on this case is standing.
	 *
	 * Read from the LAST history row rather than from the boolean, so a case
	 * whose `needsAttention` was written by something other than these two
	 * gestures still answers what its history says. A case with no history
	 * has no flag, whatever the boolean says.
	 *
	 * @param array<string, mixed> $case The stored case.
	 *
	 * @return boolean True when the flag is raised.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function isRaised(array $case): bool {
		$history = $this->history(case: $case);
		if ($history === []) {
			return false;
		}

		return ((string)(end($history)['act'] ?? '') === 'raised');
	}//end isRaised()

	/**
	 * The history rows this case carries, oldest first and each one readable.
	 *
	 * A row missing its act, its reason or its name is dropped rather than
	 * shown: a half-written row in a history that exists to be evidence is
	 * worse than no row, because it reads as an act somebody performed.
	 *
	 * @param array<string, mixed> $case The stored case.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function history(array $case): array {
		$rows = ($case['attentionFlagHistory'] ?? []);
		if (is_array($rows) === false) {
			return [];
		}

		$readable = [];
		foreach ($rows as $row) {
			$entry = $this->readableRow(row: $row);
			if ($entry !== null) {
				$readable[] = $entry;
			}
		}

		return $readable;
	}//end history()

	/**
	 * One history row, trimmed, or null when it misses its act or its reason.
	 *
	 * @param mixed $row The stored row.
	 *
	 * @return array<string, string>|null The row, or null.
	 */
	private function readableRow(mixed $row): array|null {
		if (is_array($row) === false) {
			return null;
		}

		$act = trim((string)($row['act'] ?? ''));
		$reason = trim((string)($row['reason'] ?? ''));
		if (in_array($act, self::ACTS, true) === false || $reason === '') {
			return null;
		}

		return [
			'act' => $act,
			'reason' => $reason,
			'actor' => trim((string)($row['actor'] ?? '')),
			'moment' => trim((string)($row['moment'] ?? '')),
		];
	}//end readableRow()

	/**
	 * Read the stored case, as the signed-in user.
	 *
	 * A case OpenRegister will not show this person answers the same
	 * `case_not_found` a missing case does, deliberately: a 404 that only
	 * appears for cases you may not see is an existence oracle.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws RuntimeException With code `case_not_found`.
	 */
	private function read(string $caseId): array {
		return $this->cases->read(caseId: $caseId);
	}//end read()

	/**
	 * Write the flag fields onto the stored case, and nothing else.
	 *
	 * A partial write, never a saved snapshot: the case has more writers than
	 * this one, and saving a whole read-back object would put every other
	 * property back as it stood a moment ago.
	 *
	 * Two writes, in this order. The flag and its history are the caller's own
	 * write, so OpenRegister decides whether this person may change the case;
	 * a refusal there stops the act. `needsAttention` is declared readOnly on
	 * the case schema (the list filter reads it), and OpenRegister refuses a
	 * changed readOnly value from every caller, administrators included, so
	 * raising and clearing failed for everybody; that one stamp is written as
	 * the system, after the caller's write went through.
	 *
	 * @param string               $caseId  The case UUID.
	 * @param array<string, mixed> $changes The fields to write.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With code `attention_write_failed`.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-attention-flag-is-raised-and-cleared-with-a-written-reason-req-mrk-01
	 */
	private function write(string $caseId, array $changes): void {
		$stamps = array_intersect_key($changes, array_flip(self::STAMPS));
		$own = array_diff_key($changes, $stamps);

		if ($own !== []) {
			$this->cases->patch(caseId: $caseId, changes: $own);
		}

		if ($stamps !== []) {
			$this->cases->patchStamps(caseId: $caseId, stamps: $stamps);
		}
	}//end write()
}//end class
