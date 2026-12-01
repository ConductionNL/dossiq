<?php

/**
 * Dossiq LHS Decision Table Lookup
 *
 * Answers "which intervention does the enforcement strategy prescribe for this
 * severity, behaviour and actor type" by evaluating the projected decision
 * table through OpenRegister, instead of by hand-indexing the matrix cells.
 *
 * WHY THIS EXISTS. The LHS matrix is a three-axis lookup yielding one value,
 * which is a decision table and nothing more exotic. OpenRegister already
 * carries one evaluator for those, whose own suite proves this exact shape
 * evaluates. dossiq indexed the cells into a "severity:behaviour:actorType"
 * dictionary and threw when the triple missed.
 *
 * That hand-rolled index was not merely duplicate work. It is what let the
 * shipped vocabulary split in half without anything noticing: the
 * recommendation schema offered an actorType no cell carried, and the
 * dictionary answered a miss the same way it answers genuinely bad input
 * (dossiq#1596). A declared table cannot hide that: its inputs are NAMED, so
 * the evaluator refuses what it cannot resolve rather than quietly missing.
 *
 * STORED IN OPENREGISTER (openregister#4572). The projected table lives in
 * OpenRegister's decision-tables register under `dossiq.lhs-matrix-<version>`
 * and is evaluated through its DecisionTableStore, the same store a flow step
 * names by `tableRef`.
 *
 * SOFT DEPENDENCY. An OpenRegister without the store, or an instance where the
 * projection was never run, must degrade to the matrix rather than take
 * enforcement recommendations down with it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Enforcement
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
 * @spec openspec/specs/lhs-decision-table/spec.md
 * @spec openspec/changes/decision-tables-live-in-openregister/specs/decision-tables/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Enforcement;

use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Evaluates the projected LHS decision table in OpenRegister.
 *
 * @spec openspec/changes/decision-tables-live-in-openregister/specs/decision-tables/spec.md
 */
class LhsDecisionTableLookup {

	/**
	 * The key a projected table carries before its version, before the dossiq prefix.
	 *
	 * @var string
	 */
	public const KEY_STEM = 'lhs-matrix-';

	/**
	 * Constructor.
	 *
	 * @param StoredDecisionTables $tables OpenRegister's decision-tables register.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly StoredDecisionTables $tables,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The stored key of the table projected from a matrix version.
	 *
	 * @param string $matrixVersion The matrix version.
	 *
	 * @return string The stored key, for example `dossiq.lhs-matrix-2`.
	 *
	 * @spec openspec/changes/decision-tables-live-in-openregister/specs/decision-tables/spec.md
	 */
	public function referenceFor(string $matrixVersion): string {
		$version = trim($matrixVersion);
		if ($version === '') {
			$version = '1';
		}

		return $this->tables->keyFor(key: self::KEY_STEM . $version);
	}//end referenceFor()

	/**
	 * Look up the prescribed intervention for one triple.
	 *
	 * Null is the caller's signal to fall back to the matrix: no store, no
	 * table for this version, or a table that refuses the triple. A refusal by
	 * a table that EXISTS is logged as a warning, because a declared input the
	 * table cannot resolve is exactly the defect this lookup exists to surface.
	 *
	 * @param string $matrixVersion The matrix version the table was projected from.
	 * @param string $severity The severity.
	 * @param string $behaviour The behaviour.
	 * @param string $actorType The actor type.
	 *
	 * @return string|null The intervention, or null to fall back.
	 *
	 * @spec openspec/changes/decision-tables-live-in-openregister/specs/decision-tables/spec.md
	 */
	public function intervention(
		string $matrixVersion,
		string $severity,
		string $behaviour,
		string $actorType,
	): ?string {
		$result = $this->evaluated(
			reference: $this->referenceFor(matrixVersion: $matrixVersion),
			inputs: ['severity' => $severity, 'behaviour' => $behaviour, 'actorType' => $actorType]
		);

		$intervention = ($result['outputs']['intervention'] ?? null);
		if (is_string($intervention) === true && $intervention !== '') {
			return $intervention;
		}

		return null;
	}//end intervention()

	/**
	 * The table's answer for the triple, or null (logged) when it does not answer.
	 *
	 * @param string                                                   $reference The stored key.
	 * @param array{severity: string, behaviour: string, actorType: string} $inputs    The triple.
	 *
	 * @return array<string, mixed>|null The evaluation result.
	 */
	private function evaluated(string $reference, array $inputs): ?array {
		$result = null;
		try {
			$result = $this->tables->evaluate(reference: $reference, inputs: $inputs);
		} catch (Throwable $e) {
			$this->logRefusal(failure: $e, context: ['table' => $reference, 'triple' => implode(':', $inputs)]);
		}

		return $result;
	}//end evaluated()

	/**
	 * Log why the table did not answer.
	 *
	 * A missing table is the ordinary state before the projection runs, so it
	 * is debug; anything else is a table that exists and refused.
	 *
	 * @param Throwable                              $failure What the store threw.
	 * @param array{table: string, triple: string} $context The stored key and the triple.
	 *
	 * @return void
	 */
	private function logRefusal(Throwable $failure, array $context): void {
		$context['exception'] = $failure->getMessage();
		if ($failure instanceof \UnexpectedValueException) {
			$this->logger->debug('Dossiq: no runnable LHS decision table in OpenRegister', $context);
			return;
		}

		$this->logger->warning('Dossiq: the LHS decision table refused a triple', $context);
	}//end logRefusal()
}//end class
