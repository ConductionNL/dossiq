<?php

/**
 * Dossiq Own Notification Loop Filter
 *
 * This app's own notification, delivered back into the intake folder, is the
 * start of a loop: it names a case in its subject, so it would be filed on that
 * case, which would notify, which would arrive again.
 *
 * Two signals, and the header is the reliable one. Every message this app sends
 * carries `X-Dossiq-Notification`, so a message carrying it is ours by
 * construction. The from-address comparison is the fallback for mail sent
 * before that header existed, and for a relay that stripped it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email\Filters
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

namespace OCA\Dossiq\Service\Email\Filters;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Email\InboundMessage;
use OCP\IAppConfig;
use Override;

/**
 * Refuses a message this app sent itself.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
class OwnNotificationLoopFilter implements InboundMailFilter {

	/**
	 * The name the intake log records.
	 */
	public const NAME = 'own-notification-loop';

	/**
	 * The header every message dossiq sends carries.
	 */
	public const NOTIFICATION_HEADER = 'X-Dossiq-Notification';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Instance configuration, for the from-address.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The name the intake log records.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function name(): string {
		return self::NAME;
	}//end name()

	/**
	 * Where this filter sits in the declared order.
	 *
	 * First. A loop is the one outcome that gets worse the longer it runs, so
	 * it is cut before any filter that has to read the body.
	 *
	 * @return integer The order.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function order(): int {
		return 10;
	}//end order()

	/**
	 * Whether this app sent this message.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return FilterVerdict Reject when it is ours, pass otherwise.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function decide(InboundMessage $message): FilterVerdict {
		if ($message->hasHeader(name: self::NOTIFICATION_HEADER) === true) {
			return new FilterVerdict(
				outcome: FilterOutcome::REJECT,
				filterName: self::NAME,
				reason: 'The message carries ' . self::NOTIFICATION_HEADER . ', so dossiq sent it.'
			);
		}

		return $this->senderVerdict(message: $message);
	}//end decide()

	/**
	 * Reject a message whose sender is this instance's own from-address.
	 *
	 * @param InboundMessage $message The inbound message.
	 *
	 * @return FilterVerdict The verdict.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function senderVerdict(InboundMessage $message): FilterVerdict {
		$ourAddress = $this->ourAddress();
		if ($ourAddress === '') {
			return new FilterVerdict(outcome: FilterOutcome::PASS, filterName: self::NAME);
		}

		if ($message->senderAddress() === $ourAddress) {
			return new FilterVerdict(
				outcome: FilterOutcome::REJECT,
				filterName: self::NAME,
				reason: 'The sender is this instance\'s own from-address, so the message came back to us.'
			);
		}

		return new FilterVerdict(outcome: FilterOutcome::PASS, filterName: self::NAME);
	}//end senderVerdict()

	/**
	 * This instance's own from-address, lower-cased, or '' when none is set.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function ourAddress(): string {
		return strtolower(trim(
			$this->appConfig->getValueString(AppIdentity::APP_ID, 'email_from_address', '')
		));
	}//end ourAddress()
}//end class
