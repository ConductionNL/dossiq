<?php

/**
 * Unit tests for DrcObjectLinkRules.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\FieldValidator;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\DrcDocumentRelations;
use OCA\Dossiq\Service\Zgw\DrcObjectLinkRules;
use OCA\Dossiq\Service\Zgw\ZgwRuleLookups;
use OCA\Dossiq\Service\Zgw\ZgwRuleResults;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The search half of the ObjectService, as the object link rules call it.
 */
interface DrcObjectLinkSearchStub {
	public function buildSearchQuery(array $requestParams, string $register, string $schema): array;

	public function searchObjectsPaginated(array $query): array;
}//end interface

/**
 * The create rules of an objectinformatieobject, with the real relations behind them.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\DrcObjectLinkRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DrcDocumentRelations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleLookups::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[UsesClass(\OCA\Dossiq\Service\FieldValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentLink::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RelationSearch::class)]
class DrcObjectLinkRulesTest extends TestCase {
	private const DOCUMENT = '71000000-1111-4222-8333-444455556666';

	private const CASE = '72000000-1111-4222-8333-444455556666';

	private const DOCUMENT_URL = 'https://drc.example.com/enkelvoudiginformatieobjecten/' . self::DOCUMENT;

	private const CASE_URL = 'https://zrc.example.com/zaken/' . self::CASE;

	private const DECISION_URL = 'https://brc.example.com/besluiten/' . self::CASE;

	/**
	 * Every query the rules and their relations sent.
	 *
	 * @var array<int, array>
	 */
	private array $queries = [];

	/**
	 * The context of every error the rules logged.
	 *
	 * @var array<int, array>
	 */
	private array $errors = [];

	/**
	 * Build the rules, with a search that answers from its query when one is given.
	 *
	 * @param \Closure|null $answer Maps a query to a search result, or null for no context.
	 * @param array $mappingConfig The mapping configuration.
	 * @param array<string, string> $schemas Schema per settings key; a missing key answers its own name.
	 *
	 * @return DrcObjectLinkRules
	 */
	private function rules(?\Closure $answer, array $mappingConfig = ['sourceRegister' => '5'], array $schemas = []): DrcObjectLinkRules {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($schemas[$key] ?? $key));
		$logger = $this->createMock(LoggerInterface::class);

		$lookups = new ZgwRuleLookups(settingsService: $settings);
		$logger->method('error')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->errors[] = $context;
			}
		);
		$parts   = ['lookups' => $lookups, 'results' => new ZgwRuleResults(logger: $logger), 'settingsService' => $settings, 'fieldValidator' => new FieldValidator()];
		$rules   = new DrcObjectLinkRules(...$parts, relations: new DrcDocumentRelations(...$parts));
		if ($answer === null) {
			return $rules;
		}

		$search = $this->createMock(DrcObjectLinkSearchStub::class);
		$search->method('buildSearchQuery')->willReturnCallback(
			static fn (array $requestParams, string $register, string $schema): array => ($requestParams + ['@schema' => $schema])
		);
		$search->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query) use ($answer): array {
				$this->queries[] = $query;
				return $answer($query);
			}
		);
		$lookups->setContext(objectService: $search, mappingConfig: $mappingConfig);

		return $rules;
	}//end rules()

	/**
	 * Whether a query is the drc-004 lookup, which names the object before the document.
	 *
	 * @param array $query The query.
	 *
	 * @return bool
	 */
	private static function isCounterpartLookup(array $query): bool {
		return in_array(array_key_first($query), ['case', 'decision'], true);
	}//end isCounterpartLookup()

	/**
	 * A refusal on the object field.
	 *
	 * @param string $detail The detail.
	 * @param string $code The code.
	 * @param string $reason The reason.
	 * @param string $name The field the refusal names.
	 *
	 * @return array
	 */
	private function refusal(string $detail, string $code, string $reason, string $name = 'object'): array {
		return [
			'valid' => false,
			'status' => 400,
			'detail' => $detail,
			'invalidParams' => [['name' => $name, 'code' => $code, 'reason' => $reason]],
			'enrichedBody' => [],
		];
	}//end refusal()

	/**
	 * Drc-002: the object URL is a URL, holds a uuid and points at what the objectType says.
	 *
	 * @return void
	 */
	public function testTheObjectUrlIsCheckedAgainstItsType(): void {
		$rules = $this->rules(answer: null);

		$this->assertSame(
			$this->refusal(detail: 'De object URL is ongeldig.', code: 'bad-url', reason: 'De object URL is ongeldig.'),
			$rules->rulesObjectinformatieobjectenCreate(body: ['object' => 'geen url'])
		);
		// A URL without a uuid is already no valid URL here, so it gets the same refusal.
		$this->assertSame(
			$this->refusal(detail: 'De object URL is ongeldig.', code: 'bad-url', reason: 'De object URL is ongeldig.'),
			$rules->rulesObjectinformatieobjectenCreate(body: ['object' => 'https://zrc.example.com/zaken'])
		);
		$this->assertSame(
			$this->refusal(detail: 'De object URL wijst niet naar een zaak.', code: 'invalid-resource', reason: 'De object URL wijst niet naar een zaak resource.'),
			$rules->rulesObjectinformatieobjectenCreate(body: ['object' => self::DECISION_URL, 'objectType' => 'case'])
		);
		$this->assertSame(
			$this->refusal(detail: 'De object URL wijst niet naar een besluit.', code: 'invalid-resource', reason: 'De object URL wijst niet naar een besluit resource.'),
			$rules->rulesObjectinformatieobjectenCreate(body: ['object' => self::CASE_URL, 'objectType' => 'decision'])
		);
	}//end testTheObjectUrlIsCheckedAgainstItsType()

	/**
	 * Drc-002c/d: the ZGW objectType values `zaak` and `besluit` are the case and the decision.
	 *
	 * @return void
	 */
	public function testTheZgwObjectTypesAreCheckedLikeTheirStoredNames(): void {
		$rules = $this->rules(answer: null);

		$notACase = $this->refusal(
			detail: 'De object URL wijst niet naar een zaak.',
			code: 'invalid-resource',
			reason: 'De object URL wijst niet naar een zaak resource.'
		);
		$this->assertSame(
			expected: $notACase,
			actual: $rules->rulesObjectinformatieobjectenCreate(body: ['object' => self::DECISION_URL, 'objectType' => 'zaak'])
		);
		$notADecision = $this->refusal(
			detail: 'De object URL wijst niet naar een besluit.',
			code: 'invalid-resource',
			reason: 'De object URL wijst niet naar een besluit resource.'
		);
		$this->assertSame(
			expected: $notADecision,
			actual: $rules->rulesObjectinformatieobjectenCreate(body: ['object' => self::CASE_URL, 'objectType' => 'besluit'])
		);

		// Drc-004 runs for a ZGW objectType too: a besluit link without its BesluitInformatieObject is inconsistent.
		$besluit = 'Er bestaat geen BesluitInformatieObject in de Besluiten API voor deze combinatie.';
		$none    = static fn (array $query): array => ['results' => []];
		$this->assertSame(
			expected: $this->refusal(detail: $besluit, code: 'inconsistent-relation', reason: $besluit, name: 'nonFieldErrors'),
			actual: $this->rules(answer: $none)->rulesObjectinformatieobjectenCreate(
				body: ['informatieobject' => self::DOCUMENT_URL, 'object' => self::DECISION_URL, 'objectType' => 'besluit']
			)
		);
	}//end testTheZgwObjectTypesAreCheckedLikeTheirStoredNames()

	/**
	 * The informatieobject URL is the rules service's to check: these rules take it as given.
	 *
	 * @return void
	 */
	public function testTheDocumentUrlIsNotCheckedHere(): void {
		$result = $this->rules(answer: null)->rulesObjectinformatieobjectenCreate(body: ['informatieobject' => 'geen url']);

		$this->assertTrue($result['valid']);
	}//end testTheDocumentUrlIsNotCheckedHere()

	/**
	 * Without a context, a document or an object nothing is looked up and the body passes as sent.
	 *
	 * @return void
	 */
	public function testNothingIsLookedUpWithoutContextDocumentOrObject(): void {
		$body = ['informatieobject' => self::DOCUMENT_URL, 'object' => self::CASE_URL, 'objectType' => 'case'];
		$hit  = static fn (array $query): array => ['total' => 1];

		$this->assertSame(
			['valid' => true, 'status' => 200, 'detail' => '', 'enrichedBody' => $body],
			$this->rules(answer: null)->rulesObjectinformatieobjectenCreate(body: $body)
		);
		$this->assertTrue($this->rules(answer: $hit)->rulesObjectinformatieobjectenCreate(body: ['object' => self::CASE_URL])['valid']);
		$this->assertTrue($this->rules(answer: $hit)->rulesObjectinformatieobjectenCreate(body: ['informatieobject' => self::DOCUMENT_URL])['valid']);
		$this->assertTrue($this->rules(answer: $hit)->rulesObjectinformatieobjectenCreate(body: [])['valid']);
		$this->assertSame([], $this->queries);
	}//end testNothingIsLookedUpWithoutContextDocumentOrObject()

	/**
	 * Drc-003 runs before drc-004, and the relations read in the same context as these rules.
	 *
	 * @return void
	 */
	public function testADuplicateIsRefusedBeforeTheCounterpartIsLookedUp(): void {
		$result = $this->rules(answer: static fn (array $query): array => ['total' => 1])->rulesObjectinformatieobjectenCreate(
			body: ['informatieobject' => self::DOCUMENT_URL, 'object' => self::CASE_URL, 'objectType' => 'case']
		);

		$this->assertSame('unique', $result['invalidParams'][0]['code']);
		$this->assertCount(1, $this->queries);
		$this->assertSame('document_link_schema', $this->queries[0]['@schema']);
	}//end testADuplicateIsRefusedBeforeTheCounterpartIsLookedUp()

	/**
	 * Drc-004: a pair without its ZaakInformatieObject or BesluitInformatieObject is inconsistent.
	 *
	 * @return void
	 */
	public function testAMissingCounterpartIsInconsistent(): void {
		$none = static fn (array $query): array => ['results' => []];
		$zaak = 'Er bestaat geen ZaakInformatieObject in de Zaken API voor deze combinatie.';
		$besluit = 'Er bestaat geen BesluitInformatieObject in de Besluiten API voor deze combinatie.';

		$this->assertSame(
			$this->refusal(detail: $zaak, code: 'inconsistent-relation', reason: $zaak, name: 'nonFieldErrors'),
			$this->rules(answer: $none)->rulesObjectinformatieobjectenCreate(
				body: ['informatieobject' => self::DOCUMENT_URL, 'object' => self::CASE_URL, 'objectType' => 'case']
			)
		);
		$this->assertSame(
			['case' => self::CASE, 'document' => self::DOCUMENT, '_limit' => 1, '@schema' => 'case_document_schema'],
			end($this->queries)
		);
		$this->assertSame(
			$this->refusal(detail: $besluit, code: 'inconsistent-relation', reason: $besluit, name: 'nonFieldErrors'),
			$this->rules(answer: $none)->rulesObjectinformatieobjectenCreate(
				body: ['informatieobject' => self::DOCUMENT_URL, 'object' => self::DECISION_URL, 'objectType' => 'decision']
			)
		);
		$this->assertSame(
			['decision' => self::CASE, 'document' => self::DOCUMENT, '_limit' => 1, '@schema' => 'decision_document_schema'],
			end($this->queries)
		);
	}//end testAMissingCounterpartIsInconsistent()

	/**
	 * Drc-004 passes when the counterpart is found, and refuses when its lookup could not run.
	 *
	 * The found counterpart is the control: the refusal comes from the failed lookup, not from the body.
	 * A lookup that ran and found nothing is the third answer, inconsistent-relation (the test above).
	 *
	 * @return void
	 */
	public function testAFoundCounterpartPassesAndAFailedLookupRefuses(): void {
		$body  = ['informatieobject' => self::DOCUMENT_URL, 'object' => self::CASE_URL, 'objectType' => 'case'];
		$found = static fn (array $query): array => ['total' => (int)self::isCounterpartLookup(query: $query)];
		$down  = static function (array $query): array {
			if (self::isCounterpartLookup(query: $query) === true) {
				throw new \RuntimeException('down');
			}

			return ['total' => 0];
		};

		$this->assertTrue($this->rules(answer: $found)->rulesObjectinformatieobjectenCreate(body: $body)['valid']);
		$this->assertSame([], $this->errors);

		$refused = $this->rules(answer: $down)->rulesObjectinformatieobjectenCreate(body: $body);

		$this->assertSame(
			[
				'valid' => false,
				'status' => 503,
				'detail' => 'De controle van regel drc-004 kon niet worden uitgevoerd. Er is niets gewijzigd. Probeer het later opnieuw.',
				'invalidParams' => [],
				'enrichedBody' => [],
				'code' => 'check-not-completed',
			],
			$refused
		);
		$this->assertSame(
			[['rule' => 'drc-004', 'object' => 'case ' . self::CASE . ' with document ' . self::DOCUMENT, 'cause' => 'down']],
			$this->errors
		);
	}//end testAFoundCounterpartPassesAndAFailedLookupRefuses()

	/**
	 * Drc-004 is skipped without an objectType, for an unknown one, and without a schema or register.
	 *
	 * @return void
	 */
	public function testTheCounterpartLookupNeedsATypeASchemaAndARegister(): void {
		$none = static fn (array $query): array => ['total' => 0];
		$body = ['informatieobject' => self::DOCUMENT_URL, 'object' => self::CASE_URL];

		$this->assertTrue($this->rules(answer: $none)->rulesObjectinformatieobjectenCreate(body: $body)['valid']);
		$this->assertTrue($this->rules(answer: $none)->rulesObjectinformatieobjectenCreate(body: ($body + ['objectType' => 'verzoek']))['valid']);
		$this->assertTrue(
			$this->rules(answer: $none, schemas: ['case_document_schema' => ''])
				->rulesObjectinformatieobjectenCreate(body: ($body + ['objectType' => 'case']))['valid']
		);
		$this->assertTrue($this->rules(answer: $none, mappingConfig: [])->rulesObjectinformatieobjectenCreate(body: ($body + ['objectType' => 'case']))['valid']);
		$this->assertSame([], array_filter($this->queries, [self::class, 'isCounterpartLookup']));
	}//end testTheCounterpartLookupNeedsATypeASchemaAndARegister()
}//end class
