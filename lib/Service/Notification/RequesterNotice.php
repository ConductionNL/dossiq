<?php

/**
 * One notice to a case's requester, as a caller hands it to RequesterNoticeSender.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

/**
 * The template a notice was rendered from, its subject and body, the moment it belongs to and the delivery options.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class RequesterNotice {
	/**
	 * Constructor.
	 *
	 * @param string               $template The template the notice was rendered from
	 * @param array<string, mixed> $rendered `subject` and `body`
	 * @param string               $moment   The moment (REQ-WRN-006)
	 * @param array<string, mixed> $options  `recipient`, `instanceId`, `dedupeKey`, `recordExtras` and `channels`,
	 *                                       as RequesterNoticeSender::send() describes them
	 */
	public function __construct(
		public readonly string $template,
		public readonly array $rendered,
		public readonly string $moment,
		public readonly array $options = [],
	) {
	}//end __construct()
}//end class
