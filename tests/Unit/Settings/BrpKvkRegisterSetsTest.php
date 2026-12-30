<?php

/**
 * BRP/KvK Register Sets Test (brp-kvk-register-sets)
 *
 * Verifies the ADR-037 fragment lib/Settings/register.d/25-brp-kvk.json:
 * schema shapes (Haal Centraal / KvK Zoeken naming, OR bsn format, ADR-011
 * titles+descriptions on every property), the pinned official fixture
 * seeds (personen-mock personas, 11-proef valid; KvK-published fictitious
 * companies incl the four pinned numbers), provenance descriptions on
 * every row, and the additive initiator projection fields on the case
 * schema (union-merge guard: required arrays untouched). Also covers the
 * requester provider declaration (`implements` on both party schemas, with
 * `case.requester` still a semantic reference) and the secrecy indication
 * (`indicatieGeheim` + `logReads` on brpPerson, one flagged seed persona).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/brp-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Repair\InitializeSettings::class)]
class BrpKvkRegisterSetsTest extends TestCase {
	private const PINNED_KVK = ['69599084', '68750110', '69599068', '55344526'];

	/**
	 * The canonical semantic type a requester provider implements (ADR-048).
	 */
	private const REQUESTER_URI = 'https://openregister.app/ns#Requester';

	/**
	 * The seeded persona that carries `geheimhoudingPersoonsgegevens` in the
	 * personen-mock test-data.json — the one row the seed may flag.
	 */
	private const PROTECTED_BSN = '999990792';

	/**
	 * @var array<string,mixed>
	 */
	private array $fragment;

	protected function setUp(): void {
		parent::setUp();
		$path = __DIR__ . '/../../../lib/Settings/register.d/25-brp-kvk.json';
		$this->assertFileExists($path);
		$this->fragment = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray($this->fragment);

	}//end setUp()

	/**
	 * Both schemas exist, are attached to the dossiq register, and use
	 * the official API field naming.
	 *
	 * @return void
	 */
	public function testSchemasFollowOfficialApiNaming(): void {
		$schemas = $this->fragment['components']['schemas'];
		$this->assertArrayHasKey('brpPerson', $schemas);
		$this->assertArrayHasKey('kvkCompany', $schemas);
		$this->assertContains('brpPerson', $this->fragment['components']['registers']['dossiq']['schemas']);
		$this->assertContains('kvkCompany', $this->fragment['components']['registers']['dossiq']['schemas']);

		$person = $schemas['brpPerson']['properties'];
		// 'bsn' is not a registered OpenRegister string format (see the field's
		// own description); the fragment intentionally pattern-validates the
		// nine-digit BSN instead (ADR-011 — no dossiq-side validator).
		$this->assertSame('^[0-9]{9}$', $person['citizenServiceNumber']['pattern'], 'BSN must be pattern-validated as nine digits (ADR-011)');
		foreach (['name', 'birth', 'residence'] as $block) {
			$this->assertArrayHasKey($block, $person, "Haal Centraal block {$block} required");
		}

		$company = $schemas['kvkCompany']['properties'];
		foreach (['kvkNumber', 'tradeName', 'legalForm', 'address'] as $field) {
			$this->assertArrayHasKey($field, $company, "KvK Zoeken field {$field} required");
		}

		$this->assertSame('^[0-9]{8}$', $company['kvkNumber']['pattern']);
		$this->assertSame('schema:Person', $schemas['brpPerson']['x-schema-org']);
		$this->assertSame('schema:Organization', $schemas['kvkCompany']['x-schema-org']);

	}//end testSchemasFollowOfficialApiNaming()

	/**
	 * Every property — nested included — carries a title and description
	 * (ADR-011 / gate-28).
	 *
	 * @return void
	 */
	public function testEveryPropertyCarriesTitleAndDescription(): void {
		$walk = function (array $properties, string $path) use (&$walk): void {
			foreach ($properties as $name => $property) {
				$this->assertNotEmpty($property['title'] ?? '', "{$path}.{$name} missing title (ADR-011)");
				$this->assertNotEmpty($property['description'] ?? '', "{$path}.{$name} missing description (ADR-011)");
				if (($property['type'] ?? '') === 'object' && isset($property['properties'])) {
					$walk($property['properties'], "{$path}.{$name}");
				}
			}
		};

		foreach (['brpPerson', 'kvkCompany'] as $slug) {
			$walk($this->fragment['components']['schemas'][$slug]['properties'], $slug);
		}

	}//end testEveryPropertyCarriesTitleAndDescription()

	/**
	 * A KvK company names the company it belongs to, and the party annotation
	 * points OpenRegister's tree read at that property, so a mandate for a
	 * group reaches the companies below it (portaliq party tree, REQ-PTV-001).
	 * Without the edge every group mandate reaches its root alone.
	 *
	 * @return void
	 */
	public function testKvkCompanyDeclaresItsParentForThePartyTree(): void {
		$company = $this->fragment['components']['schemas']['kvkCompany'];

		$this->assertSame('kvkCompany', ($company['properties']['parentOrganisation']['$ref'] ?? null));
		$this->assertSame('uuid', ($company['properties']['parentOrganisation']['format'] ?? null));
		$this->assertSame(
			'parentOrganisation',
			($company['configuration']['x-openregister-party']['parentProperty'] ?? null)
		);
		$this->assertGreaterThan(0, (int)($company['configuration']['x-openregister-party']['maxDepth'] ?? 0));

	}//end testKvkCompanyDeclaresItsParentForThePartyTree()

	/**
	 * A KvK company carries OpenRegister's registered-organisation party
	 * profile (openregister organisation-register-profile): it declares the
	 * profile and every profile property under the profile's name and type, so
	 * the shared organisation page reads the same paths in dossiq and pipelinq.
	 * None is required, so the change is additive.
	 *
	 * @return void
	 */
	public function testKvkCompanyCarriesTheRegisteredOrganisationProfile(): void {
		$company = $this->fragment['components']['schemas']['kvkCompany'];

		$this->assertSame('registered-organisation', ($company['configuration']['x-openregister-party']['profile'] ?? null));
		$expected = [
			'legalStatus'          => 'string',
			'statutoryName'        => 'string',
			'statutorySeat'        => 'string',
			'incorporatedOn'       => 'string',
			'registeredOn'         => 'string',
			'deregisteredOn'       => 'string',
			'financialYearEnd'     => 'string',
			'employees'            => 'integer',
			'activityCodes'        => 'array',
			'establishments'       => 'array',
			'officers'             => 'array',
			'beneficialOwners'     => 'array',
			'relatedOrganisations' => 'array',
		];
		foreach ($expected as $name => $type) {
			$this->assertSame($type, ($company['properties'][$name]['type'] ?? null), $name);
		}

		$officer = $company['properties']['officers']['items']['properties'];
		$this->assertSame(['name', 'partyRef', 'role', 'authority', 'since', 'until', 'birthDate', 'residence'], array_keys($officer));
		$this->assertSame('date', $officer['since']['format']);
		$owner = $company['properties']['beneficialOwners']['items']['properties'];
		$this->assertArrayHasKey('natureOfInterest', $owner);
		$this->assertArrayHasKey('interestBand', $owner);
		$this->assertSame('boolean', $company['properties']['establishments']['items']['properties']['main']['type']);
		$this->assertSame(['kvkNumber', 'tradeName'], $company['required']);

	}//end testKvkCompanyCarriesTheRegisteredOrganisationProfile()

	/**
	 * Ten personen-mock personas are seeded, every BSN passes the
	 * 11-proef (so OR's bsn format can never reject the import), and
	 * every row carries the fictitious-fixture provenance description.
	 *
	 * @return void
	 */
	public function testSeedPersonsArePinnedMockPersonas(): void {
		$persons = $this->seedRows(schema: 'brpPerson');
		$this->assertCount(10, $persons);

		foreach ($persons as $person) {
			$bsn = $person['citizenServiceNumber'];
			$this->assertTrue($this->elfproef(bsn: $bsn), "seed BSN {$bsn} must be 11-proef valid");
			$this->assertStringContainsString('personen-mock', $person['description'], 'row must name its fixture source');
			$this->assertNotEmpty($person['name']['surname']);
			$this->assertNotEmpty($person['birth']['date']);
			$this->assertNotEmpty($person['displayName']);
			$this->assertSame('dossiq', $person['@self']['register']);
		}

		$bsns = array_column($persons, 'citizenServiceNumber');
		$this->assertSame($bsns, array_unique($bsns), 'seed BSNs must be unique');

	}//end testSeedPersonsArePinnedMockPersonas()

	/**
	 * The seeded persons keep the slug brp-<BSN> (coordinator decision
	 * 29 Nov 2026, option c): the BSNs are fictitious personen-mock test
	 * numbers and OpenRegister freezes a slug once set, so a reslug would
	 * duplicate rows on existing installs. The schema description says so.
	 *
	 * @spec openspec/changes/archive/2026-12-07-contacts-domain/tasks.md
	 *
	 * @return void
	 */
	public function testSeedSlugsCarryTheFictitiousBsnOnPurpose(): void {
		foreach ($this->seedRows(schema: 'brpPerson') as $person) {
			$this->assertSame(expected: 'brp-' . $person['citizenServiceNumber'], actual: $person['@self']['slug']);
			$this->assertStringContainsString(needle: 'geen echte persoon', haystack: $person['description']);
		}

		$description = $this->fragment['components']['schemas']['brpPerson']['description'];
		$this->assertStringContainsString(needle: 'keep the slug brp-<BSN> on purpose', haystack: $description);
		$this->assertStringContainsString(needle: 'official fictitious test number', haystack: $description);

	}//end testSeedSlugsCarryTheFictitiousBsnOnPurpose()

	/**
	 * Ten KvK-published fictitious companies are seeded including the
	 * four pinned contract-lane fixtures, with provenance descriptions.
	 *
	 * @return void
	 */
	public function testSeedCompaniesIncludePinnedFixtures(): void {
		$companies = $this->seedRows(schema: 'kvkCompany');
		$this->assertCount(10, $companies);

		$numbers = array_column($companies, 'kvkNumber');
		foreach (self::PINNED_KVK as $pinned) {
			$this->assertContains($pinned, $numbers, "pinned fixture KVK {$pinned} must be seeded");
		}

		foreach ($companies as $company) {
			$this->assertMatchesRegularExpression('/^[0-9]{8}$/', $company['kvkNumber']);
			$this->assertNotEmpty($company['tradeName']);
			$this->assertNotEmpty($company['legalForm']);
			$this->assertStringContainsString('developers.kvk.nl', $company['description'], 'row must name its fixture source');
		}

		$this->assertSame($numbers, array_unique($numbers), 'seed KvK numbers must be unique');

	}//end testSeedCompaniesIncludePinnedFixtures()

	/**
	 * Both party schemas declare themselves providers of the canonical
	 * ns#Requester semantic type, and `case.requester` keeps its
	 * `referenceSemanticType` rather than becoming a `$ref` to one of them
	 * (REQ-IS-4) — the semantic handoff writes through that reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/initiator-selection/spec.md
	 */
	public function testPartySchemasImplementRequester(): void {
		$schemas = $this->fragment['components']['schemas'];

		foreach (['brpPerson', 'kvkCompany'] as $slug) {
			// UNDER `configuration`, which is where the importer reads it and
			// where `case` already declares ns#Case. At the schema's top level
			// the key parses, imports and is never read: the discovery endpoint
			// would answer "no provider" and the field would stay disabled with
			// nothing reporting why. Asserted at the exact path for that reason,
			// and the top level is asserted EMPTY so the wrong one cannot pass.
			$this->assertContains(
				self::REQUESTER_URI,
				($schemas[$slug]['configuration']['implements'] ?? []),
				"{$slug} must declare ns#Requester under configuration.implements"
			);
			$this->assertArrayNotHasKey(
				'implements',
				$schemas[$slug],
				"{$slug}: a schema-level `implements` is never read"
			);
		}

		$requester = $this->caseSchema()['properties']['requester'];
		$this->assertSame(
			self::REQUESTER_URI,
			($requester['referenceSemanticType'] ?? ''),
			'case.requester must keep its semantic reference'
		);
		$this->assertArrayNotHasKey(
			'$ref',
			$requester,
			'case.requester must not be bound to one schema (the handoff writes through the semantic type)'
		);

	}//end testPartySchemasImplementRequester()

	/**
	 * The KvK number carries OpenRegister's identifier annotation, so another
	 * app (pipelinq's agent panel) finds a dossiq company by a caller's KvK
	 * number through OpenRegister's identifier match and opens dossiq's own page.
	 *
	 * The BSN carries it too (Ruben, 5 Dec 2026: yes, but logged). It stays
	 * shown only on request (`authorization.reveal: explicit`, audited);
	 * OpenRegister matches on it as trusted server code, never returns it, and
	 * writes every such match to the audit trail as a reveal (who asked, the
	 * calling app, the schema, whether it matched).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-contacts-domain/specs/kcc-klantcontact-integratie/spec.md
	 */
	public function testTheKvkNumberAndTheBsnAreFindableByIdentifier(): void {
		$schemas = $this->fragment['components']['schemas'];

		$this->assertSame(
			expected: 'kvk',
			actual: ($schemas['kvkCompany']['properties']['kvkNumber']['x-openregister-identifier'] ?? null)
		);
		$bsn = $schemas['brpPerson']['properties']['citizenServiceNumber'];
		$this->assertSame(expected: 'bsn', actual: ($bsn['x-openregister-identifier'] ?? null));
		$this->assertSame(expected: 'explicit', actual: ($bsn['authorization']['reveal'] ?? null), message: 'The BSN stays shown only on request');
		$this->assertTrue(condition: ($bsn['authorization']['audit'] ?? false), message: 'Every BSN reveal, a match included, is logged');
	}//end testTheKvkNumberAndTheBsnAreFindableByIdentifier()

	/**
	 * brpPerson carries the optional secrecy indication defaulting to
	 * false, and logs every read so a BSN reveal is recorded by
	 * OpenRegister rather than by dossiq (REQ-BRP-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/brp-register/spec.md
	 */
	public function testBrpPersonCarriesIndicatieGeheim(): void {
		$person = $this->fragment['components']['schemas']['brpPerson'];

		$this->assertArrayHasKey('indicatieGeheim', $person['properties']);
		$flag = $person['properties']['indicatieGeheim'];
		$this->assertSame('boolean', $flag['type']);
		$this->assertFalse($flag['default'], 'the indication defaults to false');
		$this->assertNotEmpty($flag['title'] ?? '', 'ADR-011 title');
		$this->assertNotEmpty($flag['description'] ?? '', 'ADR-011 description');
		$this->assertNotContains(
			'indicatieGeheim',
			$person['required'],
			'the property is additive: rows without it stay valid'
		);

		// Same placement argument as `implements`: the flag lives under
		// configuration.x-openregister-processing, the shape `case` and
		// `contactmoment` already use. A top-level `logReads` is inert, and an
		// inert one means a BSN reveal is never logged while the card claims
		// the platform is logging it.
		$processing = ($person['configuration']['x-openregister-processing'] ?? []);
		$this->assertTrue(
			($processing['logReads'] ?? false),
			'brpPerson must log reads so the reveal is a platform-logged read'
		);
		$this->assertArrayNotHasKey(
			'logReads',
			$person,
			'a schema-level `logReads` is never read'
		);
		$this->assertSame(
			'citizenServiceNumber',
			($processing['subjectIdFields']['burger'] ?? ''),
			'the logged read must name the person it is about'
		);

	}//end testBrpPersonCarriesIndicatieGeheim()

	/**
	 * Exactly one of the ten seeded personas is protected, and its BSN is
	 * the personen-mock persona that carries
	 * `geheimhoudingPersoonsgegevens` — taken from the fixture, never
	 * invented (REQ-BRP-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/brp-register/spec.md
	 */
	public function testExactlyOneSeedPersonaIsProtected(): void {
		$persons = $this->seedRows(schema: 'brpPerson');

		$protected = array_values(array_filter(
			$persons,
			static fn (array $row): bool => ($row['indicatieGeheim'] ?? false) === true
		));

		$this->assertCount(1, $protected, 'exactly one seeded persona is protected');
		$this->assertSame(self::PROTECTED_BSN, $protected[0]['citizenServiceNumber']);
		$this->assertStringContainsString(
			'geheimhoudingPersoonsgegevens',
			$protected[0]['description'],
			'the row must name the mock field it was taken from'
		);

		// Every other row is silent on the flag, so "unprotected" is the
		// absence of the property rather than an explicit false — which is
		// what makes the property additive for rows written before it.
		foreach ($persons as $person) {
			if ($person['citizenServiceNumber'] === self::PROTECTED_BSN) {
				continue;
			}

			$this->assertArrayNotHasKey('indicatieGeheim', $person);
		}

	}//end testExactlyOneSeedPersonaIsProtected()

	/**
	 * The case schema carries the three optional initiator projection
	 * fields with ADR-011 titles, initiatorType is the fixed enum, and
	 * none of them landed in the required array (additive guarantee).
	 *
	 * @return void
	 */
	public function testCaseSchemaInitiatorFieldsAreAdditive(): void {
		$case = $this->caseSchema();

		foreach (['initiatorType', 'initiatorSourceId', 'initiatorDisplayName'] as $field) {
			$this->assertArrayHasKey($field, $case['properties'], "case.{$field} must exist");
			$this->assertNotEmpty($case['properties'][$field]['title'] ?? '', "case.{$field} missing title (ADR-011)");
			$this->assertNotEmpty($case['properties'][$field]['description'] ?? '', "case.{$field} missing description (ADR-011)");
			$this->assertNotContains($field, ($case['required'] ?? []), "case.{$field} must stay optional (additive)");
		}

		$this->assertSame(
			['person', 'company', 'contact'],
			$case['properties']['initiatorType']['enum']
		);

	}//end testCaseSchemaInitiatorFieldsAreAdditive()

	/**
	 * The union-merged register (monolith + all fragments) still parses
	 * and the case schema's required array survives the deep-merge
	 * (union-merge corruption guard, V01/V04).
	 *
	 * @return void
	 */
	public function testMergedRegisterSurvivesFragmentUnion(): void {
		$required = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'),
			true
		)['components']['schemas']['case']['required'];

		foreach (glob(__DIR__ . '/../../../lib/Settings/register.d/*.json') as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			$this->assertIsArray($fragment, basename($file) . ' must be valid JSON');
			$fragmentCase = $fragment['components']['schemas']['case'] ?? null;
			if ($fragmentCase !== null && isset($fragmentCase['required'])) {
				$this->fail(basename($file) . ' redefines case.required — list-concat union-merge would corrupt it');
			}
		}

		$this->assertNotEmpty($required, 'case.required must be intact in the monolith');

	}//end testMergedRegisterSurvivesFragmentUnion()

	/**
	 * The `case` schema from the register monolith.
	 *
	 * @return array<string,mixed>
	 */
	private function caseSchema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'),
			true
		);

		return $register['components']['schemas']['case'];

	}//end caseSchema()

	/**
	 * Seed rows for a schema.
	 *
	 * @param string $schema Schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seedRows(string $schema): array {
		return array_values(array_filter(
			$this->fragment['components']['objects'],
			static fn (array $row): bool => ($row['@self']['schema'] ?? '') === $schema
		));

	}//end seedRows()

	/**
	 * Dutch BSN 11-proef.
	 *
	 * @param string $bsn Nine-digit BSN.
	 *
	 * @return bool
	 */
	private function elfproef(string $bsn): bool {
		if (preg_match('/^[0-9]{9}$/', $bsn) !== 1) {
			return false;
		}

		$weights = [9, 8, 7, 6, 5, 4, 3, 2, -1];
		$sum = 0;
		foreach (str_split($bsn) as $index => $digit) {
			$sum += ((int)$digit * $weights[$index]);
		}

		return ($sum % 11) === 0;
	}//end elfproef()
}//end class
