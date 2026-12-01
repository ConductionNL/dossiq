<?php

/**
 * Tests for the configuration edges of the mandate verifier and the template engine choice.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\DecisionTemplateEngine;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A half-configured mandate register and a malformed decision-kind map.
 */
#[CoversClass(MandaatVerifier::class)]
#[CoversClass(DecisionTemplateEngine::class)]
class MandaatAndEngineConfigTest extends TestCase {

	/**
	 * A register or schema left empty reads no scheme, and the store is never searched.
	 *
	 * @return void
	 */
	public function testAHalfConfiguredMandateRegisterHasNoScheme(): void {
		foreach ([['register' => 'dossiq'], ['mandaat_regeling_schema' => 'mandaat']] as $config) {
			$store = new class {
				/**
				 * Searches made.
				 *
				 * @var int
				 */
				public int $searches = 0;

				/**
				 * Record a search.
				 *
				 * @param string               $register The register.
				 * @param string               $schema   The schema.
				 * @param array<string, mixed> $filters  The filters.
				 *
				 * @return array<int, array<string, mixed>> A scheme naming every case type.
				 */
				public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
					$this->searches++;
					return [['mandateGroups' => [['caseTypes' => []]]]];
				}
			};
			$settings = $this->createMock(originalClassName: SettingsService::class);
			$settings->method('getObjectService')->willReturn($store);
			$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

			$verifier = new MandaatVerifier(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));

			$this->assertSame(expected: [], actual: $verifier->resolveMandaatRegeling('vergunning'));
			$this->assertSame(expected: 0, actual: $store->searches);
		}
	}//end testAHalfConfiguredMandateRegisterHasNoScheme()

	/**
	 * A case type whose decision-kind map is not a list renders with filinq.
	 *
	 * @return void
	 */
	public function testAMalformedKindMapRendersWithFilinq(): void {
		$store = $this->createMock(originalClassName: CaseStatusStore::class);
		$store->method('loadCase')->with('case-1')->willReturn(['caseType' => 'ct-1']);
		$caseTypes = $this->createMock(originalClassName: CaseTypeResolver::class);
		$caseTypes->expects($this->once())->method('effectiveCaseType')->with('ct-1')
			->willReturn(['id' => 'ct-1', 'decisionDocuments' => 'vendor:xential']);

		$engines = new DecisionTemplateEngine(store: $store, caseTypes: $caseTypes, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: DecisionTemplateEngine::DEFAULT_ENGINE, actual: $engines->engineFor('case-1', 'tpl-grant'));
		$this->assertSame(expected: 'filinq', actual: DecisionTemplateEngine::DEFAULT_ENGINE);
	}//end testAMalformedKindMapRendersWithFilinq()
}//end class
