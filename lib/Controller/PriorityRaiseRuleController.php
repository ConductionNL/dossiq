<?php

/**
 * Dossiq Priority Raise Rule Controller.
 *
 * The term-raise rule in words, for the "Raise as the term nears" card on the
 * Priority tab of the case type page. The rule itself is a declaration
 * (lib/Settings/priority_raise_rule.json) that OpenRegister's engine runs;
 * this controller only reads it and words each threshold for a reader.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/case-priority/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CasePriorityServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Words the declared term-raise rule.
 *
 * @spec openspec/specs/case-priority/spec.md
 */
class PriorityRaiseRuleController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                       $appName  The app name.
	 * @param IRequest                     $request  The request.
	 * @param CasePriorityServiceInterface $priority Reads the declared rule.
	 * @param IL10N                        $l10n     Words the rows.
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CasePriorityServiceInterface $priority,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The thresholds of the rule as label and value rows, nearest the term last.
	 *
	 * A signed-in reader may read it: it is instance configuration that every
	 * case page already acts on, not data about a case.
	 *
	 * @return JSONResponse `{ id, rows: [{ label, value }], empty }`.
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$rule = $this->priority->termRaiseRule();
		$rows = [];
		foreach ((array)($rule['thresholds'] ?? []) as $threshold) {
			$row = $this->rowOf(threshold: $threshold);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		usort($rows, static fn (array $left, array $right): int => $right['daysToTerm'] <=> $left['daysToTerm']);

		return new JSONResponse(
			[
				'id'    => (string)($rule['id'] ?? ''),
				'rows'  => array_map(static fn (array $row): array => ['label' => $row['label'], 'value' => $row['value']], $rows),
				'empty' => $rows === [],
			]
		);
	}//end index()

	/**
	 * One threshold as a row, or null when it is not a usable threshold.
	 *
	 * @param mixed $threshold One entry of the declaration's thresholds.
	 *
	 * @return array{daysToTerm: int, label: string, value: string}|null The row.
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	private function rowOf(mixed $threshold): ?array {
		if (is_array($threshold) === false || isset($threshold['daysToTerm']) === false) {
			return null;
		}

		$days  = (int)$threshold['daysToTerm'];
		$floor = $this->priorityLabel(priority: (string)($threshold['minimumPriority'] ?? ''));
		if ($days < 0 || $floor === '') {
			return null;
		}

		$label = $this->l10n->t('On the day of the term');
		if ($days > 0) {
			$label = $this->l10n->n('Within %n day before the statutory term', 'Within %n days before the statutory term', $days);
		}

		// The highest priority has nothing above it, so "at least" would read oddly.
		$value = $this->l10n->t('at least %s', [$floor]);
		if ((string)$threshold['minimumPriority'] === 'urgent') {
			$value = $floor;
		}

		return [
			'daysToTerm' => $days,
			'label'      => $label,
			'value'      => $value,
		];
	}//end rowOf()

	/**
	 * A priority value in words, or '' for a value the model does not know.
	 *
	 * @param string $priority One of the case priority values.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	private function priorityLabel(string $priority): string {
		return match ($priority) {
			'low'    => $this->l10n->t('Low'),
			'normal' => $this->l10n->t('Normal'),
			'high'   => $this->l10n->t('High'),
			'urgent' => $this->l10n->t('Urgent'),
			default  => '',
		};
	}//end priorityLabel()
}//end class
