<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Test stub for OpenRegister's principal-resolver collect event.
 *
 * NOT A FAITHFUL COPY OF THE CONSTRUCTOR. The real event hands each resolver to
 * OpenRegister's PrincipalResolverRegistry, which refuses a type claimed twice.
 * This stub collects them and refuses a second claim the same way, which is
 * what a consumer-side test needs to assert.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Flow\Principal
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Principal;

use OCP\EventDispatcher\Event;
use UnexpectedValueException;

/**
 * Stub of OpenRegister's RegisterPrincipalResolversEvent.
 */
class RegisterPrincipalResolversEvent extends Event {

	/**
	 * The resolvers registered, by type.
	 *
	 * @var array<string, IPrincipalResolver>
	 */
	public array $resolvers = [];

	/**
	 * Register a resolver; a type claimed twice is refused, as the real registry does.
	 *
	 * @param IPrincipalResolver $resolver The resolver.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the type is already claimed.
	 */
	public function registerResolver(IPrincipalResolver $resolver): void {
		$type = $resolver->type();
		if (isset($this->resolvers[$type]) === true) {
			throw new UnexpectedValueException(sprintf('The principal type "%s" is already provided by another app.', $type));
		}

		$this->resolvers[$type] = $resolver;
	}//end registerResolver()
}//end class
