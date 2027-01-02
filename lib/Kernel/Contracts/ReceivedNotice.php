<?php

/**
 * A notice of default as it was received: when, through which channel, the document it came with and who sent it.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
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

namespace OCA\Dossiq\Kernel\Contracts;

use DateTimeImmutable;

/**
 * A notice of default as it was received: when, through which channel, the document it came with and who sent it.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class ReceivedNotice {
	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $receiptDate  The receipt date
	 * @param string            $channel      The receipt channel
	 * @param string            $documentLink The document link; empty when none
	 * @param string            $sender       Who sent the notice; empty when not recorded
	 */
	public function __construct(
		public readonly DateTimeImmutable $receiptDate,
		public readonly string $channel,
		public readonly string $documentLink = '',
		public readonly string $sender = '',
	) {
	}//end __construct()
}//end class
