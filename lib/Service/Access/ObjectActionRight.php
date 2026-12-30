<?php

/**
 * Asks OpenRegister whether a user may take one action on one object.
 *
 * The answer is OpenRegister's own RBAC verdict for the action on the object's
 * schema, with the object passed along so object-level and conditional rules
 * (an `assignee == $userId` match, a matrix row) count. Dossiq adds no rule of
 * its own.
 *
 * It answers `false` whenever OpenRegister cannot be asked: an action that
 * cannot be checked is refused (fail closed).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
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
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * The right to take one action on one object, as OpenRegister decides it.
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */
class ObjectActionRight {

	/**
	 * OpenRegister's RBAC evaluator, resolved by name.
	 *
	 * @var string
	 */
	private const PERMISSION_HANDLER = 'OCA\OpenRegister\Service\Object\PermissionHandler';

	/**
	 * OpenRegister's schema lookup, resolved by name.
	 *
	 * @var string
	 */
	private const SCHEMA_MAPPER = 'OCA\OpenRegister\Db\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager Tells whether OpenRegister is installed.
	 * @param ContainerInterface $container  Resolves OpenRegister's services by name.
	 * @param LoggerInterface    $logger     Records why no answer could be had.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspection-conflict-card/tasks.md
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a user may take an action on this object.
	 *
	 * @param object      $object The object as OpenRegister returned it.
	 * @param string      $schema The object's schema id or slug, used when the object names none.
	 * @param string      $action The verb, a canonical one or one the schema declares (for example `handle`).
	 * @param string|null $userId The user asked about; null asks about the signed-in user.
	 *
	 * @return bool True only when OpenRegister grants the action.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	public function permits(object $object, string $schema, string $action, ?string $userId = null): bool {
		if ($this->appManager->isInstalled('openregister') === false) {
			return false;
		}

		try {
			$handler = $this->container->get(self::PERMISSION_HANDLER);
			// The definition is read unscoped: the question is about the OBJECT, and a schema
			// owned by another organisation than the caller's active one must not refuse it.
			$schemaEntity = $this->container->get(self::SCHEMA_MAPPER)->find($this->schemaOf(object: $object, fallback: $schema), [], false, false);
			$granted = $this->ask(handler: $handler, schema: $schemaEntity, object: $object, verb: ['action' => $action, 'userId' => $userId]);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: OpenRegister could not say whether the user may take this action on the object, so it is refused',
				['exception' => $e->getMessage(), 'schema' => $schema, 'action' => $action],
			);
			return false;
		}

		return ($granted === true);
	}//end permits()

	/**
	 * Put the question to the handler in the shape it takes.
	 *
	 * OpenRegister main takes one PermissionAsk (schema and action, then who
	 * asks, who owns and which object); older releases took the same facts as
	 * named arguments. Calling the new handler the old way throws, and the catch
	 * above would turn that into a refusal of every update, so the handler's
	 * own first parameter decides the shape.
	 *
	 * @param object                                     $handler The permission handler.
	 * @param object                                     $schema  The schema entity.
	 * @param object                                     $object  The object.
	 * @param array{action: string, userId: string|null} $verb    The verb and the user asked about.
	 *
	 * @return mixed The handler's answer.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	private function ask(object $handler, object $schema, object $object, array $verb): mixed {
		$askClass = $this->askClassOf(handler: $handler);
		if ($askClass === null) {
			$who = ['schema' => $schema, 'action' => $verb['action'], 'userId' => $verb['userId']];

			return $handler->hasPermission(...$who, objectOwner: $this->ownerOf(object: $object), _rbac: true, object: $object);
		}

		$ask = (new $askClass(schema: $schema, action: $verb['action']))
			->askedBy(userId: $verb['userId'], objectOwner: $this->ownerOf(object: $object))
			->about(object: $object, register: null);

		return $handler->hasPermission($ask, _rbac: true);
	}//end ask()

	/**
	 * The question class the handler's hasPermission() takes first, or null for the named-argument shape.
	 *
	 * @param object $handler The permission handler.
	 *
	 * @return class-string|null The class, or null.
	 */
	private function askClassOf(object $handler): ?string {
		if (method_exists($handler, 'hasPermission') === false) {
			return null;
		}

		$first = ((new ReflectionMethod($handler, 'hasPermission'))->getParameters()[0] ?? null);
		$type = $first?->getType();
		if ($type instanceof ReflectionNamedType && $type->isBuiltin() === false && class_exists($type->getName()) === true) {
			return $type->getName();
		}

		return null;
	}//end askClassOf()

	/**
	 * The schema the object names, else the fallback.
	 *
	 * @param object $object   The object.
	 * @param string $fallback The schema the caller named.
	 *
	 * @return string The schema id or slug.
	 */
	private function schemaOf(object $object, string $fallback): string {
		$named = null;
		if (is_callable([$object, 'getSchema']) === true) {
			$named = $object->getSchema();
		}

		if (is_scalar($named) === true && (string)$named !== '') {
			return (string)$named;
		}

		return $fallback;
	}//end schemaOf()

	/**
	 * The object's owner, or null when it names none.
	 *
	 * @param object $object The object.
	 *
	 * @return string|null The owner's uid.
	 */
	private function ownerOf(object $object): ?string {
		$owner = null;
		if (is_callable([$object, 'getOwner']) === true) {
			$owner = $object->getOwner();
		}

		if (is_string($owner) === true && $owner !== '') {
			return $owner;
		}

		return null;
	}//end ownerOf()
}//end class
