<?php

/**
 * Runs one operation for the holder of a verified federated share token.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Sharing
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

namespace OCA\Dossiq\Service\Sharing;

/**
 * Runs one operation for the holder of a verified federated share token.
 *
 * For a store that holds OpenRegister's object service in `$objectService`.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
 */
trait RunsAsTokenHolder {
	/**
	 * Run one operation for the holder of a verified federated share token.
	 *
	 * The other instance calls the public federation endpoints with no
	 * Nextcloud session: the share token is its only credential, and
	 * OpenRegister reads and writes as the session user. For that caller a
	 * share or transfer was not found (a 500) and an activity stream read
	 * empty, measured between two live instances (dossiq#1296). The token is
	 * checked and bound to the one share or transfer the call names BEFORE
	 * this runs. Only then does that operation run in OpenRegister's system
	 * scope, the way OpenRegister's own token reads skip RBAC once the token
	 * matched its target. An OpenRegister without `runAsSystem()` runs the
	 * operation as it is.
	 *
	 * @param callable $operation The operation on the bound share or transfer.
	 *
	 * @return mixed Whatever the operation returns.
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
	 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-accepts-a-transfer-addressed-to-it-via-its-scoped-token
	 */
	public function runAsTokenHolder(callable $operation): mixed {
		if (method_exists($this->objectService, 'runAsSystem') === true) {
			return $this->objectService->runAsSystem($operation);
		}

		return $operation();
	}//end runAsTokenHolder()
}//end trait
