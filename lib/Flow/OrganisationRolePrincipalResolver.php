<?php

/**
 * Dossiq OrganisationRolePrincipalResolver
 *
 * The `role` principal type of OpenRegister's flow engine: a flow step that
 * names `{type: 'role', id: 'Afdelingshoofd'}` is answerable by whoever is in
 * that organisation role's Nextcloud group now (`organisatieRol.ncGroupId`).
 * The id is the role's object id or its name; a name matches without regard to
 * case, so `Afdelingshoofd` and `afdelingshoofd` are one role, and two roles
 * that share a name answer with the members of both.
 *
 * Nothing is cached: a person who joins or leaves the group is in or out at
 * the next question, which is what the engine asks for (flow-typed-principals
 * D-1). A role bound to `admin` resolves to nobody, as it binds no team either.
 *
 * @category Flow
 * @package  OCA\Dossiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use OCP\IGroupManager;
use Override;

/**
 * Resolves an organisation role to the user ids in its group.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 */
class OrganisationRolePrincipalResolver implements IPrincipalResolver {
	/**
	 * The principal type this resolver answers for.
	 */
	public const TYPE = OrganisationRoleMembers::PRINCIPAL_TYPE;

	/**
	 * Who is in a role; the lookup itself, free of OpenRegister.
	 *
	 * @var OrganisationRoleMembers
	 */
	private readonly OrganisationRoleMembers $members;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Reaches the register, the schema and OpenRegister.
	 * @param IGroupManager   $groupManager    The members of a role's group.
	 */
	public function __construct(
		SettingsService $settingsService,
		IGroupManager $groupManager,
	) {
		$this->members = new OrganisationRoleMembers(settingsService: $settingsService, groupManager: $groupManager);
	}//end __construct()

	/**
	 * The type this resolver answers for.
	 *
	 * @return string Always `role`.
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
	 */
	#[Override]
	public function type(): string {
		return self::TYPE;
	}//end type()

	/**
	 * The users in the named role's group now.
	 *
	 * @param string $id The role's object id or name.
	 *
	 * @return array<int, string> The user ids, sorted, without repeats.
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
	 */
	#[Override]
	public function resolve(string $id): array {
		return $this->members->resolve(id: $id);
	}//end resolve()
}//end class
