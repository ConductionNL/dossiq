<?php

/**
 * Dossiq RunsAsServiceAccount trait
 *
 * A timed job that does its pass as the background service account: the job
 * writes `work()` and this trait runs it, or runs nothing when no usable
 * account exists.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use Override;

/**
 * Runs a job's `work()` pass as the background service account.
 *
 * The using class holds the account in a `serviceAccount` property
 * (`OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount`) and writes
 * `private function work(): void`.
 *
 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
 */
trait RunsAsServiceAccount {

	/**
	 * Run the job's pass as the service account.
	 *
	 * @param mixed $argument The job argument, unused.
	 *
	 * @return void
	 */
	#[Override]
	protected function run($argument): void {
		// Without a usable account this runs nothing: that is already logged as an
		// error and told to the admins. Nothing was read, sent or
		// written; the next run tries again.
		$this->serviceAccount->runAsWhenAvailable(operation: fn () => $this->work());
	}//end run()
}//end trait
