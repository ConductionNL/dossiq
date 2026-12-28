<?php

/**
 * Shipped Status Phases Unit Tests
 *
 * Proves that the case types named in the process-mining spec ship the phases
 * the "days per phase" matrix groups by.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped status types of two case types and checks their phases.
 */
class ShippedStatusPhasesTest extends TestCase
{
	/**
	 * Collect every status type object in a decoded JSON document.
	 *
	 * @param mixed $node The decoded node.
	 *
	 * @return array<int, array<string, mixed>> The status types found.
	 */
	private function statusTypes(mixed $node): array {
		$found = [];
		if (is_array($node) === false) {
			return $found;
		}

		if (($node['@self']['schema'] ?? null) === 'statusType' || (isset($node['name'], $node['isFinal']) === true && isset($node['caseType']) === true)) {
			$found[] = $node;
		}

		foreach ($node as $child) {
			$found = array_merge($found, $this->statusTypes($child));
		}

		return $found;
	}//end statusTypes()

	/**
	 * Map a status type name to its phase (nl) or null, plus whether it is final.
	 *
	 * @param string $file Path relative to lib/Settings.
	 *
	 * @return array<string, array{phase: ?string, final: bool}> By nl name.
	 */
	private function phases(string $file): array {
		$data  = json_decode(file_get_contents(__DIR__ . '/../../../lib/Settings/' . $file), true, 512, JSON_THROW_ON_ERROR);
		$by    = [];
		foreach ($this->statusTypes($data) as $type) {
			$name = is_array($type['name']) === true ? (string)$type['name']['nl'] : (string)$type['name'];
			$phase = $type['phase'] ?? null;
			if (is_array($phase) === true) {
				$phase = $phase['nl'] ?? null;
			}

			$by[$name] = ['phase' => ($phase === null ? null : (string)$phase), 'final' => ($type['isFinal'] === true)];
		}

		return $by;
	}//end phases()

	/**
	 * Woo-verzoek's search, assess and redact statuses share the phase Beoordeling; no final status names one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-days-per-phase-groups-statuses-by-their-phase
	 */
	public function testWooVerzoekDocumentStatusesShareThePhaseBeoordeling(): void {
		$phases = $this->phases(file: 'register.d/81-woo-verzoek.json');

		foreach (['Zoeken documenten', 'Beoordelen documenten', 'Lakken / Anonimiseren'] as $name) {
			self::assertSame(expected: 'Beoordeling', actual: $phases[$name]['phase'], message: $name);
		}

		self::assertTrue($phases['Afgehandeld']['final']);
		self::assertNull($phases['Afgehandeld']['phase']);
	}//end testWooVerzoekDocumentStatusesShareThePhaseBeoordeling()

	/**
	 * Bijstandsaanvraag's running statuses are the phase Uitvoering; its final statuses name none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-carrying-out-a-decision-is-the-phase-uitvoering
	 */
	public function testBijstandsaanvraagRunningStatusesAreUitvoering(): void {
		$phases = $this->phases(file: 'packages/bijstandsaanvraag/case-type.json');

		self::assertSame(expected: 'Uitvoering', actual: $phases['Bijstand loopt']['phase']);
		self::assertSame(expected: 'Uitvoering', actual: $phases['Re-integratie loopt']['phase']);
		self::assertSame(expected: 'Besluit', actual: $phases['Besluit genomen']['phase']);
		foreach (['Afgehandeld', 'Ingetrokken'] as $final) {
			self::assertTrue($phases[$final]['final'], $final);
			self::assertNull($phases[$final]['phase'], $final);
		}
	}//end testBijstandsaanvraagRunningStatusesAreUitvoering()

	/**
	 * Find the first `reviewerAccess` declaration in a decoded JSON document.
	 *
	 * @param mixed $node The decoded node.
	 *
	 * @return array<string, mixed>|null The declaration, or null.
	 */
	private function reviewerAccess(mixed $node): ?array {
		if (is_array($node) === false) {
			return null;
		}

		if (isset($node['reviewerAccess']) === true && is_array($node['reviewerAccess']) === true) {
			return $node['reviewerAccess'];
		}

		foreach ($node as $child) {
			$found = $this->reviewerAccess($child);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end reviewerAccess()

	/**
	 * The Woo case type names the assessment schema and its case field as reviewer-access records.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-request-scoped-access/spec.md#requirement-the-woo-case-type-keeps-its-assessments-private-to-the-request-req-wsa-002
	 */
	public function testTheWooCaseTypeDeclaresReviewerAccessOverTheAssessments(): void {
		$data   = json_decode(file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/81-woo-verzoek.json'), true, 512, JSON_THROW_ON_ERROR);
		$access = $this->reviewerAccess($data);

		self::assertNotNull($access);
		self::assertContains(['schemaKey' => 'woo_assessment_schema', 'caseField' => 'caseRef'], $access['records']);
		self::assertSame('dossiq-coordinators', $access['supervisorGroup'] ?? null);
		self::assertFalse($access['hideOthers'] ?? null);
	}//end testTheWooCaseTypeDeclaresReviewerAccessOverTheAssessments()
}//end class
