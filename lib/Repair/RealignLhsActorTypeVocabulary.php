<?php

/**
 * Dossiq Realign LHS actorType Vocabulary Repair Step
 *
 * Rewrites stored `lhsRecommendation.actorType` values of `government` back to
 * `overheid` (dossiq#1596).
 *
 * WHAT WENT WRONG. `actorType` is not free vocabulary: it is one AXIS of the
 * Landelijke Handhavingsstrategie matrix, whose 48 cells are keyed
 * `severity:behaviour:actorType`. `RenameDutchValueDecisions` translated one
 * member of that axis, `overheid` -> `government`, and did not translate the
 * cells, which are stored as JSON inside the matrix's `cells` column and so
 * were never in reach of a column-level rename.
 *
 * The result was a vocabulary split down the middle. The recommendation schema
 * offered `government`; every matrix cell said `overheid`; and
 * `LhsRecommendationService::recommend()` throws when the triple misses. So a
 * quarter of the national enforcement strategy was unreachable, and it
 * presented as "Geen LHS-cel gevonden voor combinatie ..." — a message that
 * reads like bad input rather than a broken axis.
 *
 * The tell that this was a slip and not a decision: the other three axis
 * values (`burger`, `bedrijf`, `recidivist`) were never translated. A set is
 * translated whole or not at all.
 *
 * The rename entry is removed at source, so a fresh instance cannot acquire
 * this. This step exists for the instances that already ran it.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Repair\Support\StoredValueRewriter;
use OCA\Dossiq\Repair\Support\ValueRewrite;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Repair step restoring the LHS actorType axis vocabulary.
 *
 * @spec openspec/specs/lhs-decision-table/spec.md
 */
class RealignLhsActorTypeVocabulary implements IRepairStep {
	use RunsUnderSystemIdentity;

	/**
	 * The recommendation schema slug.
	 */
	private const SCHEMA_SLUG = 'lhsRecommendation';

	/**
	 * The value the bad rename produced.
	 */
	private const WRONG = 'government';

	/**
	 * The axis value every matrix cell actually uses.
	 */
	private const RIGHT = 'overheid';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsServiceInterface $settingsService,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/lhs-decision-table/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Realign Dossiq LHS actorType vocabulary (government -> overheid)';
	}//end getName()

	/**
	 * Rewrite every mis-translated recommendation.
	 *
	 * NEVER throws: an upgrade that dies here leaves the instance worse off
	 * than an unrepaired recommendation does.
	 *
	 * @param IOutput $output Output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lhs-decision-table/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$output->info('Dossiq: LHS actorType realignment skipped, OpenRegister unavailable.');
			return;
		}

		try {
			$repaired = $this->rewriteAsSystem(objectService: $objectService);
		} catch (Throwable $e) {
			$this->reportFailure(output: $output, error: $e);
			return;
		}

		$this->reportRepaired(output: $output, repaired: $repaired);
	}//end run()

	/**
	 * Rewrite the affected rows under the system identity.
	 *
	 * @param object $objectService OpenRegister's object service.
	 *
	 * @return int How many rows were rewritten.
	 *
	 * @spec openspec/specs/lhs-decision-table/spec.md
	 */
	private function rewriteAsSystem(object $objectService): int {
		$repaired = 0;

		$this->withSystemIdentity(
			objectService: $objectService,
			work: function () use ($objectService, &$repaired): void {
				$repaired = $this->rewriteRows(objectService: $objectService);
			}
		);

		return $repaired;
	}//end rewriteAsSystem()

	/**
	 * Log and report a realignment that could not run.
	 *
	 * @param IOutput   $output Output interface for progress reporting.
	 * @param Throwable $error  The failure.
	 *
	 * @return void
	 */
	private function reportFailure(IOutput $output, Throwable $error): void {
		$this->logger->error(
			'Dossiq: LHS actorType realignment failed',
			['exception' => $error->getMessage()]
		);
		$output->warning('Dossiq: LHS actorType realignment could not run: ' . $error->getMessage());
	}//end reportFailure()

	/**
	 * Report how many recommendations were realigned.
	 *
	 * @param IOutput $output   Output interface for progress reporting.
	 * @param int     $repaired How many rows were rewritten.
	 *
	 * @return void
	 */
	private function reportRepaired(IOutput $output, int $repaired): void {
		if ($repaired === 0) {
			$output->info('Dossiq: no LHS recommendations needed the actorType realignment.');
			return;
		}

		$output->info(sprintf('Dossiq: realigned actorType on %d LHS recommendation(s).', $repaired));
	}//end reportRepaired()

	/**
	 * Find and rewrite the affected rows.
	 *
	 * Filters on the WRONG value rather than reading every recommendation: the
	 * step is idempotent because a repaired row no longer matches.
	 *
	 * @param object $objectService OpenRegister's object service.
	 *
	 * @return integer The number of rows rewritten.
	 *
	 * @spec openspec/specs/lhs-decision-table/spec.md
	 */
	private function rewriteRows(object $objectService): int {
		$rewrite = new ValueRewrite();
		$rewrite->schema = self::SCHEMA_SLUG;
		$rewrite->property = 'actorType';
		$rewrite->wrong = self::WRONG;
		$rewrite->right = self::RIGHT;

		// The rewriter re-checks every row before writing: a backend that
		// ignored the filter would otherwise relabel a `burger` as `overheid`.
		return (new StoredValueRewriter(objectService: $objectService))->rewrite(rewrite: $rewrite);
	}//end rewriteRows()
}//end class
