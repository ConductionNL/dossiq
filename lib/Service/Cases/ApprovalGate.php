<?php

/**
 * A case waiting for an approval decidiq has not finished walking.
 *
 * A case type names the acts that wait for an approval. This class asks decidiq
 * what became of that approval and turns the answer into one verdict, which
 * both halves of the lifecycle read: the menu draws the act disabled with the
 * reason, and the write path refuses it with the same sentence.
 *
 * 🔴 IT READS THE OUTCOME, IT NEVER COMPUTES ONE (D-1). decidiq holds the
 * approvers, counts the signatures and applies the threshold. A dossiq-side
 * "have enough of them signed" would be a second answer to a question with one
 * correct one, and the two would disagree the first time somebody moved a
 * threshold. So every verdict here comes out of
 * {@see ContractDecisionDelegationService::readDecisionState()} and nothing is
 * derived from a stored approval, because dossiq stores none (ADR-011).
 *
 * 🔴 AN OUTCOME THAT CANNOT BE READ BLOCKS (D-2, ADR-102). The failure this
 * class exists to prevent is a besluit going out because decidiq was briefly
 * unreachable. Unreadable is therefore a refusal carrying 503, not a silent
 * allow, and the sentence says the approval service could not be reached so a
 * handler waits instead of believing the approval came through.
 *
 * 🔑 THE NAMED APPROVERS COME FROM DECIDIQ'S ENVELOPE OR NOT AT ALL. dossiq
 * does not keep a copy. When decidiq names nobody, the case says the approvers
 * could not be read rather than showing an empty list, which would read as
 * "waiting on nobody".
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\CaseType\ApprovalGateDeclaration;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Says whether a gated act may be performed, and what the case is waiting on.
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */
class ApprovalGate {

	/**
	 * The rule slug an act refused for an outstanding approval carries.
	 *
	 * @var string
	 */
	public const RULE_OUTSTANDING = 'approval-outstanding';

	/**
	 * The rule slug an act refused because decidiq said no carries.
	 *
	 * @var string
	 */
	public const RULE_REJECTED = 'approval-rejected';

	/**
	 * The rule slug an act refused because the outcome could not be read carries.
	 *
	 * @var string
	 */
	public const RULE_UNREADABLE = 'approval-unreadable';

	/**
	 * Every envelope key decidiq may name the outstanding approvers under.
	 *
	 * Three spellings because the walk's envelope is decidiq's and this app
	 * only follows it. Naming one and silently reading nothing for the other
	 * two is how "waiting on nobody" gets printed beside two people's names.
	 *
	 * @var array<int, string>
	 */
	private const APPROVER_KEYS = ['pendingApprovers', 'outstandingApprovers', 'approvers'];

	/**
	 * Constructor.
	 *
	 * @param CaseTypeResolver                  $caseTypes The effective case type, parents included.
	 * @param ContractDecisionDelegationService $decisions The one read seam onto decidiq.
	 * @param LoggerInterface                   $logger    Says why a verdict could not be reached.
	 * @param IL10N                             $l10n      Translates the sentences.
	 */
	public function __construct(
		private readonly CaseTypeResolver $caseTypes,
		private readonly ContractDecisionDelegationService $decisions,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The verdict on one act of one case.
	 *
	 * NEVER THROWS, so the menu and the write path can share it. The menu draws
	 * a refused act disabled with `sentence`; the write path is
	 * {@see \OCA\Dossiq\Service\Transitions\ApprovalGuard::evaluate()}, which
	 * turns this same verdict into a failing `GuardResult` and is registered in
	 * `GuardRegistry` under the approval-gate key. One decision, two renderings,
	 * and no way for the button and the endpoint to disagree.
	 *
	 * @param array<string, mixed> $case   The stored case payload.
	 * @param string               $act    The act being asked about.
	 * @param string               $userId Who is asking, for decidiq's own read guard.
	 *
	 * @return array{gated: bool, allowed: bool, rule: string, sentence: string, status: int,
	 *               label: string, decisionRef: string, approvers: array<int, string>} The verdict.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	public function verdictFor(array $case, string $act, string $userId): array {
		$caseType = $this->caseTypeOf(case: $case);
		if ($caseType === null) {
			return $this->unreadable();
		}

		$gate = (new ApprovalGateDeclaration())->gateFor(caseType: $caseType, act: $act);
		if ($gate === []) {
			return $this->ungated();
		}

		return $this->gatedVerdict(gate: $gate, asker: ['case' => $case, 'act' => $act, 'userId' => $userId]);
	}//end verdictFor()

	/**
	 * The refusal when the case type's approval declaration could not be read.
	 *
	 * @return array<string, mixed>
	 */
	private function unreadable(): array {
		// The declaration could not be read, so whether this act is gated
		// is unknown. Unknown is a refusal with a status, not an allow:
		// ADR-102, and the same reading the unreadable outcome gets below.
		return $this->refused(
			refusal: [
				'rule' => self::RULE_UNREADABLE,
				'sentence' => $this->l10n->t('We could not read this case type, so we cannot tell whether this act needs an approval. Try again shortly.'),
				'status' => RefusedException::STATUS_INDETERMINATE,
			],
		);
	}//end unreadable()

	/**
	 * The verdict on a gated act: outstanding until decidiq was asked, else decidiq's answer.
	 *
	 * @param array<string, mixed>                                   $gate  The gate the act is behind.
	 * @param array{case: array<string, mixed>, act: string, userId: string} $asker The case, the act and the acting user.
	 *
	 * @return array<string, mixed>
	 */
	private function gatedVerdict(array $gate, array $asker): array {
		$reference = (new ApprovalGateDeclaration())->referenceFor(case: $asker['case'], act: $asker['act']);
		$answer = new DecidiqAnswer(gate: $gate, reference: $reference, approvers: []);
		if ($reference !== '') {
			return $this->verdictFromDecidiq(asked: $answer, userId: $asker['userId']);
		}

		return $this->refused(
			refusal: [
				'rule' => self::RULE_OUTSTANDING,
				'sentence' => $this->l10n->t('%s has not been asked for yet. Start it in decidiq, then come back to this act.', [$gate['label']]),
				'status' => RefusedException::STATUS_UNPROCESSABLE,
			],
			answer: $answer,
		);
	}//end gatedVerdict()

	/**
	 * What this case is waiting for, and on whom.
	 *
	 * One entry per gate the case type declares that is not granted. A case
	 * waiting on nothing answers with an empty list, which is what lets the
	 * case page show the panel only when there is something to show.
	 *
	 * @param array<string, mixed> $case   The stored case payload.
	 * @param string               $userId Who is asking.
	 *
	 * @return array<int, array{act: string, label: string, sentence: string,
	 *               approvers: array<int, string>, decisionRef: string}> What is outstanding.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	public function awaiting(array $case, string $userId): array {
		$caseType = $this->caseTypeOf(case: $case);
		if ($caseType === null) {
			return [];
		}

		$waiting = [];
		foreach ((new ApprovalGateDeclaration())->declaredOn(caseType: $caseType) as $gate) {
			$verdict = $this->verdictFor(case: $case, act: $gate['act'], userId: $userId);
			if ($verdict['allowed'] === true) {
				continue;
			}

			$waiting[] = $this->waitingEntry(gate: $gate, verdict: $verdict);
		}//end foreach

		return $waiting;
	}//end awaiting()

	/**
	 * One entry of what a case is waiting for.
	 *
	 * @param array<string, mixed> $gate    The declared gate.
	 * @param array<string, mixed> $verdict The verdict on that gate's act.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function waitingEntry(array $gate, array $verdict): array {
		return [
			'act' => $gate['act'],
			'label' => $gate['label'],
			'sentence' => $verdict['sentence'],
			'approvers' => $verdict['approvers'],
			'decisionRef' => $verdict['decisionRef'],
		];
	}//end waitingEntry()

	/**
	 * Turn decidiq's answer about one decision into this app's verdict.
	 *
	 * @param DecidiqAnswer $asked  The declared gate and the decidiq decision id, no approvers yet.
	 * @param string        $userId Who is asking.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function verdictFromDecidiq(DecidiqAnswer $asked, string $userId): array {
		$read = $this->decisions->readDecisionState(decisionId: $asked->reference, actorId: $userId);
		$state = (string)($read['state'] ?? '');

		$answer = new DecidiqAnswer(gate: $asked->gate, reference: $asked->reference, approvers: $this->approversIn(read: $read));
		if ($state === ContractDecisionDelegationService::DECISION_STATE_DECIDED) {
			return $this->decided(answer: $answer, status: (string)($read['status'] ?? ''));
		}

		if ($state === ContractDecisionDelegationService::DECISION_STATE_OPEN) {
			return $this->stillOpen(answer: $answer);
		}

		if ($state === ContractDecisionDelegationService::DECISION_STATE_WITHDRAWN) {
			return $this->withdrawn(gate: $asked->gate, reference: $asked->reference);
		}

		// GONE, REFUSED and UNREADABLE all end here, and all three block. They
		// differ in what a handler does next, so they keep their own sentences,
		// but none of them is an approval: an act allowed because the approval
		// could not be found would be the fail-open this class exists to stop.
		return $this->cannotRead(asked: $asked, state: $state);
	}//end verdictFromDecidiq()

	/**
	 * The verdict on a decision decidiq still has open.
	 *
	 * @param DecidiqAnswer $answer The declared gate, the decidiq decision id and who decidiq named.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function stillOpen(DecidiqAnswer $answer): array {
		return $this->refused(
			refusal: [
				'rule' => self::RULE_OUTSTANDING,
				'sentence' => $this->l10n->t('%1$s is still open. %2$s', [$answer->gate['label'], $this->onWhom(approvers: $answer->approvers)]),
				'status' => RefusedException::STATUS_UNPROCESSABLE,
			],
			answer: $answer,
		);
	}//end stillOpen()

	/**
	 * The verdict on a decision that was withdrawn without an answer.
	 *
	 * @param array{act: string, decisionType: string, label: string} $gate      The declared gate.
	 * @param string                                                  $reference The decidiq decision id.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function withdrawn(array $gate, string $reference): array {
		return $this->refused(
			refusal: [
				'rule' => self::RULE_OUTSTANDING,
				'sentence' => $this->l10n->t('%s was withdrawn without an answer. Ask for it again in decidiq.', [$gate['label']]),
				'status' => RefusedException::STATUS_UNPROCESSABLE,
			],
			answer: new DecidiqAnswer(gate: $gate, reference: $reference, approvers: []),
		);
	}//end withdrawn()

	/**
	 * The verdict on a decision decidiq has concluded.
	 *
	 * @param DecidiqAnswer $answer The declared gate, the decidiq decision id and who decidiq named.
	 * @param string        $status decidiq's own status word.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function decided(DecidiqAnswer $answer, string $status): array {
		if ($status === 'approved') {
			return array_replace(
				$this->ungated(),
				['gated' => true, 'label' => $answer->gate['label'], 'decisionRef' => $answer->reference, 'approvers' => $answer->approvers],
			);
		}

		return $this->refused(
			refusal: [
				'rule' => self::RULE_REJECTED, 'status' => RefusedException::STATUS_REFUSED,
				'sentence' => $this->l10n->t('%s was refused. This act stays closed while that stands.', [$answer->gate['label']]),
			],
			answer: $answer,
		);
	}//end decided()

	/**
	 * The verdict when decidiq could not tell us the outcome (D-2, ADR-102).
	 *
	 * @param DecidiqAnswer $asked The declared gate and the decidiq decision id, no approvers.
	 * @param string        $state The state decidiq answered.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function cannotRead(DecidiqAnswer $asked, string $state): array {
		$this->logger->warning(
			'Dossiq approval gate: the approval outcome could not be read, so the act stays refused',
			['decisionRef' => $asked->reference, 'state' => $state, 'act' => $asked->gate['act']],
		);

		return $this->refused(
			refusal: [
				'rule' => self::RULE_UNREADABLE,
				'sentence' => $this->unreadableSentence(state: $state, label: $asked->gate['label']),
				'status' => RefusedException::STATUS_INDETERMINATE,
			],
			answer: $asked,
		);
	}//end cannotRead()

	/**
	 * The sentence for an outcome decidiq could not give.
	 *
	 * @param string $state The state decidiq answered.
	 * @param string $label The gate's label.
	 *
	 * @return string The sentence.
	 */
	private function unreadableSentence(string $state, string $label): string {
		$sentences = [
			ContractDecisionDelegationService::DECISION_STATE_REFUSED => $this->l10n->t(
				'You may not read the outcome of %s, so this act stays closed. Ask somebody who may.', [$label]
			),
			ContractDecisionDelegationService::DECISION_STATE_GONE => $this->l10n->t(
				'%s no longer exists in decidiq. Ask for it again, then come back to this act.', [$label]
			),
		];

		return ($sentences[$state] ?? $this->l10n->t(
			'We could not reach the approval service, so %s could not be checked. This act stays closed until it answers.', [$label]
		));
	}//end unreadableSentence()

	/**
	 * The sentence naming who the approval waits on.
	 *
	 * 🔑 NOBODY NAMED IS SAID OUT LOUD. An empty list rendered as nothing reads
	 * as "waiting on nobody", which is the one thing it never means.
	 *
	 * @param array<int, string> $approvers Who decidiq named.
	 *
	 * @return string The sentence.
	 */
	private function onWhom(array $approvers): string {
		if ($approvers === []) {
			return $this->l10n->t('decidiq did not say who it is waiting on. Open the approval there to see.');
		}

		return $this->l10n->t('It is waiting on %s.', [implode(', ', $approvers)]);
	}//end onWhom()

	/**
	 * The approvers decidiq named in its envelope, in order, de-duplicated.
	 *
	 * @param array<string, mixed> $read The decision state read, holding the outcome envelope.
	 *
	 * @return array<int, string> The names, empty when decidiq named none.
	 */
	private function approversIn(array $read): array {
		$envelope = (array)($read['envelope'] ?? []);
		foreach (self::APPROVER_KEYS as $key) {
			$named = $this->namesIn(value: ($envelope[$key] ?? null));
			if ($named !== []) {
				return $named;
			}
		}

		return [];
	}//end approversIn()

	/**
	 * The names in one envelope value, whether it holds strings or rows.
	 *
	 * @param mixed $value The envelope value.
	 *
	 * @return array<int, string> The names.
	 */
	private function namesIn(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$names = [];
		foreach ($value as $entry) {
			$name = $this->nameOf(entry: $entry);
			if ($name !== '' && in_array($name, $names, true) === false) {
				$names[] = $name;
			}
		}//end foreach

		return $names;
	}//end namesIn()

	/**
	 * The name in one envelope entry, empty when it holds none.
	 *
	 * @param mixed $entry The envelope entry.
	 *
	 * @return string The name.
	 */
	private function nameOf(mixed $entry): string {
		if (is_string($entry) === true) {
			return trim($entry);
		}

		if (is_array($entry) === true) {
			return trim((string)($entry['name'] ?? ($entry['displayName'] ?? ($entry['userId'] ?? ''))));
		}

		return '';
	}//end nameOf()

	/**
	 * The verdict for an act no gate applies to.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function ungated(): array {
		return [
			'gated' => false,
			'allowed' => true,
			'rule' => '',
			'sentence' => '',
			'status' => 0,
			'label' => '',
			'decisionRef' => '',
			'approvers' => [],
		];
	}//end ungated()

	/**
	 * One refusal shape, so no caller has to interpret an absent key.
	 *
	 * @param array{rule: string, sentence: string, status: int} $refusal The rule slug for the `error` field (ADR-050),
	 *                                                                  the sentence a handler reads and the HTTP status
	 *                                                                  the refusal answers with.
	 * @param DecidiqAnswer|null                                $answer  The gate, decision id and approvers, when there is a gate.
	 *
	 * @return array<string, mixed> The verdict.
	 */
	private function refused(array $refusal, ?DecidiqAnswer $answer = null): array {
		return [
			'gated' => true,
			'allowed' => false,
			'rule' => $refusal['rule'],
			'sentence' => $refusal['sentence'],
			'status' => $refusal['status'],
			'label' => ($answer->gate['label'] ?? ''),
			'decisionRef' => ($answer->reference ?? ''),
			'approvers' => ($answer->approvers ?? []),
		];
	}//end refused()

	/**
	 * The effective case type of a case, or null when it cannot be read.
	 *
	 * Null is deliberately NOT the same as "declares no gates": the caller
	 * turns it into a refusal with a status, because a case type nobody could
	 * read may well be one that gates this act.
	 *
	 * @param array<string, mixed> $case The stored case payload.
	 *
	 * @return array<string, mixed>|null The effective case type, or null.
	 */
	private function caseTypeOf(array $case): ?array {
		$caseTypeId = $this->caseTypeIdOf(case: $case);
		if ($caseTypeId === '') {
			// A case with no type declares no gates. That is an ordinary
			// answer and not a failed read, so it is an empty case type and
			// not a null.
			return [];
		}

		try {
			return $this->caseTypes->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq approval gate: the case type could not be read',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()],
			);

			return null;
		}
	}//end caseTypeOf()

	/**
	 * The trimmed case type id on a case, empty when it names none.
	 *
	 * @param array<string, mixed> $case The stored case payload.
	 *
	 * @return string The id.
	 */
	private function caseTypeIdOf(array $case): string {
		$caseTypeId = ($case['caseType'] ?? '');
		if (is_array($caseTypeId) === true) {
			$caseTypeId = ($caseTypeId['id'] ?? ($caseTypeId['uuid'] ?? ''));
		}

		return trim((string)$caseTypeId);
	}//end caseTypeIdOf()
}//end class
