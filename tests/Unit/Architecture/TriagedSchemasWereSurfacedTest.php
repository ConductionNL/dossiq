<?php

/**
 * Structural guard: the sixteen schemas the surface triage named were kept and surfaced.
 *
 * The no-schema-without-a-surface triage (archived 2026-10-07) found sixteen
 * schemas that nothing showed. Each traced to a change that shipped its
 * storage and its seeds, so the fate of every one was "surface", never
 * "retire": an instance may have been filling it since that change shipped,
 * and deleting it on the strength of having no reader would destroy rows.
 * This test holds that decision: every triaged slug is still declared, and
 * every one now has a surface.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/quality-gates/spec.md#requirement-schema-only-registrations-are-retired-or-surfaced-req-qg-shs-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The triaged schemas are surfaced, not retired.
 */
#[CoversClass(\OCA\Dossiq\Tests\Unit\Architecture\SchemaSurfaceScanner::class)]
class TriagedSchemasWereSurfacedTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * The slugs the triage named, each with the fate "surface"
	 * (openspec/changes/archive/2026-10-07-no-schema-without-a-surface/tasks.md, task 1.2).
	 *
	 * @var list<string>
	 */
	private const TRIAGED = [
		'avgIncident',
		'case-location',
		'conflictRecord',
		'fieldEvidence',
		'gezinsplan',
		'indicatiestelling',
		'jeugdwetZaak',
		'mdoOverleg',
		'participatiewetZaak',
		'reIntegratieTraject',
		'sociaalDomeinAuditLog',
		'supplierKpi',
		'supplierUser',
		'syncQueue',
		'toestemming',
		'wmoZaak',
	];

	/**
	 * The scanner pointed at the real register, as SchemaHasSurfaceTest reads it.
	 *
	 * @return SchemaSurfaceScanner The scanner.
	 */
	private function scanner(): SchemaSurfaceScanner {
		$fragments = glob(pattern: self::ROOT.'/lib/Settings/register.d/*.json');
		if ($fragments === false) {
			$fragments = [];
		}

		return new SchemaSurfaceScanner(
			registerFiles: array_merge([self::ROOT.'/lib/Settings/dossiq_register.json'], $fragments),
			manifestFile: self::ROOT.'/src/manifest.json',
			sourceDirs: [self::ROOT.'/lib', self::ROOT.'/src'],
			excludeDirs: [self::ROOT.'/lib/Settings'],
		);
	}//end scanner()

	/**
	 * Every triaged schema is still declared: none was deleted for having no reader.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md#requirement-schema-only-registrations-are-retired-or-surfaced-req-qg-shs-2
	 */
	public function testNoTriagedSchemaWasRetired(): void {
		$declared = $this->scanner()->declaredSlugs();

		$missing = array_values(array: array_diff(self::TRIAGED, $declared));

		$this->assertSame(expected: [], actual: $missing, message: 'a schema the triage said to surface is no longer declared');
	}//end testNoTriagedSchemaWasRetired()

	/**
	 * Every triaged schema has a surface now.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md#requirement-schema-only-registrations-are-retired-or-surfaced-req-qg-shs-2
	 */
	public function testEveryTriagedSchemaIsSurfaced(): void {
		$dark = array_values(array: array_intersect(self::TRIAGED, $this->scanner()->orphanSlugs()));

		$this->assertSame(expected: [], actual: $dark, message: 'a schema the triage said to surface has no surface');
	}//end testEveryTriagedSchemaIsSurfaced()
}//end class
