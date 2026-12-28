<?php

/**
 * The scope the consent names travels with the share it allows.
 *
 * Row 13.28's defect, in one sentence: `toestemming` was declared and nothing
 * read it, so `createPartnerShare` wrote a share with no scope and nothing was
 * ever blocked. These tests are the two halves of the fix. A share is not
 * written at all without a covering consent, and the share that IS written
 * carries the consent, its scope and the day it runs out, so the refusal and
 * the share cannot disagree (D-6).
 *
 * MUTATION-CHECKED 2026-09-18: dropping the `consentScope` key from the share
 * payload in CaseSharingService::createPartnerShare() reddens
 * testTheShareCarriesTheScopeTheConsentNames on the scope assertion; removing
 * the `$verdict['allowed'] === false` return reddens
 * testNoShareIsWrittenWithoutAConsent on the store count. Restored after.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseSharingService;
use OCA\Dossiq\Service\Custody\CaseTransferConsentGate;
use OCA\Dossiq\Service\Custody\ConsentRefusal;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Sharing\CaseAccessLinkService;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Sharing\CaseLinkShares;
use OCA\Dossiq\Service\Sharing\FederatedCaseShareService;
use OCA\Dossiq\Service\Sharing\OpenRegisterSharingGateway;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * One saved share, in the shape OpenRegister hands back.
 *
 * A real object rather than an array, because `createPartnerShare` reads the
 * result through `getUuid()` and `jsonSerialize()`. An array double would make
 * the method fatal rather than assert anything.
 */
final class PssSavedShare implements \JsonSerializable {

	/**
	 * Constructor.
	 *
	 * @param string               $uuid The share uuid.
	 * @param array<string, mixed> $data The stored payload.
	 */
	public function __construct(private string $uuid, private array $data) {
	}//end __construct()

	/**
	 * The uuid.
	 *
	 * @return string The uuid.
	 */
	public function getUuid(): string {
		return $this->uuid;
	}//end getUuid()

	/**
	 * The payload.
	 *
	 * @return array<string, mixed> The payload.
	 */
	public function jsonSerialize(): array {
		return array_merge($this->data, ['id' => $this->uuid]);
	}//end jsonSerialize()
}//end class

/**
 * The store the share is written into.
 */
final class PssShareStore {

	/**
	 * Every share written.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $shares = [];

	/**
	 * Store one share.
	 *
	 * @param array<string, mixed> $object   The payload.
	 * @param int|string           $register Ignored.
	 * @param int|string           $schema   Ignored.
	 * @param string|null          $uuid     Ignored.
	 *
	 * @return PssSavedShare The saved share.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): PssSavedShare {
		$register = $options->target->register ?? '';
		$schema = $options->target->schema ?? '';
		$uuid = $options->uuid;
		$this->shares[] = $object;

		return new PssSavedShare(uuid: ('share-' . count($this->shares)), data: $object);
	}//end saveObject()
}//end class

/**
 * No share without a scope, and no scope without a consent.
 *
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
#[UsesClass(\OCA\Dossiq\Service\Custody\CaseTransferConsentGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\ConsentRefusal::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\ConsentStanding::class)]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Sharing\CaseAccessLinkService::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseAccessQuestion::class)]
#[UsesClass(\OCA\Dossiq\Service\Sharing\CaseLinkShares::class)]
#[UsesClass(\OCA\Dossiq\Service\Sharing\CaseLinkShareRecord::class)]
#[UsesClass(\OCA\Dossiq\Service\Sharing\FederatedCaseShareService::class)]
#[UsesClass(\OCA\Dossiq\Service\Sharing\FederatedShareSnapshot::class)]
#[UsesClass(\OCA\Dossiq\Service\Sharing\OpenRegisterSharingGateway::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseShare\ShareStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\StoredInstant::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Service\CaseSharingService::class)]
class PartnerShareScopeTest extends TestCase {

	/**
	 * The store the consent gate reads.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The store the share is written into.
	 *
	 * @var PssShareStore
	 */
	private PssShareStore $shares;

	/**
	 * Settings keys answered as unset in the current case.
	 *
	 * @var array<int, string>
	 */
	private array $unset = [];

	/**
	 * A Wmo case that may not leave without consent.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->shares = new PssShareStore();

		$this->store->seed(
			schema: 'caseType',
			uuid: 'ct-wmo',
			row: ['title' => 'Wmo-melding', 'consentRequiredInsideOrganisation' => false],
		);
		$this->store->seed(
			schema: 'case',
			uuid: 'case-1',
			row: ['title' => 'Wmo-melding', 'caseType' => 'ct-wmo', 'assignedGroup' => 'wijkteam'],
		);
	}//end setUp()

	/**
	 * Without a consent, no share is written at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-the-recorded-scope-travels-with-the-share-req-cst-02
	 */
	public function testNoShareIsWrittenWithoutAConsent(): void {
		$answer = $this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'read',
			createdBy: 'jan',
		);

		self::assertArrayHasKey('error', $answer, 'A share with no scope is the defect, so it is not written.');
		self::assertSame(CaseTransferConsentGate::NO_CONSENT, $answer['rule']);
		self::assertSame([], $this->shares->shares, 'Nothing reached the register.');
	}//end testNoShareIsWrittenWithoutAConsent()

	/**
	 * The share carries the consent, its scope and the day it runs out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-the-recorded-scope-travels-with-the-share-req-cst-02
	 */
	public function testTheShareCarriesTheScopeTheConsentNames(): void {
		$this->store->seed(
			schema: 'toestemming',
			uuid: 'consent-1',
			row: [
				'caseId' => 'case-1',
				'grantedByBsn' => '999990627',
				'grantedDate' => '2026-01-10',
				'validTo' => '2099-12-31',
				'withdrawn' => false,
				'recipientParties' => ['zorgpartner-bv'],
				'tegegevens' => ['ondersteuningsplan'],
			],
		);

		$share = $this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'read',
			createdBy: 'jan',
		);

		self::assertArrayNotHasKey('error', $share);
		self::assertCount(1, $this->shares->shares);

		$written = $this->shares->shares[0];
		self::assertSame(
			['ondersteuningsplan'],
			$written['consentScope'],
			'The partner sees only what the consent names, so the share has to carry it.',
		);
		self::assertSame('consent-1', $written['consentId'], 'And it names the consent it was allowed by.');
		self::assertSame('2099-12-31', $written['consentUntil'], 'And the day that permission ends.');
		self::assertSame(['ondersteuningsplan'], $share['consentScope'], 'The caller is told the same thing that was stored.');
	}//end testTheShareCarriesTheScopeTheConsentNames()

	/**
	 * Seed a consent that lets zorgpartner-bv receive case-1.
	 *
	 * @return void
	 */
	private function seedConsent(): void {
		$this->store->seed(
			schema: 'toestemming',
			uuid: 'consent-1',
			row: [
				'caseId' => 'case-1',
				'grantedByBsn' => '999990627',
				'grantedDate' => '2026-01-10',
				'validTo' => '2099-12-31',
				'withdrawn' => false,
				'recipientParties' => ['zorgpartner-bv'],
				'tegegevens' => ['ondersteuningsplan'],
			],
		);
	}//end seedConsent()

	/**
	 * The note to the partner and the fields it does not see travel on the share.
	 *
	 * @return void
	 */
	public function testTheShareCarriesTheMessageAndTheFieldsLeftOut(): void {
		$this->seedConsent();

		$share = $this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'bekijken_bijdragen',
			createdBy: 'jan',
			message: '  Graag jullie advies.  ',
			fieldExclusions: ['description', 'priority', 'description'],
		);

		self::assertArrayNotHasKey('error', $share);
		$written = $this->shares->shares[0];
		self::assertSame('Graag jullie advies.', $written['message']);
		self::assertSame('["description","priority"]', $written['fieldExclusions'], 'Stored once each, JSON-encoded as the schema declares.');
		self::assertSame(
			[],
			(new RealSchemaValidator())->errors(slug: 'caseShare', payload: $written),
			'The register accepts a partner share with a message and exclusions.'
		);
	}//end testTheShareCarriesTheMessageAndTheFieldsLeftOut()

	/**
	 * Without a message or exclusions the share carries neither key.
	 *
	 * @return void
	 */
	public function testAShareWithoutMessageOrExclusionsCarriesNeither(): void {
		$this->seedConsent();

		$this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'bekijken',
			createdBy: 'jan',
			message: '   ',
		);

		self::assertArrayNotHasKey('message', $this->shares->shares[0]);
		self::assertArrayNotHasKey('fieldExclusions', $this->shares->shares[0]);
	}//end testAShareWithoutMessageOrExclusionsCarriesNeither()

	/**
	 * A field outside the allow-list is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnknownFieldIsRefusedNotDropped(): void {
		$this->seedConsent();

		$answer = $this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'bekijken',
			createdBy: 'jan',
			fieldExclusions: ['description', 'bsn'],
		);

		self::assertSame('Unknown case field: bsn', $answer['error']);
		self::assertSame([], $this->shares->shares, 'Nothing reached the register.');
	}//end testAnUnknownFieldIsRefusedNotDropped()

	/**
	 * The partner share the service writes is one the real caseShare schema accepts.
	 *
	 * A partner share carries no public token, so `token` cannot be required
	 * (case-sharing-mints-access-links 3.5). Validated against the merged live
	 * register, with the exact payload the service handed to the store.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md
	 */
	public function testTheWrittenPartnerShareIsValidAgainstTheRealSchema(): void {
		$this->store->seed(
			schema: 'toestemming',
			uuid: 'consent-1',
			row: [
				'caseId' => 'case-1',
				'grantedByBsn' => '999990627',
				'grantedDate' => '2026-01-10',
				'validTo' => '2099-12-31',
				'withdrawn' => false,
				'recipientParties' => ['zorgpartner-bv'],
				'tegegevens' => ['ondersteuningsplan'],
			],
		);

		$this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'read',
			createdBy: 'jan',
		);

		self::assertCount(1, $this->shares->shares);
		self::assertArrayNotHasKey('token', $this->shares->shares[0]);
		self::assertSame(
			[],
			(new RealSchemaValidator())->errors(slug: 'caseShare', payload: $this->shares->shares[0]),
			'The register refuses a partner share it requires a token on.'
		);
	}//end testTheWrittenPartnerShareIsValidAgainstTheRealSchema()

	/**
	 * Without a share register or schema configured, no share is written.
	 *
	 * @param string $key The settings key left unset.
	 *
	 * @return void
	 */
	#[DataProvider('storeKeys')]
	public function testNoShareIsWrittenWithoutAConfiguredStore(string $key): void {
		$this->seedConsent();
		$this->unset = [$key];

		$answer = $this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'read',
			createdBy: 'jan',
		);

		self::assertSame(['error' => 'Service unavailable'], $answer);
		self::assertSame([], $this->shares->shares, 'Nothing reached the register.');
	}//end testNoShareIsWrittenWithoutAConfiguredStore()

	/**
	 * The settings keys a share store needs.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function storeKeys(): array {
		return [
			'no register' => ['register'],
			'no share schema' => ['case_share_schema'],
		];
	}//end storeKeys()

	/**
	 * A consent for a different partner writes no share for this one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-the-recorded-scope-travels-with-the-share-req-cst-02
	 */
	public function testAConsentForAnotherPartnerWritesNoShare(): void {
		$this->store->seed(
			schema: 'toestemming',
			uuid: 'consent-1',
			row: [
				'caseId' => 'case-1',
				'grantedByBsn' => '999990627',
				'grantedDate' => '2026-01-10',
				'validTo' => '2099-12-31',
				'recipientParties' => ['andere-zorgpartner'],
				'tegegevens' => ['ondersteuningsplan'],
			],
		);

		$answer = $this->sharing()->createPartnerShare(
			caseId: 'case-1',
			partnerId: 'zorgpartner-bv',
			permissionLevel: 'read',
			createdBy: 'jan',
		);

		self::assertArrayHasKey('error', $answer);
		self::assertSame([], $this->shares->shares);
	}//end testAConsentForAnotherPartnerWritesNoShare()

	/**
	 * The sharing service under test, with a real consent gate.
	 *
	 * @return CaseSharingService The service.
	 */
	private function sharing(): CaseSharingService {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$settings = $this->settings();

		$gateway = $this->createMock(originalClassName: OpenRegisterSharingGateway::class);
		$gateway->method('objectService')->willReturn($this->shares);

		return new CaseSharingService(
			settingsService: $settings,
			gateway: $gateway,
			caseAccess: $this->createStub(CaseAccessQuestionInterface::class),
			accessLinks: $this->createStub(CaseAccessLinkService::class),
			linkShares: $this->createStub(CaseLinkShares::class),
			federatedShares: $this->createStub(FederatedCaseShareService::class),
			consent: new CaseTransferConsentGate(
				settingsService: $settings,
				logger: $logger,
				refusals: new ConsentRefusal(l10n: new SourceL10n()),
			),
			logger: $logger,
		);
	}//end sharing()

	/**
	 * A settings service that answers the in-memory store and the slugs it holds.
	 *
	 * @return SettingsService The settings service.
	 */
	private function settings(): SettingsService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$unset = $this->unset;
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = '') use ($unset): string {
				if (in_array($key, $unset, true) === true) {
					return $default;
				}

				$map = [
					'register' => 'dossiq',
					'case_schema' => 'case',
					'case_type_schema' => 'caseType',
					'consent_schema' => 'toestemming',
					'case_share_schema' => 'caseShare',
				];

				return ($map[$key] ?? $default);
			}
		);

		return $settings;
	}//end settings()
}//end class
