<?php

/**
 * Flow node that ends a case or archives an ended one.
 *
 * The body of the case's declared actions `finish`, `abort` and `archive`
 * (openregister object-actions-declared-and-run 5.3, design D-9). It runs
 * CaseEndingActs whole, so the role check, the result, the terminal status,
 * the retention nomination and the journal entry are written exactly as the
 * /api/case/{caseId}/finish, /abort and /archive routes write them. The
 * case's lifecycle field is a reference to a status row each tenant creates,
 * so there is no static list of moves to declare as `kind: transition`; the
 * guards stay in CaseEndingActs.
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
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use UnexpectedValueException;

class DossiqCaseEndingNode implements ICallFlowNode {

	public const ACT_FINISH = 'finish';
	public const ACT_ABORT = 'abort';
	public const ACT_ARCHIVE = 'archive';

	/**
	 * Constructor.
	 *
	 * @param CaseEndingActs $endings Finish, abort and archive.
	 * @param IL10N          $l10n    Translations.
	 * @param IURLGenerator  $urls    The icon path.
	 */
	public function __construct(
		private readonly CaseEndingActs $endings,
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
		return 'dossiq.case-ending';
	}//end getId()

	/**
	 * The name in the flow editor.
	 *
	 * @return string The name.
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('End or archive a case');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string The description.
	 */
	public function getDescription(): string {
		return $this->l10n->t('Finish or abort the case with a result, or archive a case that has ended, with a reason in its journal.');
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
	 * @throws UnexpectedValueException When `act` is not finish, abort or archive.
	 */
	public function validateConfig(array $config): void {
		$act = (string)($config['act'] ?? '');
		if (in_array($act, [self::ACT_FINISH, self::ACT_ABORT, self::ACT_ARCHIVE], true) === false) {
			throw new UnexpectedValueException($this->l10n->t('Choose whether the step finishes, aborts or archives the case.'));
		}
	}//end validateConfig()

	/**
	 * Ends or archives each item's case.
	 *
	 * @param FlowNodeCall $call The items (cases), the config and the run context.
	 *
	 * @return array<int, array<string, mixed>> The items with what was recorded under `ending`.
	 *
	 * @throws UnexpectedValueException When an item has no case id, or the act is refused.
	 */
	public function execute(FlowNodeCall $call): array {
		$this->validateConfig(config: $call->config);
		$step = ['act' => (string)$call->config['act'], 'inputs' => (array)($call->context['inputs'] ?? [])];
		$out  = [];
		foreach ($call->items as $item) {
			$case   = (array)($item['json'] ?? []);
			$answer = $this->answer(case: $case, step: $step);
			$item['json'] = array_merge($case, ['ending' => $answer]);
			$out[]        = $item;
		}

		return $out;
	}//end execute()

	/**
	 * Runs one act on one case.
	 *
	 * @param string               $act    finish, abort or archive.
	 * @param string               $caseId The case uuid.
	 * @param array<string, mixed> $inputs The action's inputs.
	 *
	 * @return array<string, mixed> What was recorded.
	 */
	private function run(string $act, string $caseId, array $inputs): array {
		$reason = (string)($inputs['reason'] ?? '');
		if ($act === self::ACT_ARCHIVE) {
			return $this->endings->archive(caseId: $caseId, reason: $reason);
		}

		$resultTypeId = (string)($inputs['resultTypeId'] ?? '');
		$toStatus     = (string)($inputs['status'] ?? '');
		if ($act === self::ACT_ABORT) {
			return $this->endings->abort(caseId: $caseId, reason: $reason, resultTypeId: $resultTypeId, toStatus: $toStatus);
		}

		return $this->endings->finish(caseId: $caseId, reason: $reason, resultTypeId: $resultTypeId, toStatus: $toStatus);
	}//end run()

	/**
	 * Runs one act on one case, turning a refusal into the step's failure.
	 *
	 * @param array<string, mixed>                              $case The item's case.
	 * @param array{act: string, inputs: array<string, mixed>} $step The act (finish, abort or archive), and the action's inputs.
	 *
	 * @return array<string, mixed> What was recorded.
	 *
	 * @throws UnexpectedValueException When the case has no id or the act is refused.
	 */
	private function answer(array $case, array $step): array {
		$caseId = (new FlowItemCaseId(l10n: $this->l10n))->caseIdOf(case: $case);
		try {
			return $this->run(act: $step['act'], caseId: $caseId, inputs: $step['inputs']);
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
