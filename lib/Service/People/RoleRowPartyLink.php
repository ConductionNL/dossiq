<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Gives the party a role row names a party link on its case.
 *
 * The case page's Add party form writes a `role` row. The Roles card lists the
 * case's OpenRegister party links (`/parties` of the case), and the projection
 * that exists runs the other way (a link becomes a role row), so a row saved
 * from the form was stored on the case and shown nowhere. This closes that:
 * when the row's participant is a party record (a resident, an organisation
 * or a colleague, by uuid) and the case does not link that party yet, the
 * party is linked in the row's role type, with the row's description as the
 * link note. A party the case already links, in whatever role, is left as it
 * is: the card shows it already.
 *
 * A participant that is not a uuid (a Nextcloud user id, free text) is left
 * alone: there is no party record to link. Anything OpenRegister refuses (an
 * unknown party, a role the case does not declare) is logged and the row
 * stays as saved: the row is the user's act and must not fail on the link.
 *
 * The link it makes raises a person-link event, which CaseRoleProjection
 * answers by finding this same row (case, participant, role type) and
 * bringing it up to date; the update it saves comes back here, finds the link
 * present and stops.
 *
 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
 */
class RoleRowPartyLink {

	use SearchesObjects;

	/**
	 * A party reference: an object uuid.
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * The register and the configured schemas, read and refused the one shared way.
	 *
	 * @var DossierRegisterInterface
	 */
	private readonly DossierRegisterInterface $dossierRegister;

	/**
	 * @param SettingsService $settingsService OpenRegister access and the configured register and schemas.
	 * @param LoggerInterface $logger          Says what a row could not become.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->dossierRegister = DossierRegisters::over(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Link the party a role row names on the row's case, when the case does not link it yet.
	 *
	 * @param array<string, mixed> $role The role row as saved.
	 *
	 * @return bool True when a link was made.
	 *
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
	 */
	public function link(array $role): bool {
		$request = $this->requestOf(role: $role);
		if ($request === null) {
			return false;
		}

		$service = $this->settingsService->getPartyRoleService();
		if ($service === null) {
			return false;
		}

		return $this->linkLogged(service: $service, request: $request);
	}//end link()

	/**
	 * Link the party on its case; a link that fails is logged and reads as none made.
	 *
	 * @param object                                                         $service OpenRegister's party role service.
	 * @param array{case: string, party: string, role: string, note: string} $request The link asked for.
	 *
	 * @return bool True when a link was made.
	 *
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
	 */
	private function linkLogged(object $service, array $request): bool {
		try {
			return $this->linkOn(service: $service, request: $request);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq people: the party a role row names could not be linked on its case: ' . $e->getMessage(),
				['case' => $request['case'], 'party' => $request['party'], 'role' => $request['role']]
			);
			return false;
		}
	}//end linkLogged()

	/**
	 * Link the party on its case, when the case is there and does not link it yet.
	 *
	 * @param object                                                         $service OpenRegister's party role service.
	 * @param array{case: string, party: string, role: string, note: string} $request The link asked for.
	 *
	 * @return bool True when a link was made.
	 */
	private function linkOn(object $service, array $request): bool {
		$case = $this->caseRow(caseId: $request['case']);
		if ($case === null) {
			return false;
		}

		$self     = (array)($case['@self'] ?? []);
		$schemaId = $this->schemaIdOf(self: $self);
		if ($this->isLinked(service: $service, request: $request, schemaId: $schemaId) === true) {
			return false;
		}

		call_user_func([$service, 'addParty'], $request['case'], (int)($self['register'] ?? 0), $schemaId, self::payloadOf(request: $request));

		return true;
	}//end linkOn()

	/**
	 * The party, its role and, when given, the note, as the party role service takes them.
	 *
	 * @param array{case: string, party: string, role: string, note: string} $request The link asked for.
	 *
	 * @return array<string, string>
	 */
	private static function payloadOf(array $request): array {
		$payload = ['partyUuid' => $request['party'], 'role' => $request['role']];
		if ($request['note'] !== '') {
			$payload['note'] = $request['note'];
		}

		return $payload;
	}//end payloadOf()

	/**
	 * The case, party, role and note a row asks a link for, or null when it asks none.
	 *
	 * @param array<string, mixed> $role The role row.
	 *
	 * @return array{case: string, party: string, role: string, note: string}|null The request.
	 */
	private function requestOf(array $role): ?array {
		$case = trim((string)($role['case'] ?? ''));
		$party = trim((string)($role['participant'] ?? ''));
		$roleType = trim((string)($role['roleType'] ?? ''));
		if ($case === '' || $roleType === '' || preg_match(self::UUID, $party) !== 1) {
			return null;
		}

		$note = $role['description'] ?? '';
		if (is_string($note) === false) {
			$note = '';
		}

		return ['case' => $case, 'party' => $party, 'role' => $roleType, 'note' => trim($note)];
	}//end requestOf()

	/**
	 * Whether the case already links this party, in any role.
	 *
	 * Any role, not only the row's: a party already on the card is on it, and
	 * a role row written beside an existing link (a representative's row that
	 * names whom they act for) must not draw the same party a second time.
	 *
	 * @param object                                                    $service  OpenRegister's party role service.
	 * @param array{case: string, party: string, role: string, note: string} $request  The link asked for.
	 * @param int|string|null                                           $schemaId The case's schema.
	 *
	 * @return bool True when the link is there.
	 */
	private function isLinked(object $service, array $request, int|string|null $schemaId): bool {
		$listing = call_user_func([$service, 'listForObject'], $request['case'], $schemaId);
		$links = (array)(((array)$listing)['results'] ?? []);
		foreach ($links as $link) {
			$link = (array)$link;
			if ((string)($link['partyUuid'] ?? '') === $request['party']) {
				return true;
			}
		}

		return false;
	}//end isLinked()

	/**
	 * The case's schema id as OpenRegister's party service takes it.
	 *
	 * @param array<string, mixed> $self The case's `@self`.
	 *
	 * @return int|string|null The schema id, numeric strings as int.
	 */
	private function schemaIdOf(array $self): int|string|null {
		$schemaId = ($self['schema'] ?? null);
		if (is_string($schemaId) === true && ctype_digit($schemaId) === true) {
			return (int)$schemaId;
		}

		if (is_int($schemaId) === true || is_string($schemaId) === true) {
			return $schemaId;
		}

		return null;
	}//end schemaIdOf()

	/**
	 * The row's case, or null when it is not a case this register holds.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The case row, null when the register has no such case.
	 *
	 * @throws \RuntimeException When OpenRegister is absent or unconfigured.
	 */
	private function caseRow(string $caseId): ?array {
		[$objectService, $register] = $this->dossierRegister->context();
		$row = $this->findObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $this->dossierRegister->schema(key: 'case_schema'),
			id: $caseId,
		);
		if ($row === null || $row === []) {
			return null;
		}

		return $row;
	}//end caseRow()
}//end class
