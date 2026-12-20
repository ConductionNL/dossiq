<?php

/**
 * Flow node that asks for the approval a gated act of a case needs.
 *
 * The body of the case's declared action `request-approval`
 * (openregister object-actions-declared-and-run 5.3, design D-9). It runs
 * ApprovalRequestInterface::raise() whole, as the person running the action,
 * so the approval link is recorded exactly as /api/case/{caseId}/approvals/{act}
 * records it. The act comes from the action's inputs.
 *
 * @category Flow
 * @package  OCA\Dossiq\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ApprovalRequestInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use Override;
use UnexpectedValueException;

class DossiqCaseApprovalNode implements ICallFlowNode {

	/**
	 * Constructor.
	 *
	 * @param ApprovalRequestInterface $approvals   Asks for the approval.
	 * @param IUserSession             $userSession The person running the action.
	 * @param IL10N                    $l10n        Translations.
	 * @param IURLGenerator            $urls        The icon path.
	 */
	public function __construct(
		private readonly ApprovalRequestInterface $approvals,
		private readonly IUserSession $userSession,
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
		return 'dossiq.case-approval';
	}//end getId()

	/**
	 * The name in the flow editor.
	 *
	 * @return string The name.
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Ask for an approval');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string The description.
	 */
	public function getDescription(): string {
		return $this->l10n->t('Ask for the approval a gated act of the case needs, and record the link on the case.');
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
	 * The node takes no config.
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return void
	 */
	#[Override]
	public function validateConfig(array $config): void {
	}//end validateConfig()

	/**
	 * Asks for the approval of the inputs' act on each item's case.
	 *
	 * @param FlowNodeCall $call The items (cases), the config and the run context.
	 *
	 * @return array<int, array<string, mixed>> The items with the recorded link under `approval`.
	 *
	 * @throws UnexpectedValueException When nobody is signed in, an item has no case id, or the request is refused.
	 */
	public function execute(FlowNodeCall $call): array {
		$act  = trim((string)($call->context['inputs']['act'] ?? ''));
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new UnexpectedValueException($this->l10n->t('Sign in first.'));
		}

		$out = [];
		foreach ($call->items as $item) {
			$case   = (array)($item['json'] ?? []);
			$answer = $this->answer(case: $case, act: $act, userId: $user->getUID());
			$item['json'] = array_merge($case, ['approval' => $answer]);
			$out[]        = $item;
		}

		return $out;
	}//end execute()

	/**
	 * Raises one approval request, turning a refusal into the step's failure.
	 *
	 * @param array<string, mixed> $case   The item's case.
	 * @param string               $act    The act to approve.
	 * @param string               $userId The signed-in user.
	 *
	 * @return array<string, mixed> The recorded link.
	 *
	 * @throws UnexpectedValueException When the case has no id or the request is refused.
	 */
	private function answer(array $case, string $act, string $userId): array {
		$caseId = (new FlowItemCaseId(l10n: $this->l10n))->caseIdOf(case: $case);
		try {
			return $this->approvals->raise(caseId: $caseId, act: $act, userId: $userId);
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
