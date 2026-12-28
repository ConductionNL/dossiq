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
	 * than a value left in the old name does.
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

		$rewrite           = new ValueRewrite();
		$rewrite->schema   = 'consultation';
		$rewrite->property = 'status';
		$rewrite->wrong    = 'advice_uitgebracht';
		$rewrite->right    = 'advice_given';
		$moved             = 0;

		try {
			$this->withSystemIdentity(
				objectService: $objectService,
				work: static function () use ($objectService, $rewrite, &$moved): void {
					$moved = (new StoredValueRewriter(objectService: $objectService))->rewrite(rewrite: $rewrite);
				}
			);
		} catch (Throwable $failure) {
			$this->logger->error('Dossiq: answered consultation status rename failed', ['exception' => $failure->getMessage()]);
			$output->warning('Dossiq: answered consultation status rename could not run: ' . $failure->getMessage());
			return;
		}

		if ($moved === 0) {
			$output->info('Dossiq: no rows needed the answered consultation status rename.');
			return;
		}

		$output->info(sprintf('Dossiq: realigned the answered consultation status on %d row(s).', $moved));
	}//end run()
}//end class
