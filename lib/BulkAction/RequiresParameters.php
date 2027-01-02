<?php

/**
 * Dossiq bulk-action support: the parameters a job must carry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category BulkAction
 * @package  OCA\Dossiq\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\BulkAction;

use InvalidArgumentException;

/**
 * The check every dossiq bulk action makes on a job parameter that must be text.
 */
trait RequiresParameters {

	/**
	 * The trimmed text of a job parameter, refused when it is missing or empty.
	 *
	 * @param array<string, mixed> $parameters The job parameters.
	 * @param string               $name       The parameter name.
	 * @param string               $hint       Words added after "is required", or empty.
	 *
	 * @return string The trimmed text.
	 *
	 * @throws InvalidArgumentException When the parameter is missing or empty.
	 */
	private function requireText(array $parameters, string $name, string $hint = ''): string {
		$text = trim((string)($parameters[$name] ?? ''));
		if ($text === '') {
			throw new InvalidArgumentException($name . ' is required' . $hint);
		}

		return $text;
	}//end requireText()
}//end trait
