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
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consent;

use DateTimeImmutable;
use OCA\Dossiq\Service\Consent\ConsentWithdrawal;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A withdrawal ends the consent today, only on its own case, and only when it may.
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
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
			public function __construct(private array $consents) {
			}

			/**
			 * Find a consent, or throw as OpenRegister does.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): array {
				if ($id === 'refused') {
					throw new RuntimeException('Access denied');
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

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => (['register' => 'dossiq', 'consent_schema' => 'toestemming'][$key] ?? $default)
		);

		return new ConsentWithdrawal(settingsService: $settings);
	}//end withdrawal()

	/**
	 * A valid consent without an end ends today and is withdrawn.
	 *
	 * @return void
	 */
	public function testAConsentWithoutAnEndIsWithdrawnToday(): void {
		$service = $this->withdrawal(['k1' => ['id' => 'k1', 'caseId' => 'case-1', 'recipientParties' => ['GGD']]]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1', today: new DateTimeImmutable('2026-11-29'));

		$this->assertSame(ConsentWithdrawal::WITHDRAWN, $result['outcome']);
		$this->assertSame([['k1', ['withdrawn' => true, 'validTo' => '2026-11-29']]], $this->store->patches);
		$this->assertTrue($result['consent']['withdrawn']);
	}//end testAConsentWithoutAnEndIsWithdrawnToday()

	/**
	 * An end date later than today moves to today; an earlier one stays.
	 *
	 * @return void
	 */
	public function testTheEndMovesToTodayOnlyWhenItRanLater(): void {
		$service = $this->withdrawal([]);

		$this->assertSame(
			['withdrawn' => true, 'validTo' => '2026-11-29'],
			$service->changesFor(consent: ['validTo' => '2027-04-06'], today: '2026-11-29')
		);
		$this->assertSame(
			['withdrawn' => true],
			$service->changesFor(consent: ['validTo' => '2026-10-01'], today: '2026-11-29')
		);
	}//end testTheEndMovesToTodayOnlyWhenItRanLater()

	/**
	 * A consent of another case answers as not found and nothing is written.
	 *
	 * @return void
	 */
	public function testAConsentOfAnotherCaseIsNotFound(): void {
		$service = $this->withdrawal(['k1' => ['id' => 'k1', 'caseId' => 'case-2']]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1');

		$this->assertSame(ConsentWithdrawal::NOT_FOUND, $result['outcome']);
		$this->assertNull($result['consent']);
		$this->assertSame([], $this->store->patches);
	}//end testAConsentOfAnotherCaseIsNotFound()

	/**
	 * A consent that does not exist, or that the user may not read, is not found.
	 *
	 * @return void
	 */
	public function testAMissingOrRefusedConsentIsNotFound(): void {
		$service = $this->withdrawal([]);

		$this->assertSame(ConsentWithdrawal::NOT_FOUND, $service->withdraw(caseId: 'case-1', consentId: 'nope')['outcome']);
		$this->assertSame(ConsentWithdrawal::NOT_FOUND, $service->withdraw(caseId: 'case-1', consentId: 'refused')['outcome']);
		$this->assertSame(ConsentWithdrawal::NOT_FOUND, $service->withdraw(caseId: '', consentId: 'k1')['outcome']);
	}//end testAMissingOrRefusedConsentIsNotFound()

	/**
	 * A consent that says it cannot be withdrawn is refused and left as it is.
	 *
	 * @return void
	 */
	public function testAConsentThatCannotBeWithdrawnIsRefused(): void {
		$service = $this->withdrawal(['k1' => ['id' => 'k1', 'caseId' => 'case-1', 'withdrawalPossible' => false]]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1');

		$this->assertSame(ConsentWithdrawal::NOT_WITHDRAWABLE, $result['outcome']);
		$this->assertSame([], $this->store->patches);
	}//end testAConsentThatCannotBeWithdrawnIsRefused()

	/**
	 * Withdrawing twice writes once.
	 *
	 * @return void
	 */
	public function testAWithdrawnConsentIsNotWrittenAgain(): void {
		$service = $this->withdrawal(['k1' => ['id' => 'k1', 'caseId' => 'case-1', 'withdrawn' => true, 'validTo' => '2026-10-09']]);

		$result = $service->withdraw(caseId: 'case-1', consentId: 'k1');

		$this->assertSame(ConsentWithdrawal::WITHDRAWN, $result['outcome']);
		$this->assertSame([], $this->store->patches);
		$this->assertSame('2026-10-09', $result['consent']['validTo']);
	}//end testAWithdrawnConsentIsNotWrittenAgain()
}//end class
