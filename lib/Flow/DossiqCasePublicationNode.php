<?php

/**
 * Flow node that publishes a case's Woo decision or withdraws it.
 *
 * The body of the case's declared actions `publish` and
 * `withdraw-publication` (openregister object-actions-declared-and-run 5.3,
 * design D-9). It runs PublicationActs whole, so the handler check, the write
 * as the system into OpenCatalogi, the step check on `wooPublicationStatus`
 * and every refusal sentence are exactly those of /api/cases/{id}/woo/publish
 * and /woo/withdraw. The decision comes from the action's inputs, or is the
 * case's one Woo decision when none is given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use UnexpectedValueException;

class DossiqCasePublicationNode implements ICallFlowNode {

	public const ACT_PUBLISH = 'publish';
	public const ACT_WITHDRAW = 'withdraw';

	/**
	 * Constructor.
	 *
	 * @param PublicationActs $publications Publish and withdraw as the case's handler.
	 * @param IUserSession    $session      Who runs the action.
	 * @param IL10N           $l10n         Translations.
	 * @param IURLGenerator   $urls         The icon path.
	 */
	public function __construct(
		private readonly PublicationActs $publications,
		private readonly IUserSession $session,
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
		return 'dossiq.case-publication';
	}//end getId()

	/**
	 * The name in the flow editor.
	 *
	 * @return string The name.
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Publish a Woo decision');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string The description.
	 */
	public function getDescription(): string {
		return $this->l10n->t('Publish the case\'s Woo decision in OpenCatalogi, or withdraw it, as the case\'s handler.');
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
	 * @throws UnexpectedValueException When `act` is not publish or withdraw.
	 */
	public function validateConfig(array $config): void {
		$act = (string)($config['act'] ?? '');
		if (in_array($act, [self::ACT_PUBLISH, self::ACT_WITHDRAW], true) === false) {
			throw new UnexpectedValueException($this->l10n->t('Choose whether the step publishes or withdraws the decision.'));
		}
	}//end validateConfig()

	/**
	 * Publishes or withdraws each item's case decision.
	 *
	 * @param FlowNodeCall $call The items (cases), the config and the run context.
	 *
	 * @return array<int, array<string, mixed>> The items with the answer under `publication`.
	 *
	 * @throws UnexpectedValueException When there is no caller or case, or the act is refused.
	 */
	public function execute(FlowNodeCall $call): array {
		$this->validateConfig(config: $call->config);
		$user = $this->session->getUser();
		if ($user === null) {
			throw new UnexpectedValueException($this->l10n->t('Only a signed-in handler can publish a decision.'));
		}

		$decisionId = (string)(((array)($call->context['inputs'] ?? []))['decisionId'] ?? '');
		$step       = ['act' => (string)$call->config['act'], 'user' => $user, 'decisionId' => $decisionId];
		$out        = [];
		foreach ($call->items as $item) {
			$out[] = $this->published(item: $item, step: $step);
		}

		return $out;
	}//end execute()

	/**
	 * Publishes or withdraws one item's decision and returns the item with the answer.
	 *
	 * @param array<string, mixed>                           $item The flow item (its `json` is the case).
	 * @param array{act: string, user: IUser, decisionId: string} $step The act (publish or withdraw), the signed-in handler and the decision.
	 *
	 * @return array<string, mixed> The item with the answer under `publication`.
	 *
	 * @throws UnexpectedValueException When the item has no case id or the publication could not be changed.
	 */
	private function published(array $item, array $step): array {
		['act' => $act, 'user' => $user, 'decisionId' => $decisionId] = $step;
		$case     = (array)($item['json'] ?? []);
		$caseId   = (new FlowItemCaseId(l10n: $this->l10n))->caseIdOf(case: $case);
		$response = match ($act) {
			self::ACT_WITHDRAW => $this->publications->requireHandlerToWithdraw(caseId: $caseId, user: $user, decisionId: $decisionId),
			default => $this->publications->requireHandlerToPublish(caseId: $caseId, user: $user, decisionId: $decisionId),
		};

		$answer = (array)$response->getData();
		if ($response->getStatus() >= 300) {
			throw new UnexpectedValueException((string)($answer['message'] ?? ($answer['error'] ?? $this->l10n->t('The publication could not be changed.'))));
		}

		$item['json'] = array_merge($case, ['publication' => $answer]);

		return $item;
	}//end published()
}//end class
