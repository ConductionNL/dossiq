<?php

/**
 * Who hears that a substitution was registered for them by someone else
 *
 * A coordinator who registers a waarnemer for an absent handler tells both
 * of them (handler-vervanging-waarneming, "Coordinator registers a
 * substitution on behalf of an absent handler"). The substitute is reached
 * by the substitution's own rule on its `substitute` field; this names the
 * absentee, and only when the registration was not their own: a handler who
 * registers their own cover is not told what they just did.
 *
 * OpenRegister calls it for the `expression` recipient kind of the
 * `substitutionRegisteredForAbsentee` rule (lib/Settings/register.d/62-handler-vervanging.json).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Substitution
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
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#scenario-coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Substitution;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientResolverInterface;

/**
 * The absentee of a substitution somebody else registered.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#scenario-coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
 */
final class RegisteredOnBehalfRecipients implements RecipientResolverInterface {
	/**
	 * The absentee, when the substitution names who registered it and that was someone else.
	 *
	 * A substitution without `createdBy` says nothing about who registered
	 * it, so nobody is told rather than a guess.
	 *
	 * @param ObjectEntity         $object  The substitution.
	 * @param array<string, mixed> $context The dispatch context (unused).
	 *
	 * @return array<int, string> The absentee's user id, or nobody.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The context is part of the interface.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#scenario-coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
	 */
	public function resolve(ObjectEntity $object, array $context): array {
		$data      = $object->getObject();
		$absentee  = trim((string)($data['absentee'] ?? ''));
		$createdBy = trim((string)($data['createdBy'] ?? ''));
		if ($absentee === '' || $createdBy === '' || $absentee === $createdBy) {
			return [];
		}

		return [$absentee];
	}//end resolve()
}//end class
