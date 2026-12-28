<?php

/**
 * The shipped example case type for reports without an account declares them, and the schema knows the declaration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Access\CaseTypeRightsMatrixRows;
use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversNothing]
class PortalReportPackageTest extends TestCase {

	/**
	 * Where the settings live.
	 */
	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * The example case type declares a custodian, a handler group and the terms 7 and 91 days.
	 * @return void
	 */
	public function testTheExampleCaseTypeDeclaresTheReport(): void {
		$data = json_decode((string)file_get_contents(self::SETTINGS . '/packages/melding-misstand/case-type.json'), true);
		$declaration = $data['caseType'][PortalReportCase::DECLARATION];

		self::assertSame(
			expected: ['custodianGroup' => 'vertrouwenspersonen', 'handlerGroup' => 'integriteit', 'acknowledgementDays' => 7, 'feedbackDays' => 91, 'reporterFields' => ['status']],
			actual: $declaration
		);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$opener = new PortalReportCase(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		self::assertTrue(condition: $opener->declares(caseType: $data['caseType']));

		$manifest = json_decode((string)file_get_contents(self::SETTINGS . '/packages/melding-misstand/package.json'), true);
		self::assertSame(expected: 'on-request', actual: $manifest['install'], message: 'an example set is installed on request, never on every install');
	}//end testTheExampleCaseTypeDeclaresTheReport()

	/**
	 * The caseType schema declares every key of the declaration, and the case schema the report reference,
	 * so OpenRegister keeps them instead of dropping undeclared properties.
	 * @return void
	 */
	public function testTheSchemasDeclareTheDeclarationAndTheReference(): void {
		$fragment = json_decode((string)file_get_contents(self::SETTINGS . '/register.d/99-case-type-portal-report.json'), true);
		$schemas = $fragment['components']['schemas'];

		self::assertSame(
			expected: ['custodianGroup', 'handlerGroup', 'acknowledgementDays', 'feedbackDays'],
			actual: array_keys($schemas['caseType']['properties'][PortalReportCase::DECLARATION]['properties'])
		);
		self::assertSame(expected: 'string', actual: $schemas['case']['properties'][PortalReportCase::REPORT_REF]['type']);
	}//end testTheSchemasDeclareTheDeclarationAndTheReference()

	/**
	 * The caseType schema declares which case fields the reporter may be shown, so
	 * OpenRegister keeps reporterFields, and only status and deadline can be named.
	 * @return void
	 */
	public function testTheSchemaDeclaresTheFieldsAReporterMaySee(): void {
		$fragment = json_decode((string)file_get_contents(self::SETTINGS . '/register.d/99-case-type-report-thread-facts.json'), true);
		$fields   = $fragment['components']['schemas']['caseType']['properties'][PortalReportCase::DECLARATION]['properties']['reporterFields'];

		self::assertSame(expected: 'array', actual: $fields['type']);
		self::assertSame(expected: ['status', 'deadline'], actual: $fields['items']['enum']);
	}//end testTheSchemaDeclaresTheFieldsAReporterMaySee()
	/**
	 * The package ships the handler and custodian roles and the case type's rights rows (Ruben, 3 Dec 2026):
	 * integriteit reads and handles, vertrouwenspersonen only reads, both up to zeer_geheim, without a team.
	 * @return void
	 */
	public function testThePackageGrantsTheHandlerAndTheCustodian(): void {
		$dir = self::SETTINGS . '/packages/melding-misstand';
		$manifest = json_decode((string)file_get_contents($dir . '/package.json'), true);
		self::assertContains(needle: 'seed', haystack: $manifest['parts']);

		$seed = json_decode((string)file_get_contents($dir . '/seed/10-organisation-roles.json'), true);
		self::assertSame(expected: 'organisatie_rol_schema', actual: $seed['schema']);
		$roles = $seed['rows'];
		self::assertSame(
			expected: ['Integriteit' => 'integriteit', 'Vertrouwenspersonen' => 'vertrouwenspersonen'],
			actual: array_column($roles, 'ncGroupId', 'roleName')
		);

		$caseType = json_decode((string)file_get_contents($dir . '/case-type.json'), true)['caseType'];
		$rows = (new CaseTypeRightsMatrixRows())->rows(
			caseTypes: [['id' => $caseType['id'], 'rightsMatrix' => $caseType['rightsMatrix']]],
			roles: $roles
		);

		$byGroup = [];
		foreach ($rows as $row) {
			self::assertSame(expected: $caseType['id'], actual: $row['where']['caseType']);
			self::assertContains(needle: 'zeer_geheim', haystack: $row['where']['confidentiality']['$in']);
			self::assertContains(needle: 'integriteit', haystack: $row['values'], message: 'a report is assigned to integriteit');
			$byGroup[$row['group']] = array_merge(($byGroup[$row['group']] ?? []), $row['actions']);
		}

		self::assertEqualsCanonicalizing(expected: ['read', 'update', 'handle', 'readFiles', 'addFiles'], actual: $byGroup['integriteit']);
		self::assertEqualsCanonicalizing(expected: ['read', 'readFiles'], actual: $byGroup['vertrouwenspersonen']);
	}//end testThePackageGrantsTheHandlerAndTheCustodian()
}//end class
