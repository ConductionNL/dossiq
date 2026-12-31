<?php

/**
 * ContactMomentService activity, link and failure-path tests
 *
 * Covers what ContactMomentServiceTest leaves untested: a failed save,
 * the call duration, refused input, an unavailable or unconfigured
 * register, recording an activity on the case, linking an unidentified
 * contactmoment to a burger, and a failing burger history search.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ContactMomentService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for ContactMomentService activity, link and failure paths.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ContactMomentService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CastArray::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ContactMomentActivityTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * Settings service, mocked.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * Logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Configuration values.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => 'dossiq', 'contactmoment_schema' => 'contactmoment', 'case_schema' => 'case'];

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the service over an object service (or none).
	 *
	 * @param object|null $objectService The stub, null for no OpenRegister.
	 *
	 * @return ContactMomentService The service.
	 */
	private function service(?object $objectService): ContactMomentService {
		$this->settings->method('getObjectService')->willReturn($objectService);

		return new ContactMomentService(
			settingsService: $this->settings,
			userSession: $this->createMock(IUserSession::class),
			logger: $this->logger,
			dates: $this->caseDates(),
		);
	}//end service()

	/**
	 * A stub object service that saves, finds a case, patches and searches.
	 *
	 * @param array<string, mixed> $case       The stored case find answers.
	 * @param bool                 $fail       Whether every call throws.
	 * @param array<int, mixed>    $searchRows What a search answers.
	 *
	 * @return object The stub.
	 */
	private function store(array $case = [], bool $fail = false, array $searchRows = []): object {
		return new class($case, $fail, $searchRows) {
			/**
			 * The last saved record.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $saved = null;

			/**
			 * Every patch, as [id, data, schema].
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>, 2: string}>
			 */
			public array $patches = [];

			/**
			 * The filters and scope of the last search.
			 *
			 * @var array<int, mixed>|null
			 */
			public ?array $search = null;

			/**
			 * Construct the stub.
			 *
			 * @param array<string, mixed> $case       The stored case.
			 * @param bool                 $fail       Whether calls throw.
			 * @param array<int, mixed>    $searchRows Search rows.
			 */
			public function __construct(private array $case, private bool $fail, private array $searchRows) {
			}//end __construct()

			/**
			 * Store a record.
			 *
			 * @param array<string, mixed> $object  The record.
			 * @param mixed                $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null): array {
				if ($this->fail === true) {
					throw new RuntimeException('database gone');
				}

				$this->saved = $object;
				return ['id' => 'cm-1'] + $object;
			}//end saveObject()

			/**
			 * Find the case.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The target.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): array {
				if ($this->fail === true) {
					throw new RuntimeException('database gone');
				}

				return $this->case;
			}//end find()

			/**
			 * Record a patch.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				if ($this->fail === true) {
					throw new RuntimeException('database gone');
				}

				$this->patches[] = [$patch->objectId, $patch->data, (string)$patch->target->schema];
				return ['id' => $patch->objectId] + $patch->data;
			}//end patchObject()

			/**
			 * Search by slug.
			 *
			 * @param string               $register Register.
			 * @param string               $schema   Schema.
			 * @param array<string, mixed> $filters  Filters.
			 * @param mixed                ...$scope Scope flags.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], mixed ...$scope): array {
				if ($this->fail === true) {
					throw new RuntimeException('search gone');
				}

				$this->search = [$filters, $scope];
				return $this->searchRows;
			}//end searchObjectsBySlug()
		};
	}//end store()

	/**
	 * A valid contactmoment as the werkplek sends it.
	 *
	 * @param array<string, mixed> $extra Fields to add or override.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function contact(array $extra = []): array {
		return $extra + ['notificationChannel' => 'phone', 'kccEmployeeId' => 'jdevries'];
	}//end contact()

	/**
	 * A failed save is logged and surfaces as one plain error.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsOneError(): void {
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('database gone'));
		$this->expectExceptionMessage('Could not create contactmoment');

		$this->service(objectService: $this->store(fail: true))->createContactMoment($this->contact());
	}//end testAFailedSaveIsOneError()

	/**
	 * Start and end times give the call duration in seconds; the case falls away when empty.
	 *
	 * @return void
	 */
	public function testTheDurationIsStoredInSeconds(): void {
		$store = $this->store();
		$this->service(objectService: $store)->createContactMoment(
			$this->contact(extra: ['startTime' => '2026-12-07T10:00:00Z', 'endTime' => '2026-12-07T10:04:30Z'])
		);

		self::assertSame(270, $store->saved['durationSeconds']);
		self::assertArrayNotHasKey('case', $store->saved);
	}//end testTheDurationIsStoredInSeconds()

	/**
	 * A transcript on a call is stored with the contact moment, and an absent one is stored empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-klantcontact-integratie/spec.md#requirement-omnichannel-intake-from-email-web-forms-chat-social-media
	 */
	public function testATranscriptIsStoredWithTheContactMoment(): void {
		$store = $this->store();
		$this->service(objectService: $store)->createContactMoment(
			$this->contact(extra: ['transcript' => 'Goedemorgen, ik bel over mijn paspoort.'])
		);
		self::assertSame('Goedemorgen, ik bel over mijn paspoort.', $store->saved['transcript']);
	}//end testATranscriptIsStoredWithTheContactMoment()

	/**
	 * A call without a transcript is stored with an empty one, not without the field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-klantcontact-integratie/spec.md#requirement-omnichannel-intake-from-email-web-forms-chat-social-media
	 */
	public function testACallWithoutATranscriptStoresAnEmptyOne(): void {
		$store = $this->store();
		$this->service(objectService: $store)->createContactMoment($this->contact());
		self::assertSame('', $store->saved['transcript']);
	}//end testACallWithoutATranscriptStoresAnEmptyOne()

	/**
	 * A contact moment the system sends carries automatic: true; one a person records does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contact-log-skips-automatic/spec.md
	 */
	public function testTheSystemMaySetTheAutomaticFlag(): void {
		$store = $this->store();
		$this->service(objectService: $store)->createContactMoment($this->contact(extra: ['automatic' => true]));
		self::assertTrue($store->saved['automatic']);
	}//end testTheSystemMaySetTheAutomaticFlag()

	/**
	 * A contact moment a person records, or a non-true value, leaves the flag absent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contact-log-skips-automatic/spec.md
	 */
	public function testAPersonsContactIsNotFlagged(): void {
		$store = $this->store();
		$this->service(objectService: $store)->createContactMoment($this->contact(extra: ['automatic' => 'yes']));
		self::assertArrayNotHasKey('automatic', $store->saved);
	}//end testAPersonsContactIsNotFlagged()

	/**
	 * Data: start/end pairs that give no duration.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function noDuration(): array {
		return [
			'end before start' => ['2026-12-07T10:05:00Z', '2026-12-07T10:00:00Z'],
			'unreadable start' => ['not a time', '2026-12-07T10:00:00Z'],
			'unreadable end' => ['2026-12-07T10:00:00Z', 'not a time'],
		];
	}//end noDuration()

	/**
	 * An impossible or unreadable time range stores no duration.
	 *
	 * @param string $start The start time.
	 * @param string $end   The end time.
	 *
	 * @return void
	 */
	#[DataProvider('noDuration')]
	public function testNoDurationForAnImpossibleRange(string $start, string $end): void {
		$store = $this->store();
		$this->service(objectService: $store)->createContactMoment($this->contact(extra: ['startTime' => $start, 'endTime' => $end]));

		self::assertArrayNotHasKey('durationSeconds', $store->saved);
	}//end testNoDurationForAnImpossibleRange()

	/**
	 * Data: input that is refused, and why.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedInput(): array {
		return [
			'unknown channel' => [['notificationChannel' => 'telegram', 'kccEmployeeId' => 'x'], 'Invalid kanaal'],
			'unknown nature' => [['notificationChannel' => 'phone', 'kccEmployeeId' => 'x', 'nature' => 'gossip'], 'Invalid aard'],
			'no employee and nobody signed in' => [['notificationChannel' => 'phone'], 'kccMedewerkerId is required'],
		];
	}//end refusedInput()

	/**
	 * Refused input is never saved.
	 *
	 * @param array<string, mixed> $data    The input.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedInput')]
	public function testRefusedInputIsNotSaved(array $data, string $message): void {
		$store = $this->store();
		try {
			$this->service(objectService: $store)->createContactMoment($data);
			self::fail('The input must be refused');
		} catch (RuntimeException $e) {
			self::assertSame($message, $e->getMessage());
		}

		self::assertNull($store->saved);
	}//end testRefusedInputIsNotSaved()

	/**
	 * Without OpenRegister, or without the schema, the create says which.
	 *
	 * @return void
	 */
	public function testCreateNamesAMissingRegister(): void {
		try {
			$this->service(objectService: null)->createContactMoment($this->contact());
			self::fail('No OpenRegister must be refused');
		} catch (RuntimeException $e) {
			self::assertSame('OpenRegister is not available', $e->getMessage());
		}
	}//end testCreateNamesAMissingRegister()

	/**
	 * Without the contactmoment schema the create says so.
	 *
	 * @return void
	 */
	public function testCreateNamesAMissingSchema(): void {
		$this->config['contactmoment_schema'] = '';
		$this->expectExceptionMessage('KCC schema is not configured');
		$this->service(objectService: $this->store())->createContactMoment($this->contact());
	}//end testCreateNamesAMissingSchema()

	/**
	 * Recording an activity appends a timestamped entry to the case's list with a patch.
	 *
	 * @return void
	 */
	public function testRecordActivityAppendsToTheCase(): void {
		$earlier = ['type' => 'call', 'summary' => 'eerder'];
		$store = $this->store(case: ['id' => 'case-1', 'title' => 'Bouw', 'activity' => ['k' => $earlier]]);

		self::assertTrue($this->service(objectService: $store)->recordActivity('case-1', 'cm-1', 'contactmoment', 'Jan', 'Belde over status'));

		self::assertCount(1, $store->patches);
		[$id, $data, $schema] = $store->patches[0];
		self::assertSame('case-1', $id);
		self::assertSame('case', $schema);
		self::assertSame(['activity'], array_keys($data), 'a patch of the activity only, never the whole case');
		self::assertIsString(actual: $data['activity'], message: '#3453: the schema declares case.activity a JSON string');
		$activity = json_decode($data['activity'], true);
		self::assertSame(expected: $earlier, actual: $activity[0]);
		$entry = $activity[1];
		self::assertSame(['contactmoment', 'cm-1', 'Jan', 'Belde over status'], [$entry['type'], $entry['interactionId'], $entry['employee'], $entry['summary']]);
		self::assertNotEmpty($entry['timestamp']);
	}//end testRecordActivityAppendsToTheCase()

	/**
	 * #3453: an activity list stored as the JSON string the schema declares is
	 * read as a list and appended to, not wrapped as one string entry.
	 *
	 * @return void
	 */
	public function testRecordActivityAppendsToAStoredJsonString(): void {
		$earlier = ['type' => 'reassigned', 'summary' => 'eerder'];
		$store = $this->store(case: ['id' => 'case-1', 'activity' => json_encode([$earlier])]);

		self::assertTrue(condition: $this->service(objectService: $store)->recordActivity('case-1', 'cm-1', 'contactmoment', 'Jan', 'Belde'));

		$activity = json_decode($store->patches[0][1]['activity'], true);
		self::assertCount(expectedCount: 2, haystack: $activity);
		self::assertSame(expected: $earlier, actual: $activity[0]);
		self::assertSame(expected: 'cm-1', actual: $activity[1]['interactionId']);
	}//end testRecordActivityAppendsToAStoredJsonString()

	/**
	 * No case: false, nothing written.
	 *
	 * @return void
	 */
	public function testRecordActivityRefusalsWriteNothing(): void {
		$store = $this->store(case: ['id' => 'case-1']);
		self::assertFalse($this->service(objectService: $store)->recordActivity('', 'cm-1', 't', 'e', 's'));
		self::assertSame([], $store->patches);
	}//end testRecordActivityRefusalsWriteNothing()

	/**
	 * Without OpenRegister the activity is not recorded.
	 *
	 * @return void
	 */
	public function testRecordActivityWithoutOpenRegister(): void {
		self::assertFalse($this->service(objectService: null)->recordActivity('case-1', 'cm-1', 't', 'e', 's'));
	}//end testRecordActivityWithoutOpenRegister()

	/**
	 * Without a case schema the activity is not recorded.
	 *
	 * @return void
	 */
	public function testRecordActivityWithoutCaseSchema(): void {
		$this->config['case_schema'] = '';
		$store = $this->store(case: ['id' => 'case-1']);

		self::assertFalse($this->service(objectService: $store)->recordActivity('case-1', 'cm-1', 't', 'e', 's'));
		self::assertSame([], $store->patches);
	}//end testRecordActivityWithoutCaseSchema()

	/**
	 * A failing read is logged and answers false.
	 *
	 * @return void
	 */
	public function testRecordActivityFailureIsLogged(): void {
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('failed to record case activity'));

		self::assertFalse($this->service(objectService: $this->store(fail: true))->recordActivity('case-1', 'cm-1', 't', 'e', 's'));
	}//end testRecordActivityFailureIsLogged()

	/**
	 * Linking sets the burger, the method and a score rounded to two places.
	 *
	 * @return void
	 */
	public function testLinkSetsTheBurger(): void {
		$store = $this->store();
		$result = $this->service(objectService: $store)->linkUnlinkedContactmoment('cm-1', 'burger-9', 'bsn', 0.876);

		$changes = ['geidentificeerdeBurgerId' => 'burger-9', 'identificationMethod' => 'bsn', 'identificationScore' => 0.88];
		self::assertSame([['cm-1', $changes, 'contactmoment']], $store->patches);
		self::assertSame(['id' => 'cm-1'] + $changes, $result);
	}//end testLinkSetsTheBurger()

	/**
	 * A failed link is logged and surfaces as one plain error.
	 *
	 * @return void
	 */
	public function testAFailedLinkIsOneError(): void {
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('failed to link contactmoment'));
		$this->expectExceptionMessage('Could not link contactmoment');

		$this->service(objectService: $this->store(fail: true))->linkUnlinkedContactmoment('cm-1', 'b', 'bsn', 1.0);
	}//end testAFailedLinkIsOneError()

	/**
	 * The burger history searches past the read rules, newest first; a failing search is empty.
	 *
	 * @return void
	 */
	public function testBurgerHistory(): void {
		$store = $this->store(searchRows: [
			['id' => 'old', 'startTime' => '2026-01-01T09:00:00Z'],
			['id' => 'new', 'startTime' => '2026-12-01T09:00:00Z'],
		]);
		$rows = $this->service(objectService: $store)->listForBurger('burger-9', 0);

		self::assertSame(['new', 'old'], array_column($rows, 'id'));
		self::assertSame(['geidentificeerdeBurgerId' => 'burger-9', '_limit' => 1], $store->search[0]);
		self::assertSame(['_rbac' => false], $store->search[1]);
	}//end testBurgerHistory()

	/**
	 * A failing history search is logged and empty; an unconfigured schema is empty without searching.
	 *
	 * @return void
	 */
	public function testBurgerHistoryFailures(): void {
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('search gone'));
		self::assertSame([], $this->service(objectService: $this->store(fail: true))->listForBurger('burger-9'));
	}//end testBurgerHistoryFailures()

	/**
	 * An unconfigured schema answers an empty history without searching.
	 *
	 * @return void
	 */
	public function testBurgerHistoryWithoutSchema(): void {
		$this->config['contactmoment_schema'] = '';
		$store = $this->store(searchRows: [['id' => 'x']]);

		self::assertSame([], $this->service(objectService: $store)->listForBurger('burger-9'));
		self::assertNull($store->search);
	}//end testBurgerHistoryWithoutSchema()
}//end class
