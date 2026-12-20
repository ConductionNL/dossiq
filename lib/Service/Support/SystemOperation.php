<?php

/**
 * A write run as a system operation where OpenRegister offers one
 *
 * OpenRegister refuses some writes outside a system operation: a readOnly
 * property ("Cannot modify readOnly properties: ...") and a schema write by
 * a user who is neither the CLI nor a SystemOperationContext. dossiq runs
 * those writes through OpenRegister's SystemOperationContextInterface, a
 * shared service asked for by name through the container; through the static
 * SystemOperationContext of an OpenRegister from before that contract; and
 * plainly when there is neither (an install without OpenRegister, a unit run). Who may cause the write is still decided by the caller before
 * it gets here.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use ReflectionClass;

/**
 * Runs one write as a system operation, or plainly without OpenRegister's context.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class SystemOperation {

	/**
	 * OpenRegister's scope contract, by name so dossiq never imports it.
	 *
	 * @var string
	 */
	public const CONTRACT = 'OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface';

	/**
	 * OpenRegister's scope class from before the contract (static run() and isActive()).
	 *
	 * @var string
	 */
	public const CONTEXT = 'OCA\\OpenRegister\\Service\\SystemOperationContext';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves OpenRegister's scope contract lazily, so dossiq runs
	 *                                           without OpenRegister. Null leaves only the pre-contract static
	 *                                           class, or the plain write.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Run the write inside OpenRegister's system operation, or plainly when it has none.
	 *
	 * A failure of the write is not caught: the caller decides what it means.
	 *
	 * @param callable $write The write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function run(callable $write): void {
		$context = $this->contract();
		if ($context !== null) {
			$context->run($write);
			return;
		}

		$legacy = [self::CONTEXT, 'run'];
		if ($this->hasLegacy(method: 'run') === true) {
			call_user_func($legacy, $write);
			return;
		}

		$write();
	}//end run()

	/**
	 * Whether a system operation is running: OpenRegister then withholds the after-save object events.
	 *
	 * @return bool True inside OpenRegister's system operation; false without OpenRegister's context.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function isActive(): bool {
		$context = $this->contract();
		if ($context !== null) {
			return $context->isActive() === true;
		}

		if ($this->hasLegacy(method: 'isActive') === true) {
			return call_user_func([self::CONTEXT, 'isActive']) === true;
		}

		return false;
	}//end isActive()

	/**
	 * OpenRegister's scope service, when OpenRegister publishes the contract.
	 *
	 * @return object|null The service, or null.
	 */
	private function contract(): ?object {
		if ($this->canResolveContract() === false) {
			return null;
		}

		try {
			$context = $this->container->get(self::CONTRACT);
		} catch (ContainerExceptionInterface) {
			return null;
		}

		return match (is_a($context, self::CONTRACT)) {
			true => $context,
			false => null,
		};
	}//end contract()

	/**
	 * Whether there is a container to ask and OpenRegister publishes the contract.
	 *
	 * @return bool True when the contract can be looked up.
	 */
	private function canResolveContract(): bool {
		return $this->container !== null && interface_exists(self::CONTRACT) === true;
	}//end canResolveContract()

	/**
	 * Whether an OpenRegister from before the contract offers the static method.
	 *
	 * Where the method is an instance method (OpenRegister with the contract) the
	 * pair is not statically callable, and only the contract can elevate.
	 *
	 * @param string $method The static method.
	 *
	 * @return bool True when the pre-contract static method can be called.
	 */
	private function hasLegacy(string $method): bool {
		if (class_exists(self::CONTEXT) === false) {
			return false;
		}

		$reflection = new ReflectionClass(objectOrClass: self::CONTEXT);
		if ($reflection->hasMethod(name: $method) === false) {
			return false;
		}

		return $reflection->getMethod(name: $method)->isStatic() === true;
	}//end hasLegacy()
}//end class
