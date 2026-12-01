<?php

/**
 * Test stub of OpenRegister's RecipientResolverInterface: the contract an app
 * implements for the `expression` notification recipient kind. Same
 * signature as openregister lib/Notifications/Service/Notification/RecipientResolverInterface.php.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;

interface RecipientResolverInterface {
	/**
	 * Resolve the recipient uids for a notification dispatch.
	 *
	 * @param ObjectEntity         $object  The object the event happened on.
	 * @param array<string, mixed> $context Trigger-specific extras.
	 *
	 * @return array<int, string> List of Nextcloud uids.
	 */
	public function resolve(ObjectEntity $object, array $context): array;
}//end interface
