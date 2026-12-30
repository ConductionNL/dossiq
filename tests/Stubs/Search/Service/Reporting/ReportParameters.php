<?php

/**
 * Stub of OpenRegister's report engine, declaring only the public shape dossiq calls.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Binds a template's parameters.
 */
class ReportParameters {

	/**
	 * Fill the template's parameter placeholders.
	 *
	 * @param array $template The template
	 * @param array $values   Parameter values
	 *
	 * @return array The bound template
	 */
	public function bind(array $template, array $values): array {
		return $template;
	}//end bind()
}//end class
