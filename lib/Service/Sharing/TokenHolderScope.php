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
 * The other instance calls the public federation endpoints with no Nextcloud
 * session: the share token is its only credential. OpenRegister reads and
 * writes as the session user, so for that caller every object is out of
 * reach. The share it may act on was not found, a 500 came back, and a list
 * was empty (dossiq#1296, measured between two live instances).
 *
 * The token is checked and bound to ONE target before this runs: the share it
 * was minted for must name exactly the federated share or transfer the call
 * names. Only that bound operation runs in OpenRegister's system scope, the
 * same way OpenRegister's own token reads run without RBAC once the token
 * matched its target. Never call this before the token check.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
 */
final class TokenHolderScope {
	/**
	 * Run the operation in OpenRegister's system scope.
	 *
	 * The `method_exists()` guard keeps an OpenRegister that predates
	 * `runAsSystem()` working as before, running the operation directly.
	 *
	 * @param object   $objectService The OpenRegister ObjectService.
	 * @param callable $operation     The operation on the token's bound target.
	 *
	 * @return mixed Whatever the operation returns.
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
	 */
	public static function run(object $objectService, callable $operation): mixed {
		if (method_exists($objectService, 'runAsSystem') === true) {
			return $objectService->runAsSystem($operation);
		}

		return $operation();
	}//end run()
}//end class
