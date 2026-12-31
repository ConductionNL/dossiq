<?php

/**
 * The redaction hand-off to filinq: detect, mark checked, anonymise.
 *
 * WHAT THIS GUARDS. The hand-off used to detect and then anonymise with no
 * review mark in between, and filinq refuses every run nobody checked, so no
 * copy was ever written. These cases run the client against a filinq that
 * applies filinq's own review gate (tests/Support/FakeFilinq.php), so the
 * control (no mark, refused) and the case (mark, copy) differ only in the call
 * this client must make.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\FilinqRedactionClient;
use OCA\Dossiq\Tests\Support\FakeFilinq;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\FilinqRedactionClient::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class FilinqRedactionClientTest extends TestCase {

	/**
	 * The entity list the cases redact.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ENTITIES = [
		['type' => 'PERSON', 'value' => 'Sanne de Vries', 'source' => 'filinq'],
		['type' => 'PHONE', 'value' => '06 1234 5678', 'source' => 'filinq'],
	];

	/**
	 * The filinq the client talks to.
	 *
	 * @var FakeFilinq
	 */
	private FakeFilinq $filinq;

	/**
	 * A fresh filinq per case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->filinq = new FakeFilinq();
		$this->filinq->entities = self::ENTITIES;
	}//end setUp()

	/**
	 * The client over the given container, or over the fake filinq.
	 *
	 * @param ContainerInterface|null $container The container.
	 *
	 * @return FilinqRedactionClient
	 */
	private function client(?ContainerInterface $container = null): FilinqRedactionClient {
		return new FilinqRedactionClient(container: ($container ?? $this->filinq->container()), logger: new NullLogger());
	}//end client()

	/**
	 * Detection answers filinq's entities.
	 *
	 * @return void
	 */
	public function testDetectAnswersFilinqsEntities(): void {
		self::assertSame(self::ENTITIES, $this->client()->detect(fileId: 42));
	}//end testDetectAnswersFilinqsEntities()

	/**
	 * CONTROL: without a review mark filinq refuses, and that is the outcome `not_checked`.
	 *
	 * @return void
	 */
	public function testWithoutAMarkFilinqRefusesAndNothingIsWritten(): void {
		$outcome = $this->client()->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: false);

		self::assertSame('not_checked', $outcome['status']);
		self::assertSame('never_checked', $outcome['notChecked']);
		self::assertNull($outcome['anonymizedFileId']);
		self::assertSame([], $this->filinq->anonymised);
	}//end testWithoutAMarkFilinqRefusesAndNothingIsWritten()

	/**
	 * With the officer's mark on the same list, filinq writes the copy.
	 *
	 * @return void
	 */
	public function testAMarkOnTheSameListLetsFilinqWriteTheCopy(): void {
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen');

		$outcome = $client->anonymize(fileId: 42, entities: array_reverse(self::ENTITIES), userId: 'pjansen', wooCase: false);

		self::assertSame('redacted', $outcome['status']);
		self::assertSame(9001, $outcome['anonymizedFileId']);
		self::assertSame('regex', $outcome['detectionBackend']);
		self::assertSame('pjansen', $this->filinq->marks->marks[0]['checkedBy']);
		self::assertCount(1, $this->filinq->anonymised);
	}//end testAMarkOnTheSameListLetsFilinqWriteTheCopy()

	/**
	 * The client passes the acting user and the Woo flag through filinq's
	 * options, and filinq's four-eyes refusal is the outcome `same_person`
	 * (redaction-four-eyes-setting REQ-RWB-09).
	 *
	 * @return void
	 */
	public function testTheOfficerWhoCheckedIsRefusedOnAWooRunAndAColleagueIsNot(): void {
		$this->filinq->fourEyes  = true;
		$this->filinq->checkedBy = 'pjansen';
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen');

		$refused = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: true);

		self::assertSame('same_person', $refused['status']);
		self::assertSame('same_person', $refused['notChecked']);
		self::assertNull($refused['anonymizedFileId']);
		self::assertSame([], $this->filinq->anonymised);

		$written = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'dbakker', wooCase: true);

		self::assertSame('redacted', $written['status']);
		self::assertSame([['fileId' => 42, 'entities' => self::ENTITIES, 'userId' => 'dbakker', 'wooCase' => true]], $this->filinq->anonymised);
	}//end testTheOfficerWhoCheckedIsRefusedOnAWooRunAndAColleagueIsNot()

	/**
	 * Outside a Woo run the same officer may make the copy.
	 *
	 * @return void
	 */
	public function testOutsideAWooRunTheSameOfficerMayMakeTheCopy(): void {
		$this->filinq->fourEyes  = true;
		$this->filinq->checkedBy = 'pjansen';
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen');

		$outcome = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: false);

		self::assertSame('redacted', $outcome['status']);
		self::assertFalse($this->filinq->anonymised[0]['wooCase']);
	}//end testOutsideAWooRunTheSameOfficerMayMakeTheCopy()

	/**
	 * A mark on a different list does not cover this one.
	 *
	 * @return void
	 */
	public function testAMarkOnAnotherListDoesNotCoverThisOne(): void {
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: [self::ENTITIES[0]], checkedBy: 'pjansen');

		$outcome = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: false);

		self::assertSame('not_checked', $outcome['status']);
		self::assertSame('checked_an_older_run', $outcome['notChecked']);
	}//end testAMarkOnAnotherListDoesNotCoverThisOne()

	/**
	 * A check names a person.
	 *
	 * @return void
	 */
	public function testAMarkWithoutAPersonIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('checked_by_missing');

		$this->client()->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: ' ');
	}//end testAMarkWithoutAPersonIsRefused()

	/**
	 * A run with no live detector is its own outcome, with filinq's reason (dossiq#3191).
	 *
	 * @return void
	 */
	public function testNoLiveDetectorIsReportedWithFilinqsReason(): void {
		$this->filinq->detectorLive = false;
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen');

		$outcome = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: false);

		self::assertSame('detection_unavailable', $outcome['status']);
		self::assertSame('detection_disabled', $outcome['detectionUnavailable']);
		self::assertNull($outcome['detectionBackend']);
		self::assertSame([], $this->filinq->anonymised);
	}//end testNoLiveDetectorIsReportedWithFilinqsReason()

	/**
	 * An empty list redacts nothing, so it is not called redacted.
	 *
	 * @return void
	 */
	public function testAnEmptyListIsNotCalledRedacted(): void {
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: [], checkedBy: 'pjansen');

		$outcome = $client->anonymize(fileId: 42, entities: [], userId: 'pjansen', wooCase: false);
		self::assertSame(expected: 'no_entities_detected', actual: $outcome['status']);
	}//end testAnEmptyListIsNotCalledRedacted()

	/**
	 * A run that names no output file is not called redacted.
	 *
	 * @return void
	 */
	public function testARunWithoutAnOutputFileIsNotCalledRedacted(): void {
		$this->filinq->outputFileId = null;
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen');

		$outcome = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: false);
		self::assertSame(expected: 'no_output_produced', actual: $outcome['status']);
	}//end testARunWithoutAnOutputFileIsNotCalledRedacted()

	/**
	 * Without filinq every call says so.
	 *
	 * @return void
	 */
	public function testWithoutFilinqEveryCallRefuses(): void {
		$empty = (new FakeFilinq())->container();
		$none = $this->createMock(ContainerInterface::class);
		$none->method('get')->willReturnCallback(static fn (string $id): mixed => $empty->get($id . '\Missing'));
		$client = $this->client(container: $none);

		foreach ([
			static fn () => $client->detect(fileId: 42),
			static fn () => $client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen'),
			static fn () => $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'pjansen', wooCase: false),
		] as $call) {
			try {
				$call();
				self::fail('A call without filinq must refuse.');
			} catch (RuntimeException $e) {
				self::assertStringStartsWith('filinq_unavailable', $e->getMessage());
			}
		}
	}//end testWithoutFilinqEveryCallRefuses()

	/**
	 * A filinq from before AnonymizeOptions gets the format and the acting user
	 * positionally; it knows no Woo flag, so the copy is written for that user.
	 *
	 * @return void
	 */
	public function testAFilinqWithoutAnonymizeOptionsGetsTheUserPositionally(): void {
		$client = $this->client();
		$client->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'pjansen');

		try {
			\OCA\Dossiq\Tests\Support\FunctionShadow::override(
				'class_exists',
				static fn (string $class, bool $autoload = true): bool => (ltrim($class, '\\') === 'OCA\\Filinq\\Service\\AnonymizeOptions' ? false : \class_exists($class, $autoload))
			);
			$outcome = $client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'dbakker', wooCase: true);
		} finally {
			\OCA\Dossiq\Tests\Support\FunctionShadow::reset();
		}

		self::assertSame('redacted', $outcome['status']);
		self::assertSame([['fileId' => 42, 'entities' => self::ENTITIES, 'userId' => 'dbakker', 'wooCase' => false]], $this->filinq->anonymised);
	}//end testAFilinqWithoutAnonymizeOptionsGetsTheUserPositionally()
}//end class
