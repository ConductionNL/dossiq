<?php

/**
 * ScoringSheet
 *
 * Scores the submissions of a case with the scoring formula the case names.
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Scoring
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Scoring;

use InvalidArgumentException;
use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ScoringSheetInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IL10N;
use Override;

/**
 * The scoring sheet of a case.
 *
 * Where each value of the formula comes from, in this order:
 *  - `price` is the submission's own price and `lowestPrice` the lowest price
 *    among the case's scorable submissions; both are read, never entered.
 *  - A value the case holds under the variable's own name (a field such as
 *    `maxPoints` or `qualityWeight`) is fixed for every submission.
 *  - Every other variable is an input the evaluator enters per submission
 *    (`quality` in the price-quality formula).
 *
 * The case names its formula in `scoringFormula`, the key of a
 * `scoringFormula` record. A lot (a sub-case) that names none is scored by the
 * formula of the tender its submissions point at.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Scoring
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ScoringSheet implements ScoringSheetInterface {
	use SearchesObjects;


	/**
	 * The case field that names the formula by its key.
	 *
	 * @var string
	 */
	public const FORMULA_FIELD = 'scoringFormula';

	/**
	 * The variables read from the submissions rather than entered or held by the case.
	 *
	 * @var list<string>
	 */
	public const DERIVED = ['price', 'lowestPrice'];

	/**
	 * The evaluation states the evaluator may still change.
	 *
	 * @var list<string>
	 */
	public const OPEN_EVALUATION_STATES = ['draft', 'submitted'];

	/**
	 * The state an evaluation is created in: its lifecycle's initial state.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private const EVALUATION_INITIAL_STATE = 'draft';

	/**
	 * The state a scored evaluation is handed in to, through the `submit` transition.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private const EVALUATION_SUBMITTED_STATE = 'submitted';

	/**
	 * Constructor.
	 *
	 * @param SettingsService           $settings      The settings, which hand out the ObjectService.
	 * @param ScoringRecords            $records       Reads the submissions, evaluations and formulas.
	 * @param CaseObjectReaderInterface $cases         Reads a case by uuid.
	 * @param IL10N                     $l10n          Translates the refusals.
	 * @param FormulaScorer             $scorer        Evaluates a formula.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a stored row as an array.
	 * @param ScoringValue              $value         Reads numbers, case answers, ids and prices.
	 * @param CriterionScorer|null      $criteria      Scores per award criterion; built from the l10n when null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly ScoringRecords $records,
		private readonly CaseObjectReaderInterface $cases,
		private readonly IL10N $l10n,
		private readonly FormulaScorer $scorer = new FormulaScorer(),
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
		private readonly ScoringValue $value = new ScoringValue(),
		private ?CriterionScorer $criteria = null,
	) {
		$this->criteria ??= new CriterionScorer(l10n: $this->l10n);
	}//end __construct()

	/**
	 * The scoring sheet of a case.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $userId The evaluator's user id.
	 *
	 * @return array<string, mixed> The sheet.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	#[Override]
	public function forCase(string $caseId, string $userId): array {
		$submissions = $this->records->scorableSubmissions(caseId: $caseId);
		$formula     = $this->formulaFor(caseId: $caseId, submissions: $submissions);
		$criteria    = $this->criteria->inputs(criteria: $this->records->criteriaOf(caseId: $caseId));
		if (isset($formula['refusal']) === true && $criteria === []) {
			return ['formula' => null, 'inputs' => [], 'fixed' => [], 'submissions' => [], 'refusal' => $formula['refusal']];
		}

		$rows = $this->rowsFor(submissions: $submissions, userId: $userId);

		return array_merge(
			$this->methodOf(formula: $formula, criteria: $criteria),
			['submissions' => $rows, 'refusal' => $this->noBidRefusal(rows: $rows)]
		);
	}//end forCase()

	/**
	 * Why the sheet cannot be scored when no admissible bid is on it, null otherwise.
	 *
	 * @param list<array<string, mixed>> $rows The sheet rows.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function noBidRefusal(array $rows): ?string {
		if ($rows === []) {
			return $this->l10n->t('There is no admissible bid to score on this case.');
		}

		return null;
	}//end noBidRefusal()

	/**
	 * One sheet row per scorable submission, with the evaluator's own totals and scores.
	 *
	 * @param list<array<string, mixed>> $submissions The scorable submissions.
	 * @param string                     $userId      The evaluator's user id.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function rowsFor(array $submissions, string $userId): array {
		$evaluations = $this->records->evaluationsBy(userId: $userId, submissions: $submissions);
		$rows        = [];
		foreach ($submissions as $submission) {
			$rows[] = $this->rowOf(submission: $submission, evaluations: $evaluations);
		}

		return $rows;
	}//end rowsFor()

	/**
	 * The sheet row of one submission.
	 *
	 * @param array<string, mixed>                $submission  The submission.
	 * @param array<string, array<string, mixed>> $evaluations The evaluator's evaluations, by submission id.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function rowOf(array $submission, array $evaluations): array {
		$id = $this->value->idOf(row: $submission);
		return [
			'id' => $id,
			'label' => $this->value->labelOf(submission: $submission),
			'price' => $this->value->numberOf(value: ($submission['priceAmount'] ?? null)),
			'total' => $this->value->numberOf(value: ($evaluations[$id]['weightedTotal'] ?? null)),
			'scores' => (array)($evaluations[$id]['criterionScores'] ?? []),
			'state' => (string)($submission['state'] ?? ''),
			'lot' => (string)($submission['lot'] ?? ''),
		];
	}//end rowOf()

	/**
	 * What the evaluator enters: a score per award criterion when the tender
	 * names its criteria (REQ-EVA-001), the formula's own inputs otherwise.
	 *
	 * @param array<string, mixed>  $formula  The formula, or its refusal.
	 * @param array<string, string> $criteria Labels by criterion key; empty when the tender names none.
	 *
	 * @return array<string, mixed> `formula`, `inputs`, `inputLabels` and `fixed`.
	 */
	private function methodOf(array $formula, array $criteria): array {
		$title = null;
		if (isset($formula['refusal']) === false) {
			$title = ['key' => $formula['key'], 'title' => (string)($formula['record']['title'] ?? $formula['key'])];
		}

		if ($criteria !== []) {
			return ['formula' => $title, 'inputs' => array_keys($criteria), 'inputLabels' => $criteria, 'fixed' => []];
		}

		return ['formula' => $title, 'inputs' => $formula['inputs'], 'inputLabels' => [], 'fixed' => $formula['fixed']];
	}//end methodOf()

	/**
	 * Score one submission and store the caller's evaluation of it.
	 *
	 * @param string               $caseId       The case uuid.
	 * @param string               $submissionId The submission uuid.
	 * @param array<string, mixed> $scores       The evaluator's value per input.
	 * @param string               $userId       The evaluator's user id.
	 *
	 * @return array<string, mixed> `{evaluationId, total}` or `{refusal}`.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	#[Override]
	public function score(string $caseId, string $submissionId, array $scores, string $userId): array {
		$submissions = $this->records->scorableSubmissions(caseId: $caseId);
		$submission  = $this->submissionById(submissions: $submissions, submissionId: $submissionId);
		if ($submission === null) {
			return ['refusal' => $this->l10n->t('Only an admissible bid on this case can be scored.')];
		}

		$scored  = $this->scored(caseId: $caseId, submission: $submission, submissions: $submissions, scores: $scores);
		$changes = ['criterionScores' => $scored['entered'] ?? [], 'weightedTotal' => $scored['total'] ?? 0.0];
		$stored  = match (isset($scored['refusal'])) {
			true    => $scored,
			default => $this->storeEvaluation(
				submission: $submission,
				evaluation: ['caseId' => $caseId, 'evaluator' => $userId, 'changes' => $changes]
			),
		};
		if (isset($stored['refusal']) === true) {
			return $stored;
		}

		return ['evaluationId' => $stored['id'], 'total' => $scored['total']];
	}//end score()

	/**
	 * The entered scores and the total: per award criterion when the tender
	 * names its criteria, with the formula otherwise.
	 *
	 * @param string                           $caseId      The case uuid.
	 * @param array<string, mixed>             $submission  The bid.
	 * @param array<int, array<string, mixed>> $submissions The admissible bids.
	 * @param array<string, mixed>             $scores      The entered values.
	 *
	 * @return array{entered: array<string, float>, total: float}|array{refusal: string}
	 */
	private function scored(string $caseId, array $submission, array $submissions, array $scores): array {
		$criteria = $this->records->criteriaOf(caseId: $caseId);
		if ($criteria !== []) {
			return $this->criteria->score(criteria: $criteria, scores: $scores);
		}

		$formula = $this->formulaFor(caseId: $caseId, submissions: $submissions);
		if (isset($formula['refusal']) === true) {
			return ['refusal' => $formula['refusal']];
		}

		$values = $this->valuesFor(formula: $formula, submission: $submission, submissions: $submissions, scores: $scores);
		if (isset($values['refusal']) === true) {
			return ['refusal' => $values['refusal']];
		}

		try {
			$total = round($this->scorer->score(formula: $formula['record'], values: $values['values']), 2);
		} catch (InvalidArgumentException $e) {
			return ['refusal' => $this->l10n->t('The scoring formula could not be applied: %s', [$e->getMessage()])];
		}

		return ['entered' => $values['entered'], 'total' => $total];
	}//end score()

	/**
	 * The formula the case scores by, split into fixed values and inputs.
	 *
	 * @param string                           $caseId      The case uuid.
	 * @param list<array<string, mixed>>       $submissions The case's scorable submissions.
	 *
	 * @return array<string, mixed> `{key, record, fixed, inputs}` or `{refusal}`.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function formulaFor(string $caseId, array $submissions): array {
		$case = $this->formulaCase(caseId: $caseId, submissions: $submissions);
		$key  = trim((string)$this->value->caseValue(case: $case, field: self::FORMULA_FIELD));
		if ($key === '') {
			return ['refusal' => $this->l10n->t('This case names no scoring formula. Set the scoring formula on the case first.')];
		}

		$record = $this->records->formulaRecord(key: $key);
		if ($record === null) {
			return ['refusal' => $this->l10n->t('The scoring formula "%s" is not in the register, or may no longer be chosen.', [$key])];
		}

		$fixed  = [];
		$inputs = [];
		foreach ((array)($record['variables'] ?? []) as $variable) {
			$name = (string)$variable;
			if ($name === '' || in_array($name, self::DERIVED, true) === true) {
				continue;
			}

			$value = $this->value->numberOf(value: $this->value->caseValue(case: $case, field: $name));
			if ($value !== null) {
				$fixed[$name] = $value;
				continue;
			}

			$inputs[] = $name;
		}

		return ['key' => $key, 'record' => $record, 'fixed' => $fixed, 'inputs' => $inputs];
	}//end formulaFor()

	/**
	 * The case that names the formula: the case itself, or the tender its
	 * submissions point at when the case (a lot) names none.
	 *
	 * @param string                     $caseId      The case uuid.
	 * @param list<array<string, mixed>> $submissions The case's scorable submissions.
	 *
	 * @return array<string, mixed> The case, or [] when it cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function formulaCase(string $caseId, array $submissions): array {
		$case = ($this->cases->fetchCaseById(caseUuid: $caseId) ?? []);
		if (trim((string)$this->value->caseValue(case: $case, field: self::FORMULA_FIELD)) !== '') {
			return $case;
		}

		foreach ($submissions as $submission) {
			$tender = (string)($submission['tender'] ?? '');
			if ($tender !== '' && $tender !== $caseId) {
				return ($this->cases->fetchCaseById(caseUuid: $tender) ?? $case);
			}
		}

		return $case;
	}//end formulaCase()

	/**
	 * Every value the formula needs for one submission, or why one is missing.
	 *
	 * @param array<string, mixed>       $formula     The formula split as formulaFor() answers it.
	 * @param array<string, mixed>       $submission  The submission being scored.
	 * @param list<array<string, mixed>> $submissions The case's scorable submissions.
	 * @param array<string, mixed>       $scores      The evaluator's values.
	 *
	 * @return array<string, mixed> `{values, entered}` or `{refusal}`.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function valuesFor(array $formula, array $submission, array $submissions, array $scores): array {
		$entered = [];
		foreach ($formula['inputs'] as $input) {
			$value = $this->value->numberOf(value: ($scores[$input] ?? null));
			if ($value === null) {
				return ['refusal' => $this->l10n->t('Enter a number for %s.', [$input])];
			}

			$entered[$input] = $value;
		}

		$values    = ($formula['fixed'] + $entered);
		$variables = array_map('strval', (array)($formula['record']['variables'] ?? []));
		if (array_intersect(self::DERIVED, $variables) !== []) {
			$price  = $this->value->numberOf(value: ($submission['priceAmount'] ?? null));
			$lowest = $this->value->lowestPriceOf(submissions: $submissions);
			if ($price === null || $price <= 0.0 || $lowest === null) {
				return ['refusal' => $this->l10n->t('This bid names no price, and the scoring formula scores the price.')];
			}

			$values['price']       = $price;
			$values['lowestPrice'] = $lowest;
		}

		return ['values' => $values, 'entered' => $entered];
	}//end valuesFor()

	/**
	 * Create or update the caller's evaluation of the submission.
	 *
	 * @param array<string, mixed> $submission The submission.
	 * @param array<string, mixed> $evaluation The case uuid (caseId), the evaluator (evaluator), the entered values and total (changes).
	 *
	 * @return array<string, mixed> `{id}` or `{refusal}`.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function storeEvaluation(array $submission, array $evaluation): array {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			return ['refusal' => $this->l10n->t('The register cannot be reached. Try again later.')];
		}

		$existing = $this->existingEvaluation(submission: $submission, evaluator: $evaluation['evaluator']);
		if ($existing === null) {
			return ['id' => $this->createEvaluation(objectService: $objectService, draft: [$submission, $evaluation])];
		}

		if (in_array((string)($existing['state'] ?? ''), self::OPEN_EVALUATION_STATES, true) === false) {
			return ['refusal' => $this->l10n->t('Your evaluation of this bid is no longer open, so its score cannot change.')];
		}

		// Only the score changes: a partial write, so the evaluation's notes
		// and attachments stay as they are.
		$patch = ['id' => $this->value->idOf(row: $existing), 'changes' => $evaluation['changes']];
		return ['id' => $this->patchEvaluation(objectService: $objectService, patch: $patch)];
	}//end storeEvaluation()

	/**
	 * The caller's stored evaluation of the submission, if any.
	 *
	 * @param array<string, mixed> $submission The submission.
	 * @param string               $evaluator  The evaluator's user id.
	 *
	 * @return array<string, mixed>|null The evaluation, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function existingEvaluation(array $submission, string $evaluator): ?array {
		$submissionId = $this->value->idOf(row: $submission);

		return ($this->records->evaluationsBy(userId: $evaluator, submissions: [$submission])[$submissionId] ?? null);
	}//end existingEvaluation()

	/**
	 * The new evaluation row of the submission, in its initial state.
	 *
	 * @param array<string, mixed> $submission The submission.
	 * @param array{caseId: string, evaluator: string, changes: array<string, mixed>} $evaluation The case, the evaluator and the values.
	 *
	 * @return array<string, mixed> The row to save.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function newEvaluation(array $submission, array $evaluation): array {
		return [
			'bid' => $this->value->idOf(row: $submission),
			'tender' => (string)($submission['tender'] ?? $evaluation['caseId']),
			'evaluator' => $evaluation['evaluator'],
			'criterionScores' => $evaluation['changes']['criterionScores'],
			'weightedTotal' => $evaluation['changes']['weightedTotal'],
			'state' => self::EVALUATION_INITIAL_STATE,
		];
	}//end newEvaluation()

	/**
	 * Save a new evaluation and hand it in, and answer its id.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>} $draft The submission and the evaluation, as storeEvaluation() takes them.
	 *
	 * @return string The evaluation's id.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function createEvaluation($objectService, array $draft): string {
		$saved = $objectService->saveObject(
			object: $this->newEvaluation(submission: $draft[0], evaluation: $draft[1]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: AppIdentity::REGISTER_SLUG, schema: ScoringRecords::EVALUATION_SCHEMA)
			)
		);

		$normalised = $this->rowNormaliser->normalise(row: $saved);
		$id         = $this->value->idOf(row: $normalised['data']);
		if ($id === '') {
			$id = (string)$normalised['uuid'];
		}

		// The evaluation's lifecycle starts in draft (register.d/88-tender-records.json);
		// OpenRegister refuses any other state at create. Handing in the score is its
		// `submit` transition, so the stored evaluation reads submitted as before.
		return $this->patchEvaluation(objectService: $objectService, patch: ['id' => $id, 'changes' => ['state' => self::EVALUATION_SUBMITTED_STATE]]);
	}//end createEvaluation()

	/**
	 * Write only the given fields of an evaluation, and answer its id.
	 *
	 * @param object                                            $objectService The OpenRegister object service.
	 * @param array{id: string, changes: array<string, mixed>} $patch         The evaluation's id and the fields to write.
	 *
	 * @return string The evaluation's id.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function patchEvaluation($objectService, array $patch): string {
		$this->patchObjectAsArray(
			objectService: $objectService,
			register: AppIdentity::REGISTER_SLUG,
			schema: ScoringRecords::EVALUATION_SCHEMA,
			id: $patch['id'],
			changes: $patch['changes']
		);

		return $patch['id'];
	}//end patchEvaluation()

	/**
	 * One scorable submission by id.
	 *
	 * @param list<array<string, mixed>> $submissions  The case's scorable submissions.
	 * @param string                     $submissionId The id asked for.
	 *
	 * @return array<string, mixed>|null The submission.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function submissionById(array $submissions, string $submissionId): ?array {
		foreach ($submissions as $submission) {
			if ($submissionId !== '' && $this->value->idOf(row: $submission) === $submissionId) {
				return $submission;
			}
		}

		return null;
	}//end submissionById()

}//end class
