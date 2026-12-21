<?php

/**
 * Flow node that puts a case on hold or takes it off hold.
 *
 * The body of the case's declared actions `hold` and `release-hold`
 * (openregister object-actions-declared-and-run 5.3, design D-9). It runs
 * CaseHoldActs whole, so the wake date, the reason and the journal entry are
 * written exactly as the /api/case/{caseId}/hold and /release-hold routes do.
 * The reason and date come from the action's inputs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\CaseHoldActs;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use UnexpectedValueException;

class DossiqCaseHoldNode implements ICallFlowNode {

	public const ACT_HOLD = 'hold';
	public const ACT_RELEASE = 'release';

	/**
	 * Constructor.
	 *
	 * @param CaseHoldActs  $holds Hold and release.
	 * @param IL10N         $l10n  Translations.
	 * @param IURLGenerator $urls  The icon path.
	 */
	public function __construct(
		private readonly CaseHoldActs $holds,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The node id.
	 *
	 * @return string The id.
	 */
	public function getId(): string {
		return 'dossiq.case-hold';
	}//end getId()

	/**
	 * The name in the flow editor.
	 *
	 * @return string The name.
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Put a case on hold');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string The description.
	 */
	public function getDescription(): string {
		return $this->l10n->t('Hold the case until a date, or take it off hold, with a reason in its journal.');
	}//end getDescription()

	/**
	 * The icon.
	 *
	 * @return string The icon path.
	 */
	public function getIcon(): string {
		return $this->urls->imagePath('dossiq', 'app-dark.svg');
	}//end getIcon()

	/**
	 * Offered in admin and user flows.
	 *
	 * @param int $scope The flow scope.
	 *
	 * @return bool True for admin and user scope.
	 */
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * Refuses a config without a known act.
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When `act` is not hold or release.
	 */
	public function validateConfig(array $config): void {
		$act = (string)($config['act'] ?? '');
		if (in_array($act, [self::ACT_HOLD, self::ACT_RELEASE], true) === false) {
			throw new UnexpectedValueException($this->l10n->t('Choose whether the step holds or releases the case.'));
		}
	}//end validateConfig()

	/**
	 * Holds or releases each item's case.
	 *
	 * @param FlowNodeCall $call The items (cases), the config and the run context.
	 *
	 * @return array<int, array<string, mixed>> The items with the hold answer under `hold`.
	 *
	 * @throws UnexpectedValueException When an item has no case id, or the act is refused.
	 */
	public function execute(FlowNodeCall $call): array {
		$this->validateConfig(config: $call->config);
		$act    = (string)$call->config['act'];
		$inputs = (array)($call->context['inputs'] ?? []);
		$reason = (string)($inputs['reason'] ?? '');
		$out    = [];
		foreach ($call->items as $item) {
			$case   = (array)($item['json'] ?? []);
			$answer = $this->answer(act: $act, case: $case, inputs: $inputs, reason: $reason);
			$item['json'] = array_merge($case, ['hold' => $answer]);
			$out[]        = $item;
		}

		return $out;
	}//end execute()

	/**
	 * Runs one act on one case.
	 *
	 * @param string               $act    hold or release.
	 * @param string               $caseId The case uuid.
	 * @param array<string, mixed> $inputs The action's inputs.
	 * @param string               $reason The reason.
	 *
	 * @return array<string, mixed> The hold state afterwards.
	 */
	private function run(string $act, string $caseId, array $inputs, string $reason): array {
		if ($act === self::ACT_RELEASE) {
			return $this->holds->release(caseId: $caseId, reason: $reason);
		}

		return $this->holds->hold(caseId: $caseId, reason: $reason, until: (string)($inputs['until'] ?? ''));
	}//end run()

	/**
	 * Runs one act on one case, turning a refusal into the step's failure.
	 *
	 * @param string               $act    hold or release.
	 * @param array<string, mixed> $case   The item's case.
	 * @param array<string, mixed> $inputs The action's inputs.
	 * @param string               $reason The reason.
	 *
	 * @return array<string, mixed> The hold state afterwards.
	 *
	 * @throws UnexpectedValueException When the case has no id or the act is refused.
	 */
	private function answer(string $act, array $case, array $inputs, string $reason): array {
		$caseId = (new FlowItemCaseId(l10n: $this->l10n))->caseIdOf(case: $case);
		try {
			return $this->run(act: $act, caseId: $caseId, inputs: $inputs, reason: $reason);
		} catch (RefusedException $e) {
			throw new UnexpectedValueException($this->refusal(e: $e), 0, $e);
		}
	}//end answer()

	/**
	 * The refusal's sentence in the reader's language, or its code when it has none.
	 *
	 * @param RefusedException $e The refusal.
	 *
	 * @return string The sentence.
	 */
	private function refusal(RefusedException $e): string {
		$sentence = $e->getSentence();
		if ($sentence === '') {
			return $e->getMessage();
		}

		return $this->l10n->t($sentence);
	}//end refusal()
}//end class
