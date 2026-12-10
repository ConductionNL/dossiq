<?php

/**
 * Stand-in for integriq's property-source resolver contract, so tests run without integriq.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Integriq\PropertySource;

/**
 * The part of integriq's resolver dossiq calls.
 */
interface PropertySourceResolverInterface {

	/**
	 * One record by the registry's identifier.
	 *
	 * @param string              $providerId The provider.
	 * @param string              $identifier The identifier.
	 * @param array<string,mixed> $config     Declared configuration.
	 * @param bool                $fresh      Skip the cache.
	 *
	 * @return object The resolved value.
	 */
	public function resolve(string $providerId, string $identifier, array $config = [], bool $fresh = false): object;
}//end interface
