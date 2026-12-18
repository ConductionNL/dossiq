<?php

/**
 * A write run as a system operation where OpenRegister offers one
 *
 * OpenRegister refuses some writes outside a system operation: a readOnly
 * property ("Cannot modify readOnly properties: ...") and a schema write by
 * a user who is neither the CLI nor a SystemOperationContext. dossiq runs
 * those writes through OpenRegister's static entry point when it is there,
 * and plainly when it is not (an install without OpenRegister's context, a
 * unit run). Who may cause the write is still decided by the caller before
 * it gets here.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

/**
 * Runs one write as a system operation, or plainly without OpenRegister's context.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class SystemOperation {
	/**
	 * Run the write inside OpenRegister's system operation, or plainly when it has none.
	 *
	 * A failure of the write is not caught: the caller decides what it means.
	 *
	 * @param callable $write The write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext is OpenRegister's static entry point; this is the one place dossiq calls it.
	 */
	public function run(callable $write): void {
		if (class_exists(\OCA\OpenRegister\Service\SystemOperationContext::class) === false) {
			$write();
			return;
		}

		\OCA\OpenRegister\Service\SystemOperationContext::run($write);
	}//end run()

	/**
	 * Whether a system operation is running: OpenRegister then withholds the after-save object events.
	 *
	 * @return bool True inside OpenRegister's system operation; false without OpenRegister's context.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext is OpenRegister's static entry point; this is the one place dossiq calls it.
	 */
	public function isActive(): bool {
		if (class_exists(\OCA\OpenRegister\Service\SystemOperationContext::class) === false) {
			return false;
		}

		return \OCA\OpenRegister\Service\SystemOperationContext::isActive();
	}//end isActive()
}//end class
