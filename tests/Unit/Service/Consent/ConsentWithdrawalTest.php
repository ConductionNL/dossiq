<?php

/**
 * Unit tests for ConsentWithdrawal.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consent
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
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consent;

use DateTimeImmutable;
use OCA\Dossiq\Service\Consent\ConsentWithdrawal;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A withdrawal ends the consent today, only on its own case, and only when it may.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */
class ConsentWithdrawalTest extends TestCase {

	/**
	 * The object service double: holds consents by id and records each patch.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * The withdrawal over a store holding these consents.
	 *
	 * @param array<string, array<string, mixed>> $consents Consents by id.
	 *
	 * @return ConsentWithdrawal
	 */
	private function withdrawal(array $consents): ConsentWithdrawal {
		$this->store = new class($consents) {
			/**
			 * The patches written, as [id, changes].
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $consents Consents by id.
			 */
			public function __construct(
				private array $consents,
			) {
			}

			/**
			 * Find a consent, or throw as OpenRegister does.
			 *
			 * @param string $id The id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): array {
				if ($id === 'refused') {
					throw new RuntimeException('Access denied', 403);
				}

				if ($id === 'broken') {
					throw new RuntimeException('Database gone');
				}

				return ($this->consents[$id] ?? throw new DoesNotExistException('not found'));
			}

			/**
			 * Merge the changes onto the consent and record the patch.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$id = $patch->objectId;
				$this->patches[] = [$id, $patch->data];
				$this->consents[$id] = array_replace($this->consents[$id], $patch->data);
				return $this->consents[$id];
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'consent_schema' => 'toestemming'][$key] ?? $default)
		);

		return new ConsentWithdrawal(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end withdrawal()

	/**
	 * A valid consent without an end ends today and is withdrawn.
	 *
	 * @return void
	 */
	public function testAConsentWithoutAnEndIsWithdrawnToday(): void {
		$service = $this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-1', 'recipientParties' => ['GGD']]]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', userId: 'pieter', today: new DateTimeImmutable('2026-11-29'));

		$this->assertSame(expected: ConsentWithdrawal::WITHDRAWN, actual: $result['outcome']);
		$this->assertSame(expected: [['k1', ['withdrawn' => true, 'validTo' => '2026-11-29']]], actual: $this->store->patches);
		$this->assertTrue(condition: $result['consent']['withdrawn']);
	}//end testAConsentWithoutAnEndIsWithdrawnToday()

	/**
	 * Case and consent ids are read without surrounding spaces.
	 *
	 * @return void
	 */
	public function testPaddedIdsAreTrimmed(): void {
		$service = $this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-1']]);

		$result = $service->withdraw(caseId: ' case-1 ', consentId: ' k1 ', userId: 'pieter', today: new DateTimeImmutable('2026-11-29'));

		$this->assertSame(expected: ConsentWithdrawal::WITHDRAWN, actual: $result['outcome']);
		$this->assertSame(expected: [['k1', ['withdrawn' => true, 'validTo' => '2026-11-29']]], actual: $this->store->patches);
	}//end testPaddedIdsAreTrimmed()

	/**
	 * An empty consent id is not found, even when the store would answer for it.
	 *
	 * @return void
	 */
	public function testAnEmptyConsentIdIsNotFound(): void {
		$service = $this->withdrawal(consents: ['' => ['id' => '', 'caseId' => 'case-1']]);

		$result = $service->withdraw(caseId: 'case-1', consentId: '  ', userId: 'pieter');

		$this->assertSame(expected: ['outcome' => ConsentWithdrawal::NOT_FOUND, 'consent' => null], actual: $result);
		$this->assertSame(expected: [], actual: $this->store->patches);
	}//end testAnEmptyConsentIdIsNotFound()

	/**
	 * An end date later than today moves to today; an earlier one stays.
	 *
	 * @return void
	 */
	public function testTheEndMovesToTodayOnlyWhenItRanLater(): void {
		$service = $this->withdrawal(consents: []);

		$this->assertSame(
			expected: ['withdrawn' => true, 'validTo' => '2026-11-29'],
			actual: $service->changesFor(consent: ['validTo' => '2027-04-06'], today: '2026-11-29')
		);
		$this->assertSame(
			expected: ['withdrawn' => true],
			actual: $service->changesFor(consent: ['validTo' => '2026-10-01'], today: '2026-11-29')
		);
	}//end testTheEndMovesToTodayOnlyWhenItRanLater()

	/**
	 * A consent of another case answers as not found and nothing is written.
	 *
	 * @return void
	 */
	public function testAConsentOfAnotherCaseIsNotFound(): void {
		$service = $this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-2']]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', userId: 'pieter');

		$this->assertSame(expected: ConsentWithdrawal::NOT_FOUND, actual: $result['outcome']);
		$this->assertNull(actual: $result['consent']);
		$this->assertSame(expected: [], actual: $this->store->patches);
	}//end testAConsentOfAnotherCaseIsNotFound()

	/**
	 * A consent that does not exist, or that cannot be read, is not found.
	 *
	 * @return void
	 */
	public function testAMissingOrRefusedConsentIsNotFound(): void {
		$service = $this->withdrawal(consents: []);

		$outcome = $service->withdraw(caseId: 'case-1', consentId: 'nope', userId: 'pieter')['outcome'];
		$this->assertSame(expected: ConsentWithdrawal::NOT_FOUND, actual: $outcome);
		$outcome = $service->withdraw(caseId: 'case-1', consentId: 'broken', userId: 'pieter')['outcome'];
		$this->assertSame(expected: ConsentWithdrawal::NOT_FOUND, actual: $outcome);
		$this->assertSame(expected: ConsentWithdrawal::NOT_FOUND, actual: $service->withdraw(caseId: '', consentId: 'k1', userId: 'pieter')['outcome']);
	}//end testAMissingOrRefusedConsentIsNotFound()

	/**
	 * The signed-in user of the request is the one the consent is withdrawn for;
	 * without one nothing is read or written.
	 *
	 * @return void
	 */
	public function testWithdrawAsSignedInUserUsesTheSessionUser(): void {
		$this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-1']]);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'consent_schema' => 'toestemming'][$key] ?? $default)
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$signedIn = $this->createMock(originalClassName: IUserSession::class);
		$signedIn->method('getUser')->willReturn($user);
		$signedOut = $this->createMock(originalClassName: IUserSession::class);
		$signedOut->method('getUser')->willReturn(null);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$anonymous = new ConsentWithdrawal(settingsService: $settings, logger: $logger, userSession: $signedOut);
		$this->assertSame(expected: ConsentWithdrawal::FORBIDDEN, actual: $anonymous->withdrawForCurrentUser(caseId: 'case-1', consentId: 'k1')['outcome']);
		$this->assertSame(expected: [], actual: $this->store->patches);

		$service = new ConsentWithdrawal(settingsService: $settings, logger: $logger, userSession: $signedIn);
		$this->assertSame(expected: ConsentWithdrawal::WITHDRAWN, actual: $service->withdrawForCurrentUser(caseId: 'case-1', consentId: 'k1')['outcome']);
		$this->assertCount(expectedCount: 1, haystack: $this->store->patches);
	}//end testWithdrawAsSignedInUserUsesTheSessionUser()

	/**
	 * Without a signed-in user nothing is read or written.
	 *
	 * @return void
	 */
	public function testWithoutAUserNothingIsWithdrawn(): void {
		$service = $this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-1']]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', userId: ' ');

		$this->assertSame(expected: ConsentWithdrawal::FORBIDDEN, actual: $result['outcome']);
		$this->assertSame(expected: [], actual: $this->store->patches);
	}//end testWithoutAUserNothingIsWithdrawn()

	/**
	 * A read OpenRegister refuses this user is forbidden, not missing.
	 *
	 * @return void
	 */
	public function testAReadOpenRegisterRefusesIsForbidden(): void {
		$service = $this->withdrawal(consents: []);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'refused', userId: 'pieter');

		$this->assertSame(expected: ConsentWithdrawal::FORBIDDEN, actual: $result['outcome']);
		$this->assertSame(expected: [], actual: $this->store->patches);
	}//end testAReadOpenRegisterRefusesIsForbidden()

	/**
	 * A consent that says it cannot be withdrawn is refused and left as it is.
	 *
	 * @return void
	 */
	public function testAConsentThatCannotBeWithdrawnIsRefused(): void {
		$service = $this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-1', 'withdrawalPossible' => false]]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', userId: 'pieter');

		$this->assertSame(expected: ConsentWithdrawal::NOT_WITHDRAWABLE, actual: $result['outcome']);
		$this->assertSame(expected: [], actual: $this->store->patches);
	}//end testAConsentThatCannotBeWithdrawnIsRefused()

	/**
	 * Withdrawing twice writes once.
	 *
	 * @return void
	 */
	public function testAWithdrawnConsentIsNotWrittenAgain(): void {
		$service = $this->withdrawal(consents: ['k1' => ['id' => 'k1', 'caseId' => 'case-1', 'withdrawn' => true, 'validTo' => '2026-10-09']]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', userId: 'pieter');

		$this->assertSame(expected: ConsentWithdrawal::WITHDRAWN, actual: $result['outcome']);
		$this->assertSame(expected: [], actual: $this->store->patches);
		$this->assertSame(expected: '2026-10-09', actual: $result['consent']['validTo']);
	}//end testAWithdrawnConsentIsNotWrittenAgain()
}//end class
