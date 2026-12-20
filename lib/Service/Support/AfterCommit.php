<?php

/**
 * Dossiq AfterCommit.
 *
 * Work that follows an object write but does not need to hold its transaction.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use OCA\OpenRegister\Db\AfterCommitQueue;

/**
 * Run work once OpenRegister's write transaction has committed, in the same request.
 *
 * An after-save listener runs inside the transaction of the save that fired it.
 * Everything it writes there keeps that transaction open, and with it every
 * lock the save took: a case's generated identifier is reserved under a row
 * lock on its sequence, so while one case create bound its terms, every other
 * case create waited. Handed to OpenRegister's after-commit queue, the work
 * runs right after the commit, before the response, and a rolled-back save
 * never runs it. Without OpenRegister's queue, or outside a transaction, it
 * runs at once, as before.
 */
class AfterCommit {
	/**
	 * Run the work after the open write transaction commits, or now.
	 *
	 * @param callable $work The work.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function run(callable $work): void {
		if (class_exists(AfterCommitQueue::class) === false) {
			$work();
			return;
		}

		// OpenRegister made defer() an instance method (its frames stay request-wide statics); an instance call also works on the older static one.
		(new AfterCommitQueue())->defer($work);
	}//end run()
}//end class
