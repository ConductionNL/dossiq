<?php

/**
 * Stub of OpenRegister's BulkActionOutcomeInterface, for its outcome constants only.
 *
 * `BulkJobMember` takes its four outcome constants from this interface, so the
 * stub carries the constants and nothing else. Mirrors openregister
 * `lib/BulkAction/BulkActionOutcomeInterface.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Stub
 * @package  OCA\OpenRegister\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

/**
 * An immutable per-object outcome.
 */
interface BulkActionOutcomeInterface {

	/**
	 * The action wrote this object.
	 */
	public const OUTCOME_APPLIED = 'applied';

	/**
	 * The action had nothing to do for this object.
	 */
	public const OUTCOME_SKIPPED = 'skipped';

	/**
	 * A guard refused this object.
	 */
	public const OUTCOME_REFUSED = 'refused';

	/**
	 * The write failed for this object.
	 */
	public const OUTCOME_FAILED = 'failed';
}//end interface
