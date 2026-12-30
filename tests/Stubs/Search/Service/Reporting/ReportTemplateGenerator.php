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
 * Renders a template.
 */
class ReportTemplateGenerator {

	/**
	 * Render a template over a period.
	 *
	 * @param array        $template The template
	 * @param ReportPeriod $period   The period
	 * @param string       $format   Output format
	 *
	 * @return array The rendered file
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		return ['mime' => 'application/json', 'filename' => 'report.json', 'bytes' => '{"version":1,"sections":[]}'];
	}//end generate()
}//end class
