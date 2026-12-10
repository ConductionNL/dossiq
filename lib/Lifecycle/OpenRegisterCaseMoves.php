<?php

/**
 * Dossiq's one way to move a case's status through OpenRegister's lifecycle.
 *
 * Under the `edges` lifecycle (change case-status-on-the-openregister-edges-lifecycle)
 * a case's status moves through OpenRegister's transition engine, not through a
 * dossiq save. The engine and the off-edge move are OpenRegister services; this
 * class resolves them by name, like every other OpenRegister service dossiq
 * reaches, so dossiq boots on an OpenRegister build that lacks one of them and
 * only the move that needs it fails, loudly.
 *
 * Nothing is decided here. A refusal is OpenRegister's and is rethrown as is.
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCP\IUserManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Hands a case move to OpenRegister and answers the saved case.
 *
 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
 */
final class OpenRegisterCaseMoves implements OpenRegisterCaseMovesInterface {

	/**
	 * OpenRegister's transition engine, resolved by name.
	 *
	 * @var string
	 */
	public const TRANSITION_ENGINE = 'OCA\OpenRegister\Service\Lifecycle\TransitionEngine';

	/**
	 * OpenRegister's audited move off the edges (openregister#13188), resolved by name.
	 *
	 * @var string
	 */
	public const OFF_EDGE_MOVE = 'OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface';

	/**
	 * The code OpenRegister prefixes a refused move off the edges with.
	 *
	 * @var string
	 */
	public const OFF_EDGE_REFUSED = 'lifecycle-off-edge-refused';

	/**
	 * OpenRegister's codes for a status field no single lifecycle definition moves.
	 *
	 * @var list<string>
	 */
	private const NO_LIFECYCLE_CODES = ['lifecycle-edges-no-definition', 'lifecycle-edges-ambiguous-definition'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's services by name.
	 * @param IUserManager       $users     Finds the user a move is made as.
	 * @param LoggerInterface    $logger    Notes why the offered moves could not be read.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Move a case along one edge, as a user.
	 *
	 * @param string               $caseId The case uuid.
	 * @param string               $edgeId The edge (transition) id.
	 * @param array<string, mixed> $inputs The edge's declared inputs.
	 * @param string|null          $userId The user the move is made as; null for the session user.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws RuntimeException When OpenRegister cannot move cases, the user is unknown,
	 *                          or OpenRegister refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	#[Override]
	public function move(string $caseId, string $edgeId, array $inputs = [], ?string $userId = null): array {
		$engine = $this->service(name: self::TRANSITION_ENGINE, method: 'transition');
		$actor  = null;
		if ($userId !== null && $userId !== '') {
			$actor = $this->users->get($userId);
			if ($actor === null) {
				throw new RuntimeException(sprintf('Cannot move case %s as unknown user %s.', $caseId, $userId));
			}
		}

		try {
			$moved = $engine->transition($caseId, $edgeId, $inputs, $actor);
		} catch (HookStoppedException $e) {
			throw self::stampRefusal(e: $e);
		}

		return $this->saved(object: $moved);
	}//end move()

	/**
	 * Move a case along one edge as the system, after dossiq checked the caller itself.
	 *
	 * @param string               $caseId The case uuid.
	 * @param string               $edgeId The edge (transition) id.
	 * @param array<string, mixed> $inputs The edge's declared inputs.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws RuntimeException When OpenRegister cannot move cases, or refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	#[Override]
	public function moveAsSystem(string $caseId, string $edgeId, array $inputs = []): array {
		$engine = $this->service(name: self::TRANSITION_ENGINE, method: 'transitionAsSystem');

		try {
			$moved = $engine->transitionAsSystem($caseId, $edgeId, Application::APP_ID, $inputs);
		} catch (HookStoppedException $e) {
			throw self::stampRefusal(e: $e);
		}

		return $this->saved(object: $moved);
	}//end moveAsSystem()

	/**
	 * Move a case to a known status off its edges, audited as dossiq's (D-6).
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $toStatus The status to move to.
	 * @param string $reason   Why, recorded on the audit row.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws RefusedException When OpenRegister refuses the move off the edges (409, with its reason).
	 * @throws RuntimeException When OpenRegister cannot move cases.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	#[Override]
	public function moveOffTheEdges(string $caseId, string $toStatus, string $reason): array {
		$move = $this->service(name: self::OFF_EDGE_MOVE, method: 'moveOffTheEdges');

		try {
			$moved = $move->moveOffTheEdges($caseId, $toStatus, Application::APP_ID, $reason);
		} catch (RuntimeException $e) {
			throw self::offEdgeRefusal(e: $e);
		} catch (HookStoppedException $e) {
			throw self::noLifecycleRefusal(e: $e);
		}

		return $this->saved(object: $moved);
	}//end moveOffTheEdges()

	/**
	 * OpenRegister's off-edge refusal as a 409 the caller can read, anything else unchanged.
	 *
	 * The case type's lifecycle cannot take the case to that status (no
	 * lifecycle, or a status it does not know): a configuration the caller
	 * can fix, not a failure of the server.
	 *
	 * @param RuntimeException $e What OpenRegister threw.
	 *
	 * @return RuntimeException The refusal, or the exception itself.
	 */
	private static function offEdgeRefusal(RuntimeException $e): RuntimeException {
		if (str_starts_with($e->getMessage(), self::OFF_EDGE_REFUSED.':') === false) {
			return $e;
		}

		return new RefusedException(
			rule: self::OFF_EDGE_REFUSED,
			sentence: 'This case type\'s status lifecycle cannot take the case to that status. Check the case type\'s statuses and lifecycle.',
			status: RefusedException::STATUS_REFUSED,
			previous: $e,
		);
	}//end offEdgeRefusal()

	/**
	 * OpenRegister's save refusal when no single lifecycle definition gives the status its moves, as a 409.
	 *
	 * The case type declares statuses but no (or more than one) status lifecycle,
	 * so the save behind the move is stopped. A configuration the caller can fix,
	 * not a failure of the server; any other stopped save is passed on unchanged.
	 *
	 * @param HookStoppedException $e What OpenRegister threw.
	 *
	 * @return \Exception The refusal, or the exception itself.
	 */
	private static function noLifecycleRefusal(HookStoppedException $e): \Exception {
		$code = (string)($e->getErrors()['code'] ?? '');
		if (in_array($code, self::NO_LIFECYCLE_CODES, true) === false) {
			return self::stampRefusal(e: $e);
		}

		return new RefusedException(
			rule: 'no-status-lifecycle',
			sentence: 'This case type has no status lifecycle that can move the case. Give the case type one status lifecycle.',
			status: RefusedException::STATUS_REFUSED,
			previous: $e,
		);
	}//end noLifecycleRefusal()

	/**
	 * A save the move stamp stopped with a refusal, as that refusal again.
	 *
	 * The move stamp ({@see CaseMoveStamp}) stops a save it refuses (a closing
	 * move without the result its case type asks for, a result not of its
	 * type) with the rule and status in the stop's errors. Rethrown as is,
	 * the stop reached the transition routes' catch-all and answered 500
	 * where the rule says 422. A stop that carries no such refusal stays as
	 * it is.
	 *
	 * @param HookStoppedException $e What OpenRegister threw.
	 *
	 * @return \Exception The refusal, or the exception itself.
	 */
	private static function stampRefusal(HookStoppedException $e): \Exception {
		$errors = $e->getErrors();
		$rule   = (string)($errors['code'] ?? '');
		$status = ($errors['status'] ?? null);
		$known  = [RefusedException::STATUS_FORBIDDEN, RefusedException::STATUS_REFUSED, RefusedException::STATUS_UNPROCESSABLE];
		if ($rule === '' || in_array($status, $known, true) === false) {
			return $e;
		}

		return new RefusedException(rule: $rule, sentence: $e->getMessage(), status: $status, previous: $e);
	}//end stampRefusal()

	/**
	 * The moves OpenRegister offers on a case, or null when it cannot be asked.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int|string, mixed>|null OpenRegister's answer, verbatim.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	#[Override]
	public function offeredMoves(string $caseId): ?array {
		try {
			$offered = $this->service(name: self::TRANSITION_ENGINE, method: 'availableActions')->availableActions($caseId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq case moves: OpenRegister could not list the moves of a case',
				['exception' => $e->getMessage(), 'caseId' => $caseId]);
			return null;
		}

		if (is_array($offered) === false) {
			return null;
		}

		return $offered;
	}//end offeredMoves()

	/**
	 * An OpenRegister service that carries the method about to be called.
	 *
	 * @param string $name   The service id.
	 * @param string $method The method the caller needs.
	 *
	 * @return object The service.
	 *
	 * @throws RuntimeException When OpenRegister does not provide it.
	 */
	private function service(string $name, string $method): object {
		try {
			$service = $this->container->get($name);
		} catch (Throwable $e) {
			throw new RuntimeException(sprintf('OpenRegister cannot move cases here: %s is not available.', $name), 0, $e);
		}

		if (is_object($service) === false || method_exists($service, $method) === false) {
			throw new RuntimeException(sprintf('OpenRegister cannot move cases here: %s has no %s().', $name, $method));
		}

		return $service;
	}//end service()

	/**
	 * The saved object as an array.
	 *
	 * @param mixed $object What OpenRegister answered.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws RuntimeException When OpenRegister answered no object.
	 */
	private function saved(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$object = $object->jsonSerialize();
		}

		if (is_array($object) === false) {
			throw new RuntimeException('OpenRegister answered no case after the move.');
		}

		return $object;
	}//end saved()
}//end class
