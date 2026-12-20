<?php

/**
 * Whether a recorded consent names an external party among its recipients.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseMeeting
 * @author   Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseMeeting;

/**
 * The matching rule behind CaseMeetingPanel::consentFor(): a consent counts
 * for a party when it is not withdrawn and one of its recipients and the
 * party's name hold each other ("GGD" and "jeugdarts, GGD").
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */
final class ConsentRecipients {

	/**
	 * Whether a consent is a standing (not withdrawn) one that names the party.
	 *
	 * @param mixed  $consent One entry of the case's consents.
	 * @param string $wanted  The party, lower-cased and trimmed.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public function isStandingFor(mixed $consent, string $wanted): bool {
		return is_array($consent) === true
			&& ($consent['withdrawn'] ?? false) !== true
			&& $this->namesParty(consent: $consent, wanted: $wanted) === true;
	}//end isStandingFor()

	/**
	 * Whether a consent names the party among its recipients, either name holding the other.
	 *
	 * @param array<string, mixed> $consent The consent.
	 * @param string               $wanted  The party, lower-cased and trimmed.
	 *
	 * @return bool True when a recipient matches.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public function namesParty(array $consent, string $wanted): bool {
		foreach ((array)($consent['recipientParties'] ?? []) as $recipient) {
			$named = mb_strtolower(trim((string)$recipient));
			if ($named !== '' && (str_contains($named, $wanted) === true || str_contains($wanted, $named) === true)) {
				return true;
			}
		}

		return false;
	}//end namesParty()
}//end class
