<?php

/**
 * The mandate-matrix admin guide covers what an administrator needs.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Documentation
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Documentation;

use PHPUnit\Framework\TestCase;

/**
 * The admin guide `docs/user/mandate-matrix-admin.md` describes the Decidesk
 * import, the role hierarchy, assigning a waarnemer, and what to do about a
 * missing role or a validation error.
 *
 * The guide is written in Dutch, so the checks read its Dutch headings and
 * wording. Each check reads one section, not the whole file, so a word that
 * only appears elsewhere does not count for a section that lost its content.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#scenario-admin-guide-documents-import-and-role-management
 */
class MandateMatrixAdminGuideTest extends TestCase {

	/**
	 * The guide's text.
	 *
	 * @var string
	 */
	private string $guide;

	/**
	 * Read the guide.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$path = dirname(__DIR__, 3).'/docs/user/mandate-matrix-admin.md';
		self::assertFileExists($path);
		$this->guide = (string)file_get_contents($path);
	}//end setUp()

	/**
	 * The text of the `## <heading>` section, up to the next `## ` heading.
	 *
	 * @param string $heading The heading text after `## `.
	 *
	 * @return string The section, including its subsections.
	 */
	private function section(string $heading): string {
		$start = strpos($this->guide, "\n## ".$heading."\n");
		self::assertNotFalse($start, 'The guide has no "## '.$heading.'" section.');

		$body = substr($this->guide, $start + strlen($heading) + 5);
		$next = strpos($body, "\n## ");

		return $next === false ? $body : substr($body, 0, $next);
	}//end section()

	/**
	 * The Decidesk import is described step by step, through to approval.
	 *
	 * @return void
	 */
	public function testTheGuideDescribesTheDecideskImport(): void {
		$section = $this->section('Importworkflow vanuit Decidesk');

		foreach (['Klaarzetten in Decidesk', 'Import starten in Dossiq', 'Diff beoordelen', 'Goedkeuren'] as $step) {
			self::assertStringContainsString($step, $section, 'The import section lost its step "'.$step.'".');
		}
	}//end testTheGuideDescribesTheDecideskImport()

	/**
	 * Setting up the role hierarchy says how a role names its parent, which
	 * sets the escalation route.
	 *
	 * @return void
	 */
	public function testTheGuideDescribesTheRoleHierarchy(): void {
		$section = $this->section('Rolhiërarchie beheren');

		self::assertStringContainsString('Bovenliggende rol', $section, 'The guide no longer says how a role names its parent.');
		self::assertStringContainsString('escalatieroute', $section, 'The guide no longer says the hierarchy sets the escalation route.');
	}//end testTheGuideDescribesTheRoleHierarchy()

	/**
	 * Assigning a waarnemer names the assignment type and its period.
	 *
	 * @return void
	 */
	public function testTheGuideDescribesAssigningAWaarnemer(): void {
		$section = $this->section('Waarnemer toewijzen');

		self::assertStringContainsString('toewijzingType = waarnemer', $section);
		self::assertStringContainsString('Waarnemer toevoegen', $section);
	}//end testTheGuideDescribesAssigningAWaarnemer()

	/**
	 * Troubleshooting covers a missing role, and the import explains that a
	 * role validation error blocks approval until the role exists.
	 *
	 * @return void
	 */
	public function testTheGuideCoversMissingRolesAndValidationErrors(): void {
		$troubleshooting = $this->section('Troubleshooting');
		self::assertStringContainsString('OrganisatieRol niet gevonden', $troubleshooting);

		$import = $this->section('Importworkflow vanuit Decidesk');
		self::assertStringContainsString('rolvalidatiefouten', $import);
		self::assertStringContainsString('blokkeren de goedkeuring', $import);
	}//end testTheGuideCoversMissingRolesAndValidationErrors()
}//end class
