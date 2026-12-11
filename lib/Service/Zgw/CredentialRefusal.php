<?php

/**
 * What a refused ZGW credential answers
 *
 * A request whose credential does not resolve is answered with the kind of
 * credential that failed and why, never the credential itself. The text is
 * the same whichever entry point refused it (the ZGW middleware or the ZGW
 * service), so it lives in one stateless reader both build.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use Throwable;

/**
 * Turns the failure a credential resolver or token validator raised into the refusal text.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class CredentialRefusal {

	/**
	 * What a refusal says, per resolver or validator message: the kind of
	 * credential that failed and why, never the credential itself. A token
	 * refusal other than expiry says only that the token is not valid, so the
	 * answer cannot be used to find out which issuers exist.
	 *
	 * @var array<string, string>
	 */
	private const REFUSALS = [
		'Unknown API key' => 'The API key is not known.',
		'Untrusted certificate header' => 'The certificate header does not come from a trusted proxy.',
		'Unknown certificate' => 'The certificate is not known.',
		'Unsupported authorization scheme' => 'The authorization scheme is not supported.',
		'Authorization service is unavailable' => 'The authorization service is unavailable.',
	];

	/**
	 * The message a refused request answers with, for the failure the
	 * resolver or the token validator raised.
	 *
	 * @param Throwable $failure The refusal.
	 *
	 * @return string The kind of credential that failed and why, without its value.
	 *
	 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/tasks.md#2.2
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function messageFor(Throwable $failure): string {
		$message = $failure->getMessage();
		if (isset(self::REFUSALS[$message]) === true) {
			return self::REFUSALS[$message];
		}

		if (stripos($message, 'expired') !== false) {
			return 'The token has expired.';
		}

		return 'The token is not valid.';
	}//end messageFor()
}//end class
