<?php

/**
 * Dossiq Declared Lifecycle Moves.
 *
 * Asks OpenRegister whether the lifecycle a schema declares lets an object
 * move to a state, before a caller takes a side effect it cannot take back
 * (asking a trust service to sign, sending the letter, archiving).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The register's answer to "may this object move to that state now".
 *
 * There is no transition table here: the edges live in the schema's
 * `x-openregister-lifecycle`, and OpenRegister answers from them through its
 * `LifecycleActionsInterface`. The save enforces the same declaration on its
 * own, so this is the early answer, never the only one.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class DeclaredLifecycleMoves {

	/**
	 * OpenRegister's port for the moves an object may make.
	 *
	 * @var string
	 */
	public const PORT = 'OCA\\OpenRegister\\Kernel\\Contracts\\LifecycleActionsInterface';

	/**
	 * OpenRegister's system-operation scope.
	 *
	 * @var string
	 */
	private const SYSTEM_SCOPE = 'OCA\\OpenRegister\\Service\\SystemOperationContext';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's port.
	 * @param LoggerInterface    $logger    Records an OpenRegister without the port.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the declared lifecycle lets the object move to the state now.
	 *
	 * Asked inside OpenRegister's system scope: the caller has already read
	 * the object as itself, and a signing callback or a scheduled archive runs
	 * with no user, for whom OpenRegister would not find the object at all.
	 * The question is what the register's graph allows, not who may read.
	 *
	 * An OpenRegister that predates the port answers yes: the save still
	 * refuses an undeclared move, only the early refusal is lost.
	 *
	 * @param string $objectId The object's uuid.
	 * @param string $to       The state to move to.
	 *
	 * @return bool
	 *
	 * @throws RuntimeException 'invalid_transition' when OpenRegister cannot answer for the object.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function allows(string $objectId, string $to): bool {
		if ($this->portAvailable() === false) {
			$this->logger->warning('Dossiq: OpenRegister has no LifecycleActionsInterface; the move is left to the save to refuse', ['to' => $to]);
			return true;
		}

		return in_array($to, $this->targets(objectId: $objectId), true);
	}//end allows()

	/**
	 * The states the object may move to now; empty when this OpenRegister cannot list them.
	 *
	 * @param string $objectId The object's uuid.
	 *
	 * @return array<int, string>
	 *
	 * @throws RuntimeException 'invalid_transition' when OpenRegister cannot answer for the object.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function allowedTargets(string $objectId): array {
		if ($this->portAvailable() === false) {
			return [];
		}

		return $this->targets(objectId: $objectId);
	}//end allowedTargets()

	/**
	 * Whether this OpenRegister publishes the port and the system scope.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	protected function portAvailable(): bool {
		if (interface_exists(self::PORT) === false) {
			return false;
		}

		return interface_exists(SystemOperation::CONTRACT) === true || class_exists(self::SYSTEM_SCOPE) === true;
	}//end portAvailable()

	/**
	 * OpenRegister's list of the object's available actions, asked in the system scope.
	 *
	 * @param string $objectId The object's uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Throwable When OpenRegister cannot answer.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	protected function actions(string $objectId): array {
		$port    = $this->container->get(self::PORT);
		$actions = [];
		// OpenRegister's run() is an instance method behind its scope contract
		// now; SystemOperation resolves that, or the older static class.
		(new SystemOperation(container: $this->container))->run(
			write: static function () use ($port, $objectId, &$actions): void {
				$actions = $port->availableActions($objectId);
			}
		);

		return $actions;
	}//end actions()

	/**
	 * The states the object may move to now.
	 *
	 * A move the engine lists as `blocked` (a declared condition fails) is not
	 * a move the object may make.
	 *
	 * @param string $objectId The object's uuid.
	 *
	 * @return array<int, string>
	 *
	 * @throws RuntimeException 'invalid_transition' when OpenRegister cannot answer for the object.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function targets(string $objectId): array {
		try {
			$actions = $this->actions(objectId: $objectId);
		} catch (Throwable $e) {
			// Fail closed, in the words every caller already answers: a move
			// the register cannot vouch for is not made.
			$this->logger->error('Dossiq: could not read the moves of ' . $objectId, ['exception' => $e->getMessage()]);
			throw new RuntimeException('invalid_transition', 0, $e);
		}

		$targets = [];
		foreach ($actions as $action) {
			if (($action['blocked'] ?? false) === true) {
				continue;
			}

			$targets[] = (string)($action['to'] ?? '');
		}

		return $targets;
	}//end targets()
}//end class
