<?php

/**
 * Dossiq Report Decision Tables Connection Repair Step.
 *
 * Tells integriq, at every upgrade, whether OpenRegister's decision-tables
 * register can be read. The Decision tables card used to be derived from
 * dossiq's decision_table_schema setting; that schema is retired
 * (dossiq#10473), so the card is now reported.
 *
 * Not an install step: on a fresh install integriq creates dossiq's rows on
 * the AppEnableEvent that follows the install steps, and
 * {@see \OCA\Dossiq\Listener\TemplatesConnectionListener} reports then.
 * Never throws and never fails the upgrade.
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
 * @spec openspec/specs/decision-tables/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Service\IntegrationStatusService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reports the Decision tables connection to integriq.
 *
 * @spec openspec/specs/decision-tables/spec.md
 */
class ReportDecisionTablesConnection implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param IntegrationStatusService $status Reports the templates connection.
	 * @param LoggerInterface          $logger Logger.
	 */
	public function __construct(
		private readonly IntegrationStatusService $status,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the repair-step display name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Report whether OpenRegister\'s decision-tables register can be read';
	}//end getName()

	/**
	 * Send the templates report.
	 *
	 * @param IOutput $output Output sink.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		try {
			$sent = $this->status->recordDmn();
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not report the Decision tables connection: {reason}',
				['app' => 'dossiq', 'reason' => $e->getMessage()]
			);
			return;
		}

		if ($sent === true) {
			$output->info('Dossiq: reported the Decision tables connection to Integriq.');
		}
	}//end run()
}//end class
