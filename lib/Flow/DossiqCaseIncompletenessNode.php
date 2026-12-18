<?php

/**
 * Flow node that records which required fields of a case were knowingly left empty.
 *
 * The body of the case's declared action `record-incompleteness`
 * (openregister object-actions-declared-and-run 5.3, design D-9). It runs
 * CaseIncompleteness whole, so the flag, the field list and the journal entry
 * are written exactly as the /api/case/{caseId}/incompleteness route does.
 * The fields come from the action's inputs.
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

use OCA\Dossiq\Service\Lifecycle\CaseIncompleteness;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;
use UnexpectedValueException;

class DossiqCaseIncompletenessNode implements ICallFlowNode {

	/**
	 * Constructor.
	 *
	 * @param CaseIncompleteness $incompleteness Records the empty fields.
	 * @param IL10N              $l10n           Translations.
	 * @param IURLGenerator      $urls           The icon path.
	 */
	public function __construct(
		private readonly CaseIncompleteness $incompleteness,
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
		return 'dossiq.case-incompleteness';
	}//end getId()

	/**
	 * The name in the flow editor.
	 *
	 * @return string The name.
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Record what the case is missing');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string The description.
	 */
	public function getDescription(): string {
		return $this->l10n->t('Record which required fields of the case were knowingly left empty, with an entry in its journal.');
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
	 * Records the inputs' fields on each item's case.
	 *
	 * @param FlowNodeCall $call The items (cases), the config and the run context.
	 *
	 * @return array<int, array<string, mixed>> The items with the answer under `incompleteness`.
	 *
	 * @throws UnexpectedValueException When an item has no case id.
	 */
	public function execute(FlowNodeCall $call): array {
		$fields = ($call->context['inputs']['fields'] ?? []);
		if (is_array($fields) === false) {
			$fields = [];
		}

		$out = [];
		foreach ($call->items as $item) {
			$case   = (array)($item['json'] ?? []);
			$caseId = trim((string)($case['id'] ?? ($case['uuid'] ?? '')));
			if ($caseId === '') {
				throw new UnexpectedValueException($this->l10n->t('The step needs a case.'));
			}

			$answer       = $this->incompleteness->record(caseId: $caseId, missing: array_values($fields));
			$item['json'] = array_merge($case, ['incompleteness' => $answer]);
			$out[]        = $item;
		}

		return $out;
	}//end execute()
}//end class
