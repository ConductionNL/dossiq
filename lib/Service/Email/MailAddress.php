<?php

/**
 * Dossiq Mail Address
 *
 * The bare address in a `From`, `To` or typed-in value, so a sender list, a
 * bounce and the intake log compare addresses and not display names.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

/**
 * Reads the bare address out of a header value. Holds no state.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
final class MailAddress {

	/**
	 * Pull the bare address out of a `Name <a@b>` style value.
	 *
	 * @param string $value The header value.
	 *
	 * @return string The address, lowercased.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function bare(string $value): string {
		if (preg_match('/<([^<>]+)>/', $value, $matches) === 1) {
			return strtolower(trim($matches[1]));
		}

		return strtolower(trim($value));
	}//end bare()
}//end class
