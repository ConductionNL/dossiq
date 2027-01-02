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
use OCA\Dossiq\Service\CasePriorityService;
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
	 * Beside the rule it answers the instance's priorities in queue order with
	 * their colour, which the rule reads: `levels`, highest first.
	 *
	 * @return JSONResponse `{ id, rows: [{ label, value }], empty, levels: [{ label, value }] }`.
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
				'id'     => (string)($rule['id'] ?? ''),
				'rows'   => array_map(static fn (array $row): array => ['label' => $row['label'], 'value' => $row['value']], $rows),
				'empty'  => $rows === [],
				'levels' => $this->levels(),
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
		if ($this->namesDays(threshold: $threshold) === false) {
			return null;
		}

		$days  = (int)$threshold['daysToTerm'];
		$floor = $this->floorLabel(threshold: $threshold);
		if ($days < 0 || $floor === '') {
			return null;
		}

		return [
			'daysToTerm' => $days,
			'label'      => $this->termLabel(days: $days),
			'value'      => $this->floorValue(floor: $floor, priority: (string)$threshold['minimumPriority']),
		];
	}//end rowOf()

	/**
	 * Whether a threshold entry is a list entry that names the days before the term.
	 *
	 * @param mixed $threshold One entry of the declaration's thresholds.
	 *
	 * @return bool True when it does.
	 */
	private function namesDays(mixed $threshold): bool {
		return is_array($threshold) === true && isset($threshold['daysToTerm']) === true;
	}//end namesDays()

	/**
	 * The label of the priority a threshold raises to, or empty when it names none.
	 *
	 * @param array<string, mixed> $threshold One entry of the declaration's thresholds.
	 *
	 * @return string The label.
	 */
	private function floorLabel(array $threshold): string {
		return $this->priorityLabel(priority: (string)($threshold['minimumPriority'] ?? ''));
	}//end floorLabel()

	/**
	 * The label of a threshold: the day of the term, or how many days before it.
	 *
	 * @param int $days The days before the statutory term.
	 *
	 * @return string The label.
	 */
	private function termLabel(int $days): string {
		if ($days > 0) {
			return $this->l10n->n('Within %n day before the statutory term', 'Within %n days before the statutory term', $days);
		}

		return $this->l10n->t('On the day of the term');
	}//end termLabel()

	/**
	 * The value of a threshold: the priority it raises to, as "at least" unless nothing is above it.
	 *
	 * @param string $floor    The priority's label.
	 * @param string $priority The priority's key.
	 *
	 * @return string The value.
	 */
	private function floorValue(string $floor, string $priority): string {
		// The highest priority has nothing above it, so "at least" would read oddly.
		if ($priority === 'urgent') {
			return $floor;
		}

		return $this->l10n->t('at least %s', [$floor]);
	}//end floorValue()

	/**
	 * The priorities in queue order, highest first, each with where it sorts and its colour.
	 *
	 * @return array<int, array{label: string, value: string}> One row per priority.
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	private function levels(): array {
		$order = CasePriorityService::PRIORITY_ORDER;
		arsort($order);
		$last = (count($order) - 1);

		$levels   = [];
		$position = 0;
		foreach (array_keys($order) as $priority) {
			$place = $this->l10n->t('Then');
			if ($position === 0) {
				$place = $this->l10n->t('Top of the queue');
			} else if ($position === $last) {
				$place = $this->l10n->t('Bottom of the queue');
			}

			$levels[] = [
				'label' => $this->priorityLabel(priority: $priority),
				'value' => $place.', '.$this->colourLabel(colour: CasePriorityService::PRIORITY_COLOURS[$priority] ?? ''),
			];
			$position++;
		}

		return $levels;
	}//end levels()

	/**
	 * A palette colour in words.
	 *
	 * @param string $colour A name from CasePriorityService::PRIORITY_COLOURS.
	 *
	 * @return string The colour, or 'no colour' for one without a name.
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	private function colourLabel(string $colour): string {
		return match ($colour) {
			'red'    => $this->l10n->t('red'),
			'orange' => $this->l10n->t('orange'),
			'blue'   => $this->l10n->t('blue'),
			'grey'   => $this->l10n->t('grey'),
			default  => $this->l10n->t('no colour'),
		};
	}//end colourLabel()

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
