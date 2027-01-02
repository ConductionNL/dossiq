<?php

/**
 * Dossiq role link service.
 *
 * Links a case to an earlier case, or to an object that belongs to a case, with
 * a role its case type declares in `relations[]`. Two writes follow from one
 * link: the typed case relation, written by `CaseRelationService` so the link
 * reads the same as one a handler made by hand, and the record the role opens
 * (an objection, a review request, an appeal), holding the case and the target
 * the server resolved and the acting user from the session.
 *
 * The role is configuration. Which schema a target lives in, which relation
 * type the link writes and which record it opens are read from the case type,
 * so a procedure that needs a linked case declares a role instead of shipping
 * a class.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Relation;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\RoleLinkServiceInterface;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CallerIdentity;
use OCA\Dossiq\Service\Support\CaseRegisterReads;
use OCA\Dossiq\Service\Support\NamesTheSessionUser;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\IUserSession;
use RuntimeException;
use Override;

/**
 * Links a case with a declared role and opens the role's record.
 *
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-linking-a-case-with-a-role-writes-the-relation-and-the-record-req-lcr-2
 */
class RoleLinkService implements RoleLinkServiceInterface {

	use SearchesObjects;
	use NamesTheSessionUser {
		sessionActor as private actor;
	}

	/**
	 * Constructor.
	 *
	 * @param SettingsService     $settingsService Register, schema keys and the object service.
	 * @param CaseRelationService $relations       Writes the typed case relation.
	 * @param IUserSession        $userSession     The acting user.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseRelationService $relations,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The roles a case's case type declares, and which required ones are missing.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{roles: array<int, array<string, mixed>>, missing: array<int, string>} The roles.
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-the-case-says-which-required-roles-are-missing-req-lcr-3
	 */
	#[Override]
	public function rolesFor(string $caseId): array {
		$location = $this->registerLocation();
		$roles    = $this->definitionsFor(location: $location, caseId: $caseId);

		$answer  = [];
		$missing = [];
		foreach ($roles as $definition) {
			$linked = $this->isLinked(scope: new RoleLinkScope(location: $location, definition: $definition), caseId: $caseId);
			if ($definition->requiredAtIntake === true && $linked === false) {
				$missing[] = $definition->role;
			}

			$answer[] = array_merge($definition->toArray(), ['linked' => $linked]);
		}

		return ['roles' => $answer, 'missing' => $missing];
	}//end rolesFor()

	/**
	 * The role a case's case type declares to link it to an object of this schema
	 * with a record of its own, such as the role a remedy case contests a decision by.
	 *
	 * @param string $caseId       The case uuid.
	 * @param string $targetSchema The settings key of the target schema, such as the decision schema's.
	 *
	 * @return string|null The role, or null when the case type declares none.
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/tasks.md#2.2
	 */
	#[Override]
	public function roleTo(string $caseId, string $targetSchema): ?string {
		$location = new RoleLinkRegister(
			objectService: $this->reads()->objectService(),
			register: $this->settingsService->getConfigValue(key: 'register'),
		);
		foreach ($this->definitionsFor(location: $location, caseId: $caseId) as $definition) {
			if (self::opensObject(definition: $definition, targetSchema: $targetSchema) === true) {
				return $definition->role;
			}
		}

		return null;
	}//end roleTo()

	/**
	 * Whether a definition links to an object of the given schema and opens a record.
	 *
	 * @param RoleLinkDefinition $definition   The case type's role link definition.
	 * @param string             $targetSchema The schema the link points at.
	 *
	 * @return bool
	 */
	private static function opensObject(RoleLinkDefinition $definition, string $targetSchema): bool {
		return $definition->target === RoleLinkDefinition::TARGET_OBJECT
			&& $definition->targetSchema === $targetSchema
			&& $definition->opensRecord() === true;
	}//end opensObject()

	/**
	 * Link a case with a role to the target the caller names.
	 *
	 * @param string               $caseId   The case being linked.
	 * @param string               $role     The role, as the case type declares it.
	 * @param string               $targetId The case or object the link points at.
	 * @param array<string, mixed> $payload  Extra fields for the record the role opens.
	 *
	 * @return array{linkedCase: string, record: array<string, mixed>|null} What was written.
	 *
	 * @throws InvalidArgumentException When the role is not declared or the target is unusable.
	 * @throws RuntimeException When the register cannot be reached or a write is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-linking-a-case-with-a-role-writes-the-relation-and-the-record-req-lcr-2
	 */
	#[Override]
	public function link(string $caseId, string $role, string $targetId, array $payload = []): array {
		$caseId   = trim($caseId);
		$targetId = trim($targetId);
		if ($caseId === '' || $targetId === '') {
			throw new InvalidArgumentException('Name the case and what it is linked to.');
		}

		return $this->linkAs(request: new RoleLinkRequest(caseId: $caseId, targetId: $targetId, payload: $payload), role: $role);
	}//end link()

	/**
	 * Link the named case with a role it declares: relate the cases and open the role's record.
	 *
	 * @param RoleLinkRequest $request The case, the target and the record's extra fields, trimmed.
	 * @param string          $role    The role, as the case type declares it.
	 *
	 * @return array{linkedCase: string, record: array<string, mixed>|null} What was written.
	 *
	 * @throws InvalidArgumentException When the role is not declared or the target is unusable.
	 * @throws RuntimeException When the register cannot be reached or a write is refused.
	 */
	private function linkAs(RoleLinkRequest $request, string $role): array {
		$location = $this->registerLocation();
		$roles    = $this->definitionsFor(location: $location, caseId: $request->caseId);
		if (isset($roles[$role]) === false) {
			throw new InvalidArgumentException("This case type declares no relation role '$role'.");
		}

		$scope = new RoleLinkScope(location: $location, definition: $roles[$role]);
		$linkedCase = $this->resolveLinkedCase(scope: $scope, targetId: $request->targetId);

		$this->relateCases(caseId: $request->caseId, linkedCase: $linkedCase, definition: $scope->definition);

		return [
			'linkedCase' => $linkedCase,
			'record'     => $this->openRecord(scope: $scope, request: $request),
		];
	}//end linkAs()

	/**
	 * Relate the case to the linked case, when there is one other than itself.
	 *
	 * @param string             $caseId     The case being linked.
	 * @param string             $linkedCase The case the link points at, or ''.
	 * @param RoleLinkDefinition $definition The role's definition.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the relation is refused for a reason other than a duplicate.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-linking-a-case-with-a-role-writes-the-relation-and-the-record-req-lcr-2
	 */
	private function relateCases(string $caseId, string $linkedCase, RoleLinkDefinition $definition): void {
		if ($linkedCase !== '' && $linkedCase !== $caseId) {
			$result = $this->relations->addRelation(
				caseId: $caseId,
				targetId: $linkedCase,
				natureRelationship: $definition->natureRelationship
			);
			$reason = (string)($result['reason'] ?? '');
			if (($result['ok'] ?? false) !== true && $reason !== 'duplicate') {
				throw new RuntimeException("The cases could not be linked: $reason.");
			}
		}
	}//end relateCases()

	/**
	 * The roles declared by the case type of a case.
	 *
	 * @param RoleLinkRegister $location The object service and register.
	 * @param string           $caseId   The case uuid.
	 *
	 * @return array<string, RoleLinkDefinition> The roles, keyed by role.
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 */
	private function definitionsFor(RoleLinkRegister $location, string $caseId): array {
		$caseType = $this->reads()->caseTypeOf(location: [$location->objectService, $location->register], caseId: $caseId);
		if ($caseType === null) {
			return [];
		}

		return (new RoleLinkDefinitionReader())->allOf(caseType: $caseType);
	}//end definitionsFor()

	/**
	 * The case and schema reads this service starts from.
	 *
	 * @return CaseRegisterReads
	 */
	private function reads(): CaseRegisterReads {
		return new CaseRegisterReads(settingsService: $this->settingsService);
	}//end reads()

	/**
	 * The case the link points at: the target itself, or the case its object belongs to.
	 *
	 * @param RoleLinkScope $scope    The object service and register, and the role.
	 * @param string        $targetId The target uuid.
	 *
	 * @return string The case uuid, or '' when the object belongs to no case.
	 *
	 * @throws InvalidArgumentException When the target cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function resolveLinkedCase(RoleLinkScope $scope, string $targetId): string {
		$definition = $scope->definition;
		$target     = $this->findObjectAsArray(
			objectService: $scope->location->objectService,
			register: $scope->location->register,
			schema: $this->reads()->schemaKey(key: $this->targetSchemaKey(definition: $definition)),
			id: $targetId
		);
		if ($target === null) {
			throw new InvalidArgumentException("The {$definition->label} this links to was not found.");
		}

		if ($definition->target === RoleLinkDefinition::TARGET_CASE) {
			return $targetId;
		}

		return $this->reads()->uuidOf(value: ($target[$definition->targetCaseField] ?? ''));
	}//end resolveLinkedCase()

	/**
	 * Write the record the role opens, when it opens one.
	 *
	 * Caller fields first (without an id, a uuid, `@self` or a status), then the
	 * case, the target and the actor the server resolved, so a caller can never
	 * point the record elsewhere nor name who registered it. Linking twice answers
	 * the record already there.
	 *
	 * @param RoleLinkScope   $scope   The object service and register, and the role.
	 * @param RoleLinkRequest $request The linked case, the target and the caller fields.
	 *
	 * @return array<string, mixed>|null The record, or null when the role opens none.
	 *
	 * @throws RuntimeException When the record schema is not configured.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/tasks.md#2.2
	 */
	private function openRecord(RoleLinkScope $scope, RoleLinkRequest $request): ?array {
		if ($scope->definition->opensRecord() === false) {
			return null;
		}

		$schema   = $this->reads()->schemaKey(key: $scope->definition->recordSchema);
		$existing = $this->existingRecord(scope: $scope, where: ['schema' => $schema, 'caseId' => $request->caseId, 'targetId' => $request->targetId]);
		if ($existing !== null) {
			return $existing;
		}

		$record = $this->newRecord(scope: $scope, request: $request);

		return ($this->saveRecord(scope: $scope, write: ['schema' => $schema, 'record' => $record]) ?? $record);
	}//end openRecord()

	/**
	 * The role's record already open between the case and the target, if any.
	 *
	 * @param RoleLinkScope                                         $scope The object service and register, and the role.
	 * @param array{schema: mixed, caseId: string, targetId: string} $where The record schema, the linked case and the target.
	 *
	 * @return array<string, mixed>|null The record, or null when none is open.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/tasks.md#2.2
	 */
	private function existingRecord(RoleLinkScope $scope, array $where): ?array {
		$existing = $this->searchObjectsAsArrays(
			objectService: $scope->location->objectService,
			register: $scope->location->register,
			schema: $where['schema'],
			filters: [
				$scope->definition->recordCaseField   => $where['caseId'],
				$scope->definition->recordTargetField => $where['targetId'],
			]
		);

		return ($existing[0] ?? null);
	}//end existingRecord()

	/**
	 * The new record: the caller's fields without an id or a status, the case, the target and the actor.
	 *
	 * Without an id or a status the record is new and starts in its schema's initial status.
	 *
	 * @param RoleLinkScope   $scope   The object service and register, and the role.
	 * @param RoleLinkRequest $request The linked case, the target and the caller fields.
	 *
	 * @return array<string, mixed> The record to save.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/tasks.md#2.2
	 */
	private function newRecord(RoleLinkScope $scope, RoleLinkRequest $request): array {
		$definition = $scope->definition;
		$record     = array_diff_key($request->payload, CallerIdentity::KEYS + ['status' => true]);
		$record[$definition->recordCaseField]   = $request->caseId;
		$record[$definition->recordTargetField] = $request->targetId;
		if ($definition->recordActorField !== null) {
			$record[$definition->recordActorField] = $this->actor();
		}

		return $record;
	}//end newRecord()

	/**
	 * Save the new record in the role's schema.
	 *
	 * @param RoleLinkScope                                     $scope The object service and register, and the role.
	 * @param array{schema: mixed, record: array<string, mixed>} $write The record schema and the record.
	 *
	 * @return array<string, mixed>|null The saved record, or null when the store answered none.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/tasks.md#2.2
	 */
	private function saveRecord(RoleLinkScope $scope, array $write): ?array {
		return $this->saveObjectAsArray(
			objectService: $scope->location->objectService,
			write: new ObjectWrite(register: $scope->location->register, schema: $write['schema'], object: $write['record'])
		);
	}//end saveRecord()

	/**
	 * Whether a case already holds a link for a role.
	 *
	 * @param RoleLinkScope $scope  The object service and register, and the role.
	 * @param string        $caseId The case.
	 *
	 * @return bool True when a record (or, for a role without one, a relation of its type) exists.
	 */
	private function isLinked(RoleLinkScope $scope, string $caseId): bool {
		$location = $scope->location;
		$definition = $scope->definition;
		if ($definition->opensRecord() === true) {
			return $this->searchObjectsAsArrays(
				objectService: $location->objectService,
				register: $location->register,
				schema: $this->reads()->schemaKey(key: $definition->recordSchema),
				filters: [$definition->recordCaseField => $caseId]
			) !== [];
		}

		return $this->hasRelationOfNature(caseId: $caseId, nature: $definition->natureRelationship);
	}//end isLinked()

	/**
	 * Where the register's objects are read and written.
	 *
	 * @return RoleLinkRegister The object service and the configured register.
	 */
	private function registerLocation(): RoleLinkRegister {
		return new RoleLinkRegister(
			objectService: $this->reads()->objectService(),
			register: $this->settingsService->getConfigValue(key: 'register'),
		);
	}//end registerLocation()

	/**
	 * The settings key of the schema a role's target is read from.
	 *
	 * @param RoleLinkDefinition $definition The role.
	 *
	 * @return string The settings key.
	 */
	private function targetSchemaKey(RoleLinkDefinition $definition): string {
		if ($definition->target === RoleLinkDefinition::TARGET_OBJECT) {
			return $definition->targetSchema;
		}

		return 'case_schema';
	}//end targetSchemaKey()

	/**
	 * Whether the case has a relation of this nature.
	 *
	 * @param string $caseId The case.
	 * @param string $nature The relation nature.
	 *
	 * @return bool True when one exists.
	 */
	private function hasRelationOfNature(string $caseId, string $nature): bool {
		foreach ($this->relations->listRelations(caseId: $caseId) as $relation) {
			if (($relation['aardRelatie'] ?? '') === $nature) {
				return true;
			}
		}

		return false;
	}//end hasRelationOfNature()

}//end class
