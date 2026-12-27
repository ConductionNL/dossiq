<?php

/**
 * Dossiq Rename Answered Consultation Status Repair Step
 *
 * An advice request that has been answered stored the half-Dutch status
 * `advice_uitgebracht`. Its English name is `advice_given` (dossiq#10667); this
 * step moves the stored rows over.
 *
 * Schema-scoped: `status` is a column on many schemas, so only the
 * `consultation` schema is rewritten. Idempotent: a moved row no longer matches
 * the filter.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * Repair step giving an answered advice request its English status name.
 *
 * @spec exclude Data migration for the English name of the answered consultation status.
 */
class RenameAnsweredConsultationStatus implements IRepairStep {
	use RunsUnderSystemIdentity;

	/**
	 * Schema slug => property => the old stored value => the English one.
	 *
	 * @var array<string, array<string, array<string, string>>>
	 */
	private const REALIGNMENTS = [
		'consultation' => [
			'status' => ['advice_uitgebracht' => 'advice_given'],
		],
	];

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
	 * @spec exclude Data migration for the English name of the answered consultation status.
	 */
	#[Override]
	public function getName(): string {
		return 'Rename the answered Dossiq consultation status to advice_given';
	}//end getName()

	/**
	 * Move every stored answered status over.
	 *
	 * NEVER throws: an upgrade that dies here leaves the instance worse off
	 * than a value left in English does.
	 *
	 * @param IOutput $output Output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec exclude Data migration for the English name of the answered consultation status.
	 */
	#[Override]
	public function run(IOutput $output): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$output->info('Dossiq: answered consultation status rename skipped, OpenRegister unavailable.');
			return;
		}

		$repaired = 0;

		try {
			$this->withSystemIdentity(
				objectService: $objectService,
				work: function () use ($objectService, &$repaired): void {
					$repaired = $this->realignAll(objectService: $objectService);
				}
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: answered consultation status rename failed',
				['exception' => $e->getMessage()]
			);
			$output->warning('Dossiq: answered consultation status rename could not run: ' . $e->getMessage());
			return;
		}

		if ($repaired === 0) {
			$output->info('Dossiq: no rows needed the answered consultation status rename.');
			return;
		}

		$output->info(sprintf('Dossiq: realigned the answered consultation status on %d row(s).', $repaired));
	}//end run()

	/**
	 * Walk every schema, property and value pair.
	 *
	 * @param object $objectService OpenRegister's object service.
	 *
	 * @return integer The number of rows rewritten.
	 */
	private function realignAll(object $objectService): int {
		$rewriter = new StoredValueRewriter(objectService: $objectService);
		$repaired = 0;

		foreach (self::REALIGNMENTS as $schema => $properties) {
			foreach ($this->schemaRewrites(schema: (string)$schema, properties: $properties) as $rewrite) {
				$repaired += $rewriter->rewrite(rewrite: $rewrite);
			}
		}

		return $repaired;
	}//end realignAll()

	/**
	 * The value rewrites one schema declares, property by property, in declaration order.
	 *
	 * @param string                               $schema     The schema slug.
	 * @param array<string, array<string, string>> $properties Property => wrong value => right value.
	 *
	 * @return array<int, ValueRewrite> The rewrites.
	 */
	private function schemaRewrites(string $schema, array $properties): array {
		$rewrites = [];
		foreach ($properties as $property => $values) {
			foreach ($values as $wrong => $right) {
				$rewrite = new ValueRewrite();
				$rewrite->schema = $schema;
				$rewrite->property = (string)$property;
				$rewrite->wrong = (string)$wrong;
				$rewrite->right = $right;
				$rewrites[] = $rewrite;
			}
		}

		return $rewrites;
	}//end schemaRewrites()
}//end class
