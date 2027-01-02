<?php

/**
 * Dossiq value-realignment repair-step runner.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCP\Migration\IOutput;
use Throwable;

/**
 * The run() flow every value-realignment repair step shares.
 *
 * Resolves OpenRegister, runs the rewrite under the system identity, never
 * throws, and reports skipped, failed, nothing-to-do or the repaired count.
 * The using class provides `$settingsService` and `$logger`.
 *
 * @spec exclude Shared helper of corrective data migrations, no behaviour of its own.
 */
trait RunsRealignment {
	use RunsUnderSystemIdentity;

	/**
	 * Run a realignment and report how it went.
	 *
	 * @param IOutput  $output  Output interface for progress reporting.
	 * @param string   $subject    What is realigned, as used in the skipped and failed messages.
	 * @param string   $noneMessage Message when no row needed the realignment.
	 * @param string   $doneFormat  sprintf format with one %d for the rows rewritten.
	 * @param callable $rewrite Receives the object service, returns the rows rewritten.
	 *
	 * @return void
	 *
	 * @spec exclude Shared helper of corrective data migrations, no behaviour of its own.
	 */
	private function runRealignment(IOutput $output, string $subject, string $noneMessage, string $doneFormat, callable $rewrite): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$output->info(sprintf('Dossiq: %s realignment skipped, OpenRegister unavailable.', $subject));
			return;
		}

		$repaired = 0;

		try {
			$this->withSystemIdentity(
				objectService: $objectService,
				work: function () use ($objectService, $rewrite, &$repaired): void {
					$repaired = $rewrite($objectService);
				}
			);
		} catch (Throwable $e) {
			$this->logger->error(
				sprintf('Dossiq: %s realignment failed', $subject),
				['exception' => $e->getMessage()]
			);
			$output->warning(sprintf('Dossiq: %s realignment could not run: ', $subject) . $e->getMessage());
			return;
		}

		if ($repaired === 0) {
			$output->info($noneMessage);
			return;
		}

		$output->info(sprintf($doneFormat, $repaired));
	}//end runRealignment()
}//end trait
