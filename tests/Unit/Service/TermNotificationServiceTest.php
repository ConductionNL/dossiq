<?php

/**
 * Unit tests for TermNotificationService.
 *
 * Asserts each template renders with the expected subject + body and
 * that the dispatcher attaches the recipient + instance metadata.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Term\TermNoticeSources;
use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Service\CaseNumberReader;
use OCA\Dossiq\Service\Term\TermNoticeSender;
use OCA\Dossiq\Tests\Support\MakesRealTermNoticeSender;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TermNotificationService::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermNoticeSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LetterDays::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetters::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\OutboundCaseMail::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\OutboundMailPolicy::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailTransportPolicy::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\SenderIdentity::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\IntakeAccount::class)]
#[UsesClass(\OCA\Dossiq\Service\TermService::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\CaseSplitStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\RequesterNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\CaseNoticeLog::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\PortalInboxChannel::class)]
#[UsesClass(\OCA\Dossiq\Exception\NoticeNotSentException::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseContactDirectory::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseMailOptOut::class)]
#[UsesClass(\OCA\Dossiq\Service\OptOutGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseNumberReader::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\EmailNoticeChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermStarts::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNotice::class)]
class TermNotificationServiceTest extends TestCase {
	use MakesRealTermNoticeSender;

	/**
	 * The service the test works with.
	 *
	 * @var TermNotificationService
	 */
	private TermNotificationService $service;

	protected function setUp(): void {
		$objects = new FakeTermijnStore();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key): string {
				return match ($key) {
					'register' => 'dossiq',
					'termijn_instance_schema' => 'deadlineInstance',
					default => '',
				};
			},
		);

		$objects->seed('deadlineInstance', [
			'id' => 'ti-1',
			'case' => 'Z/2026/300',
			'endDateCurrent' => '2026-07-27',
			'status' => 'lopend',
		]);

		$logger = $this->createMock(LoggerInterface::class);
		$this->service = new TermNotificationService(
			notices: new TermNoticeSources(
				termService: new TermService(settingsService: $settings, logger: $logger),
				sender: $this->sender(),
			),
			logger: $logger
		);
	}

	/**
	 * @return void
	 */
	public function testOntvangstbevestigingRendersZaakAndDeadline(): void {
		$payload = $this->service->sendTermijnNotification('ontvangstbevestiging', 'ti-1', 'burger-1@example.nl');
		self::assertSame('Ontvangstbevestiging zaak Z/2026/300', $payload['subject']);
		self::assertStringContainsString('27 juli 2026', $payload['body']);
		self::assertSame('burger-1@example.nl', $payload['recipient']);
		self::assertSame('ti-1', $payload['deadlineInstance']);
	}

	/**
	 * @return void
	 */
	public function testExtensionRendersNewDeadline(): void {
		$payload = $this->service->sendTermijnNotification(
			'extension',
			'ti-1',
			'burger-1@example.nl',
			['newEinddatum' => '2026-08-31']
		);
		self::assertStringContainsString('31 augustus 2026', $payload['body']);
	}

	/**
	 * @return void
	 */
	public function testIngebrekestellingReceiptRendersGraceEnd(): void {
		$payload = $this->service->sendTermijnNotification(
			'ingebrekestelling-receipt',
			'ti-1',
			'burger-1@example.nl',
			['graceEnd' => '2026-08-12']
		);
		self::assertStringContainsString('12 augustus 2026', $payload['body']);
		self::assertStringContainsString('AWB 4:17', $payload['body']);
	}

	/**
	 * @return void
	 */
	public function testDwangsomPaymentRendersEuroAmount(): void {
		$payload = $this->service->sendTermijnNotification(
			'dwangsom-payment',
			'ti-1',
			'burger-1@example.nl',
			['bedragCents' => 35700, 'betalingsreferentie' => 'ERP-XYZ-987']
		);
		self::assertStringContainsString('EUR 357,00', $payload['body']);
		self::assertStringContainsString('ERP-XYZ-987', $payload['body']);
	}

	/**
	 * @return void
	 */
	public function testUnknownTemplateThrows(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service->sendTermijnNotification('nope', 'ti-1', 'burger-1@example.nl');
	}

	/**
	 * A sender that answers a delivery record, so these tests stay about the wording.
	 *
	 * @return TermNoticeSender The sender.
	 */
	/**
	 * REQ-WRN-001: a notice no transport took is not sent, and says so. The
	 * not-sent delivery result rides on the exception every caller already
	 * treats as "nothing went out", with its reason code and sentence and
	 * without a message id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	public function testANoticeWithNoChannelIsNotSentAndCarriesItsResult(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$service = new TermNotificationService(
			notices: new TermNoticeSources(
				termService: $this->createMock(TermService::class),
				sender: $this->realTermNoticeSender(),
			),
			logger: $logger
		);

		try {
			$service->sendTermijnNotification('ontvangstbevestiging', 'ti-1', '', ['case' => 'case-1']);
			self::fail('a notice with nowhere to go must not come back as a payload');
		} catch (NoticeNotSentException $e) {
			$delivery = $e->getDelivery();
			self::assertSame('not-sent', $delivery['status']);
			self::assertSame('no-channel', $delivery['reasonCode']);
			self::assertNotSame('', $delivery['reason']);
			self::assertArrayNotHasKey('messageId', $delivery);
			self::assertArrayNotHasKey('sentAt', $delivery);
		}
	}//end testANoticeWithNoChannelIsNotSentAndCarriesItsResult()

	/**
	 * A letter handed the case UUID names the case by its number.
	 *
	 * The information request and the pause reminder pass the case UUID as
	 * `case`, so a requester read "zaak 7849aeec-..." for case 2026-0018
	 * (Zuiddrecht live round 3).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-letter-names-the-case-by-its-number
	 * @spec openspec/specs/quality-gates/spec.md#scenario-a-cases-number-is-read-for-a-letter
	 */
	public function testALetterHandedTheCaseUuidNamesTheCaseNumber(): void {
		$uuid = '7849aeec-d7da-474e-8211-6215e9c6230f';
		$service = $this->serviceReadingCases(cases: [$uuid => ['id' => $uuid, 'identifier' => '2026-0018']]);

		$payload = $service->sendTermijnNotification(
			'hersteltermijn-request',
			'ti-1',
			'burger-1@example.nl',
			['items' => ['Een bouwtekening'], 'pauseDeadline' => '2026-11-01', 'case' => $uuid]
		);

		self::assertSame(expected: 'Wij hebben nog iets nodig voor zaak 2026-0018', actual: $payload['subject']);
		self::assertStringContainsString(needle: 'zaak 2026-0018', haystack: $payload['body']);
		self::assertStringNotContainsString(needle: $uuid, haystack: $payload['body']);
	}//end testALetterHandedTheCaseUuidNamesTheCaseNumber()

	/**
	 * A reference that is already a number is used as written, and nothing is read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-letter-names-the-case-by-its-number
	 */
	public function testACaseNumberIsLeftAsWritten(): void {
		$service = $this->serviceReadingCases(cases: []);

		$payload = $service->sendTermijnNotification('ontvangstbevestiging', 'ti-1', 'burger-1@example.nl', ['case' => '2026-0117']);

		self::assertSame(expected: 'Ontvangstbevestiging zaak 2026-0117', actual: $payload['subject']);
	}//end testACaseNumberIsLeftAsWritten()

	/**
	 * A case that cannot be read keeps the reference the letter was handed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-letter-names-the-case-by-its-number
	 */
	public function testAnUnreadableCaseKeepsTheReference(): void {
		$uuid = '0b3c5a3e-1111-4222-8333-944455556666';
		$service = $this->serviceReadingCases(cases: []);

		$payload = $service->sendTermijnNotification('hersteltermijn-reminder', 'ti-1', 'burger-1@example.nl', ['case' => $uuid]);

		self::assertSame(expected: 'Herinnering over zaak ' . $uuid, actual: $payload['subject']);
	}//end testAnUnreadableCaseKeepsTheReference()

	/**
	 * The service with a real CaseNumberReader over an object service holding these cases.
	 *
	 * @param array<string, array<string, mixed>> $cases The case rows by UUID.
	 *
	 * @return TermNotificationService The service.
	 */
	private function serviceReadingCases(array $cases): TermNotificationService {
		$objects = new class($cases) {
			/**
			 * @param array<string, array<string, mixed>> $cases The case rows by UUID.
			 */
			public function __construct(private array $cases) {
			}

			/**
			 * @param string $id       The case UUID.
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options?->register;
				$schema = $options?->schema;
				if (isset($this->cases[$id]) === false) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('no case ' . $id);
				}

				return $this->cases[$id];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => '',
			}
		);

		$terms = $this->createMock(TermService::class);
		$terms->method('getTermijnInstance')->willReturn(['id' => 'ti-1', 'endDateCurrent' => '2026-11-01']);

		$logger = $this->createMock(LoggerInterface::class);

		return new TermNotificationService(
			notices: new TermNoticeSources(
				termService: $terms,
				sender: $this->sender(),
			),
			logger: $logger,
			caseNumbers: new CaseNumberReader(settings: $settings, logger: $logger),
		);
	}//end serviceReadingCases()

	private function sender(): TermNoticeSender {
		$sender = $this->createMock(TermNoticeSender::class);
		$sender->method('send')->willReturn(['notificationChannel' => 'email', 'sent' => true, 'duplicate' => false]);

		return $sender;
	}//end sender()
	/**
	 * Queueing: nothing without a job list, an unknown template refused, a case type that does
	 * not send it skipped, and otherwise one dispatch job with the whole payload.
	 *
	 * @return void
	 */
	public function testQueueingANotification(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$notices = new TermNoticeSources(termService: $this->createMock(TermService::class), sender: $this->sender());
		self::assertFalse(
			condition: (new TermNotificationService(notices: $notices, logger: $logger))->queueTermijnNotification('ontvangstbevestiging', 'ti-1', 'u')
		);

		$jobs = $this->createMock(\OCP\BackgroundJob\IJobList::class);
		$jobs->expects(self::once())->method('add')->with(
			\OCA\Dossiq\BackgroundJob\DeadlineNotificationDispatchJob::class,
			['type' => 'ontvangstbevestiging', 'termijnInstanceId' => 'ti-1', 'recipientUserId' => 'u', 'context' => ['a' => 1]]
		);
		$service = new TermNotificationService(notices: $notices, logger: $logger, jobList: $jobs);

		self::assertFalse($service->queueTermijnNotification('ontvangstbevestiging', 'ti-1', 'u', [], ['handling' => ['automaticMessages' => []]]));
		self::assertTrue($service->queueTermijnNotification('ontvangstbevestiging', 'ti-1', 'u', ['a' => 1]));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown template: nope');
		$service->queueTermijnNotification('nope', 'ti-1', 'u');
	}
}
