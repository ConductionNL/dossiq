<?php

/**
 * Zrc-017: the informatieobjecttype of a document belongs to the zaaktype of the case
 *
 * The check searches the zaaktype-informatieobjecttype links. A search that ran
 * and found none is a breach; a search that failed refuses the request as not
 * verified (decision 224).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\FieldValidator;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\LookupNotCompleted;
use OCA\Dossiq\Service\Zgw\ZgwZrcZaakinformatieobjectRules;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What a ZaakInformatieObject create answers per outcome of the zrc-017 link search.
 *
 * @covers \OCA\Dossiq\Service\Zgw\ZgwZrcZaakinformatieobjectRules
 * @uses \OCA\Dossiq\Service\ZgwRulesBase
 * @uses \OCA\Dossiq\Service\Zgw\ZgwRuleLookups
 * @uses \OCA\Dossiq\Service\Zgw\ZgwRuleResults
 * @uses \OCA\Dossiq\Service\Zgw\LookupNotCompleted
 * @uses \OCA\Dossiq\Service\FieldValidator
 *
 * @spec openspec/changes/guards-refuse-when-unsure/specs/zgw-business-rules-compliance/spec.md
 */
class ZrcZaakinformatieobjectTypeCheckTest extends TestCase {
	private const CASE_UUID = '11111111-1111-4111-8111-111111111111';
	private const DOC_UUID = '22222222-2222-4222-8222-222222222222';
	private const CASE_TYPE_UUID = '33333333-3333-4333-8333-333333333333';
	private const DOC_TYPE_UUID = '44444444-4444-4444-8444-444444444444';

	/**
	 * Create a ZaakInformatieObject while the link search answers $links, or throws it.
	 *
	 * @param array|\Throwable $links The links found, or the failure of the search.
	 *
	 * @return array The validation result.
	 */
	private function create(array|\Throwable $links): array {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => 'schema:' . $key);

		$rules = new ZgwZrcZaakinformatieobjectRules(
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $settings,
			fieldValidator: new FieldValidator(),
		);

		$objects = [
			self::CASE_UUID => ['caseType' => 'https://example.test/zaaktypen/' . self::CASE_TYPE_UUID],
			self::DOC_UUID => ['documentType' => 'https://example.test/informatieobjecttypen/' . self::DOC_TYPE_UUID],
		];
		$objectService = new class($objects, $links) {
			/**
			 * @param array $objects Objects by uuid.
			 * @param array|\Throwable $links The link search's answer.
			 */
			public function __construct(private array $objects, private array|\Throwable $links) {
			}

			public function find(string $id, string $register, string $schema): mixed {
				return $this->objects[$id] ?? null;
			}

			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				return $requestParams;
			}

			public function searchObjectsPaginated(array $query): array {
				if ($this->links instanceof \Throwable) {
					throw $this->links;
				}

				return ['results' => $this->links];
			}
		};
		$rules->setContext(objectService: $objectService, mappingConfig: ['sourceRegister' => '1']);

		return $rules->rulesZaakinformatieobjectenCreate(
			body: [
				'case' => 'https://example.test/zaken/' . self::CASE_UUID,
				'informatieobject' => 'https://example.test/enkelvoudiginformatieobjecten/' . self::DOC_UUID,
			]
		);
	}//end create()

	/**
	 * A found link passes, and a search that found none is the zrc-017 breach.
	 *
	 * @return void
	 */
	public function testAFoundLinkPassesAndAMissingOneIsABreach(): void {
		$this->assertTrue($this->create(links: [['id' => 'link-1']])['valid']);

		$missing = $this->create(links: []);
		$this->assertFalse($missing['valid']);
		$this->assertSame(400, $missing['status']);
		$this->assertSame('missing-zaaktype-informatieobjecttype-relation', $missing['invalidParams'][0]['code']);
	}//end testAFoundLinkPassesAndAMissingOneIsABreach()

	/**
	 * A search that fails does not let the link through: it throws, and the business rules
	 * service refuses the request as not verified.
	 *
	 * @return void
	 */
	public function testAFailedSearchIsNotAPass(): void {
		try {
			$this->create(links: new \RuntimeException('store down'));
			$this->fail('a failed link search must not answer');
		} catch (LookupNotCompleted $e) {
			$this->assertSame('zaaktype-informatieobjecttype ' . self::CASE_TYPE_UUID . ' ' . self::DOC_TYPE_UUID, $e->lookup);
			$this->assertSame('store down', $e->getMessage());
		}
	}//end testAFailedSearchIsNotAPass()
}//end class
