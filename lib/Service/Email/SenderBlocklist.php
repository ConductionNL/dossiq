<?php

/**
 * Dossiq Sender Blocklist
 *
 * Who may open a case by mail, administered as one control read from two ends
 * (design D-9). The allow half is Nextcloud Mail's trusted-sender list, read
 * through the gateway rather than copied; the block half is dossiq's own,
 * because blocking who may open a case is a case decision and not a mail
 * decision.
 *
 * 🔴 BLOCKING HERE MUST NOT BLOCK THE MAILBOX. A municipality that blocks a
 * sender in dossiq is saying "this address does not open cases", not "this
 * address may not reach anyone on this instance". Nothing in this class touches
 * Mail's own filtering, and the spec asserts that a blocked sender's mail to a
 * colleague is unaffected.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SenderBlocklistInterface;
use OCP\IAppConfig;
use Override;

/**
 * The administered answer to who may open a case by mail.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
class SenderBlocklist implements SenderBlocklistInterface {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig           $appConfig Instance configuration.
	 * @param MailGatewayInterface $gateway   The mail gateway, for the allow half.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly MailGatewayInterface $gateway,
	) {
	}//end __construct()

	/**
	 * The blocked entries an administrator has written.
	 *
	 * @return array<int, string> The entries, lowercased.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function entries(): array {
		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, self::BLOCKLIST_KEY, '');
		$parts = preg_split('/[\s,;]+/', strtolower(trim($raw)));
		if ($parts === false) {
			return [];
		}

		return array_values(array_unique(array_filter($parts)));
	}//end entries()

	/**
	 * Replace the block half.
	 *
	 * @param array<int, string> $entries The addresses and domains to block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function replace(array $entries): void {
		$cleaned = [];
		foreach ($entries as $entry) {
			$value = strtolower(trim($entry));
			if ($value === '') {
				continue;
			}

			$cleaned[] = $value;
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::BLOCKLIST_KEY,
			implode(',', array_values(array_unique($cleaned)))
		);
	}//end replace()

	/**
	 * Whether an address may not open a case.
	 *
	 * An entry matches the whole address, or a whole domain when it is written
	 * as `@gemeente.nl`. A bare domain without the `@` is deliberately NOT a
	 * domain match: `example.nl` would otherwise also block
	 * `notexample.nl`, and a blocklist that blocks more than it says is worse
	 * than one that blocks less.
	 *
	 * @param string $email The sender address.
	 *
	 * @return boolean True when the address is blocked.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function blocks(string $email): bool {
		$address = (new MailAddress())->bare(value: $email);
		if ($address === '') {
			return false;
		}

		$domain = strstr($address, '@');
		foreach ($this->entries() as $entry) {
			if (self::matches(entry: $entry, address: $address, domain: $domain) === true) {
				return true;
			}
		}

		return false;
	}//end blocks()

	/**
	 * Whether one blocklist entry names this address, or its whole domain as `@domain`.
	 *
	 * @param string       $entry   The entry.
	 * @param string       $address The bare address.
	 * @param string|false $domain  The address's `@domain` part.
	 *
	 * @return boolean True when the entry blocks the address.
	 */
	private static function matches(string $entry, string $address, string|false $domain): bool {
		if ($entry === $address) {
			return true;
		}

		return str_starts_with($entry, '@') === true && $domain === $entry;
	}//end matches()

	/**
	 * Whether Nextcloud Mail's trusted-sender list carries this address.
	 *
	 * @param string $email The sender address.
	 *
	 * @return boolean True when the address is on the allow half.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function allows(string $email): bool {
		$address = (new MailAddress())->bare(value: $email);
		if ($address === '') {
			return false;
		}

		return $this->gateway->isTrustedSender($address);
	}//end allows()
}//end class
