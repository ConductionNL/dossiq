<?php

/**
 * Dossiq Report Templates Connection Repair Step.
 *
 * Tells integriq, at every upgrade, which adapter renders the decision
 * templates. Installs that predate {@see \OCA\Dossiq\Listener\TemplatesConnectionListener}
 * have a Document templates row that was never reported and reads "Not checked
 * yet" while the mock renders every beschikking (dossiq#7413). The upgrade
 * sends the report once, so that row says what is true. It reports the
 * Decision tables row too: since the decisionTable schema was retired
 * (dossiq#10473) that row comes from a probe of OpenRegister's register.
 *
 * Not an install step: on a fresh install integriq creates dossiq's rows on
 * the AppEnableEvent that follows the install steps, and the listener reports
 * then. Never throws and never fails the upgrade.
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
 * @spec openspec/specs/beschikking-generatie/spec.md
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
 * Reports the Document templates connection to integriq.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class ReportTemplatesConnection implements IRepairStep {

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
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Report which adapter renders Dossiq\'s decision templates';
	}//end getName()

	/**
	 * Send the templates report.
	 *
	 * @param IOutput $output Output sink.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		try {
			$sent = $this->status->recordReportedCards();
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not report the Document templates and Decision tables connections: {reason}',
				['app' => 'dossiq', 'reason' => $e->getMessage()]
			);
			return;
		}

		if ($sent === true) {
			$output->info('Dossiq: reported the Document templates and Decision tables connections to Integriq.');
		}
	}//end run()
}//end class
