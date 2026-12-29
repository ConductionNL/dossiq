<?php

/**
 * What a handler may do to a case right now, and who the case is waiting on.
 *
 * The permission half of the act menu, kept apart from the state half. A
 * verdict, an always-available act and an outstanding approval are all
 * answers to "may I, and is anyone in my way"; whether the case is held,
 * drafted or archived is a different question and lives in
 * {@see CaseActsOverview}.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\ExternalHomeInterface;
use OCA\Dossiq\Service\CaseType\AlwaysAvailableActs;
use OCA\Dossiq\Service\Cases\ApprovalGate;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * The permission half of the act menu.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseActsMenu {

	/**
	 * The three acts whose permission the case type declares.
	 *
	 * @var list<string>
	 */
	private const ROLE_GATED = ['finish', 'abort', 'archive'];

	/**
	 * The acts that perform the case's work, refused on a case another application handles.
	 *
	 * Archive is not among them: it files a case that has already ended.
	 *
	 * @var list<string>
	 */
	private const WORK_ACTS = ['finish', 'abort'];

	/**
	 * Constructor.
	 *
	 * @param LifecycleActorGate $gate Whether an act is permitted, and which role is missing.
	 * @param AlwaysAvailableActs|null $alwaysAvailable The acts the case type allows in every
	 *                                                  phase. Optional, so an instance that
	 *                                                  predates the half still answers.
	 * @param IUserSession|null $userSession Names the caller the always-available acts are
	 *                                       decided for.
	 * @param ApprovalGate|null $approvals What the case is waiting for, and on whom. Optional
	 *                                     for the same reason `alwaysAvailable` is.
	 * @param IL10N|null        $l10n      Translates the menu's own refusals; without it they read in English.
	 * @param ExternalHomeInterface|null $externalHome Names the application that handles a case homed elsewhere.
	 */
	public function __construct(
		private readonly LifecycleActorGate $gate,
		private readonly ?AlwaysAvailableActs $alwaysAvailable = null,
		private readonly ?IUserSession $userSession = null,
		private readonly ?ApprovalGate $approvals = null,
		private readonly ?IL10N $l10n = null,
		private readonly ?ExternalHomeInterface $externalHome = null,
	) {
	}//end __construct()

	/**
	 * The menu for one case: the verdicts, the always-available acts and the
	 * approvals it is waiting on.
	 *
	 * 🔴 A REFUSED ACT IS LISTED, NOT OMITTED. The menu shows it disabled with
	 * the reason, because an act that is simply absent teaches nobody why.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return array<string, mixed> The three menu keys.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function forCase(string $caseId, array $case): array {
		return [
			'acts' => $this->verdicts(case: $case),
			// The second half of "what may I do right now": the acts the case
			// type allows in EVERY phase, beside the acts of the current one.
			// One answer and one menu, because two lists are two places to
			// look and one of them gets forgotten.
			//
			// 🔑 NOT A PHASE THAT IS ALWAYS ACTIVE. Modelled as a phase, an
			// always-available act would appear in the phase strip, count
			// towards the progress figure and be given a phase term, and all
			// three would be wrong. It is its own declared list, marked, and
			// it never reaches the status machinery.
			'alwaysAvailable' => $this->alwaysAvailableOn(caseId: $caseId),
			// What the case is waiting for, and on whom (REQ-DEC-01). Drawn
			// above the acts rather than only on the act that is blocked: a
			// handler who opens the case wants to know who to chase before
			// they go looking for the button that will refuse them.
			//
			// 🔑 THE NAMES ARE DECIDIQ'S. dossiq keeps no approver, so an
			// empty list here means decidiq named nobody, and the sentence
			// says that rather than rendering as "waiting on nobody".
			'awaitingApproval' => $this->awaitingApprovalOn(case: $case),
		];
	}//end forCase()

	/**
	 * The three role-gated acts, each with its verdict and its reason.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return array<int, array<string, mixed>> One entry per act.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function verdicts(array $case): array {
		$greys = $this->greyReasons(case: $case);
		$acts  = [];
		foreach (self::ROLE_GATED as $act) {
			// A refusal always explains itself; a permitted act carries a
			// reason only when the menu greys it.
			$refusal = $this->refusalOf(act: $act, case: $case);
			$reason  = $refusal ?? ($greys[$act] ?? '');
			$acts[]  = [
				'act' => $act,
				'allowed' => ($refusal === null && $reason === ''),
				'role' => $this->gate->roleFor($act, $case),
				'reason' => $reason,
			];
		}

		return $acts;
	}//end verdicts()

	/**
	 * Why the gate refuses the caller the act on this case.
	 *
	 * @param string               $act  The act.
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return string|null The refusal sentence, or null when the act is permitted.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function refusalOf(string $act, array $case): ?string {
		if ($this->gate->may($act, $case) === true) {
			return null;
		}

		return $this->gate->refusalSentence($act, $case);
	}//end refusalOf()

	/**
	 * Why a permitted act is still greyed on this case, per act ('' = offered).
	 *
	 * Archive refuses an open case (CaseEndingActs::archive), so the menu greys
	 * it with that reason instead of offering it. The work acts are greyed with
	 * where the work is when another application handles the case
	 * (REQ-HAND-04): finishing here would close a case that application never
	 * hears about.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return array<string, string> The grey reason per act.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function greyReasons(array $case): array {
		$greys = array_fill_keys(self::WORK_ACTS, (string)$this->externalHome?->whereTheWorkIs($case));
		$greys['archive'] = '';
		if ($this->isEnded(case: $case) === false) {
			$greys['archive'] = $this->sentence(text: 'Only once the case is finished.');
		}

		return $greys;
	}//end greyReasons()

	/**
	 * Whether an act has ended the case.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return bool True when it has.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function isEnded(array $case): bool {
		return (trim((string)($case[CaseEndingActs::ENDING_FIELD] ?? '')) !== '');
	}//end isEnded()

	/**
	 * A sentence in the caller's language, as written without a translator.
	 *
	 * @param string $text The English sentence.
	 *
	 * @return string The sentence.
	 *
	 * @spec exclude a translation wrapper behind verdicts(), which carries the requirement
	 */
	private function sentence(string $text): string {
		if ($this->l10n === null) {
			return $text;
		}

		return $this->l10n->t($text);
	}//end sentence()

	/**
	 * The acts this case type allows in every phase, decided for this caller.
	 *
	 * Answers the empty list when the half is not wired, which is what every
	 * caller constructing this class without it gets: the half is additive,
	 * and a caller written before it cannot be failed by it.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>> The acts, each carrying its verdict.
	 *
	 * @spec openspec/specs/process-step-configuration/spec.md
	 */
	private function alwaysAvailableOn(string $caseId): array {
		if ($this->alwaysAvailable === null) {
			return [];
		}

		return $this->alwaysAvailable->forCase(
			caseId: $caseId,
			userId: (string)($this->userSession?->getUser()?->getUID() ?? '')
		);
	}//end alwaysAvailableOn()

	/**
	 * What this case is waiting for, and on whom (REQ-DEC-01).
	 *
	 * Answers the empty list when the half is not wired, for the same reason
	 * the always-available acts do.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return array<int, array<string, mixed>> The outstanding approvals.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	private function awaitingApprovalOn(array $case): array {
		if ($this->approvals === null) {
			return [];
		}

		return $this->approvals->awaiting(
			case: $case,
			userId: (string)($this->userSession?->getUser()?->getUID() ?? '')
		);
	}//end awaitingApprovalOn()
}//end class
