<?php

/**
 * Where an acknowledgement is delivered: the case contacts, the portal's list of citizen fields, and the case's documents.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\PortalContributionProviderInterface;
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\Notification\AcknowledgementLetterFiling;

/**
 * Where an acknowledgement is delivered: the case contacts, the portal's list of citizen fields, and the case's documents.
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */
final class AcknowledgementDelivery {
	/**
	 * Constructor.
	 *
	 * @param CaseContactDirectory                $contacts The addresses registered on a case.
	 * @param PortalContributionProviderInterface $portal   The one list of case fields a citizen may see.
	 * @param AcknowledgementLetterFiling|null    $filing   Files the sent letter on the case. Null only in legacy fixtures.
	 */
	public function __construct(
		public readonly CaseContactDirectory $contacts,
		public readonly PortalContributionProviderInterface $portal,
		public readonly ?AcknowledgementLetterFiling $filing = null,
	) {
	}//end __construct()
}//end class
