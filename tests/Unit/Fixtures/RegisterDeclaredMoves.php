<?php

/**
 * DeclaredLifecycleMoves answering from the SHIPPED register declaration.
 *
 * Unit tests have no OpenRegister to ask, so this double reads the edges the
 * schema actually declares (ShippedRegisterSchema::lifecycleEdges) and the
 * object's current status from the test's own store. A writer whose move the
 * shipped lifecycle refuses is refused here too.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Fixtures
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Fixtures;

use Closure;
use OCA\Dossiq\Service\Support\DeclaredLifecycleMoves;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class RegisterDeclaredMoves extends DeclaredLifecycleMoves {

	/**
	 * Constructor.
	 *
	 * @param string                     $slug      The schema whose lifecycle answers.
	 * @param Closure(string): ?string   $statusOf  The object's current status, by id.
	 */
	public function __construct(
		private readonly string $slug,
		private readonly Closure $statusOf,
	) {
		parent::__construct(
			container: new class implements ContainerInterface {
				public function get(string $id): mixed {
					throw new \RuntimeException('no container in a unit test');
				}

				public function has(string $id): bool {
					return false;
				}
			},
			logger: new NullLogger(),
		);
	}//end __construct()

	/**
	 * Whether the shipped declaration has an edge from the object's status to the target.
	 *
	 * @param string $objectId The object's id.
	 * @param string $to       The target status.
	 *
	 * @return bool
	 */
	public function allows(string $objectId, string $to): bool {
		$from = ($this->statusOf)($objectId);
		if ($from === null) {
			return false;
		}

		return in_array($from . '>' . $to, ShippedRegisterSchema::lifecycleEdges($this->slug), true);
	}//end allows()

	/**
	 * The targets the shipped declaration has an edge to from the object's status.
	 *
	 * @param string $objectId The object's id.
	 *
	 * @return array<int, string>
	 */
	public function allowedTargets(string $objectId): array {
		$from    = ($this->statusOf)($objectId);
		$targets = [];
		foreach (ShippedRegisterSchema::lifecycleEdges($this->slug) as $edge) {
			[$edgeFrom, $edgeTo] = explode('>', $edge, 2);
			if ($edgeFrom === $from) {
				$targets[] = $edgeTo;
			}
		}

		return $targets;
	}//end allowedTargets()
}//end class
