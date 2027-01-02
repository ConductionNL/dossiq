<?php

/**
 * Dossiq shared run of the vocabulary realignment repair steps.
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
 *
 * @spec exclude Shared helper of corrective data migrations, no behaviour of its own.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\Migration\IOutput;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The skip, run-as-system, log and report flow every realignment step shares.
 *
 * The using class must also use RunsUnderSystemIdentity.
 */
trait RealignsStoredValues {
	/**
	 * Run a realignment and report its outcome. NEVER throws.
	 *
	 * @param IOutput                  $output          Output interface for progress reporting.
	 * @param SettingsServiceInterface $settingsService Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface          $logger          Logger.
	 * @param string                   $subject         What is realigned, as it appears in messages.
	 * @param callable                 $realign         Takes the object service, returns the rows rewritten.
	 * @param string                   $noneMessage     Reported when no row needed the realignment.
	 * @param string                   $doneFormat      sprintf format reported with the row count.
	 *
	 * @return void
	 */
	private function runRealignment(
		IOutput $output,
		SettingsServiceInterface $settingsService,
		LoggerInterface $logger,
		string $subject,
		callable $realign,
		string $noneMessage,
		string $doneFormat,
	): void {
		$objectService = $settingsService->getObjectService();
		if ($objectService === null) {
			$output->info('Dossiq: ' . $subject . ' realignment skipped, OpenRegister unavailable.');
			return;
		}

		$repaired = 0;

		try {
			$this->withSystemIdentity(
				objectService: $objectService,
				work: function () use ($objectService, $realign, &$repaired): void {
					$repaired = $realign($objectService);
				}
			);
		} catch (Throwable $e) {
			$logger->error('Dossiq: ' . $subject . ' realignment failed', ['exception' => $e->getMessage()]);
			$output->warning('Dossiq: ' . $subject . ' realignment could not run: ' . $e->getMessage());
			return;
		}

		$output->info($repaired === 0 ? $noneMessage : sprintf($doneFormat, $repaired));
	}//end runRealignment()
}//end trait
