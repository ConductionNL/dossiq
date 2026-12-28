<?php

/**
 * Unit tests for the case's notice log.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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
 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-notice-is-stored-on-the-case-with-its-result-req-wrn-006
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\Notification\CaseNoticeLog;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[CoversClass(\OCA\Dossiq\Service\Notification\CaseNoticeLog::class)]
class CaseNoticeLogTest extends TestCase {

	/**
	 * A record keeps the result's fields, adds the optional ones only when present, and keeps the caller's extras.
	 *
	 * @return void
	 */
	public function testARecordCarriesTheResultAndOnlyThePresentOptionalFields(): void {
		$log = new CaseNoticeLog(writer: null, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$result = [
			'moment' => 'extension',
			'template' => 'extension',
			'channel' => 'email',
			'status' => 'sent',
			'channelsTried' => [],
			'attemptedAt' => '2026-11-24T09:00:00+00:00',
			'sentAt' => '2026-11-24T09:00:01+00:00',
		];

		self::assertSame(
			expected: [
				'by' => 'anna',
				'moment' => 'extension',
				'template' => 'extension',
				'channel' => 'email',
				'status' => 'sent',
				'channelsTried' => [],
				'attemptedAt' => '2026-11-24T09:00:00+00:00',
				'sentAt' => '2026-11-24T09:00:01+00:00',
			],
			actual: $log->record(result: $result, extras: ['by' => 'anna'])
		);
	}//end testARecordCarriesTheResultAndOnlyThePresentOptionalFields()

	/**
	 * An object service whose find() answers the given case (a Throwable is thrown).
	 *
	 * @param mixed $found       What find() answers.
	 * @param bool  $runsAsSystem Whether it has runAsSystem().
	 *
	 * @return object
	 */
	private function objectService(mixed $found, bool $runsAsSystem = true): object {
		if ($runsAsSystem === false) {
			return new class($found) {
				/**
				 * The find calls.
				 *
				 * @var array<int, array{0: string, 1: ObjectFindOptions}>
				 */
				public array $finds = [];

				/**
				 * Constructor.
				 *
				 * @param mixed $found The answer.
				 */
				public function __construct(private mixed $found) {
				}//end __construct()

				/**
				 * Find one.
				 *
				 * @param string            $id      The id.
				 * @param ObjectFindOptions $options The options.
				 *
				 * @return mixed
				 */
				public function find(string $id, ObjectFindOptions $options): mixed {
					$this->finds[] = [$id, $options];
					if ($this->found instanceof \Throwable) {
						throw $this->found;
					}
					return $this->found;
				}//end find()
			};
		}//end if

		return new class($found) {
			/**
			 * How often runAsSystem() wrapped a call.
			 *
			 * @var integer
			 */
			public int $system = 0;

			/**
			 * The find calls.
			 *
			 * @var array<int, array{0: string, 1: ObjectFindOptions}>
			 */
			public array $finds = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $found The answer.
			 */
			public function __construct(private mixed $found) {
			}//end __construct()

			/**
			 * Run as the system.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->system++;
				return $operation();
			}//end runAsSystem()

			/**
			 * Find one.
			 *
			 * @param string            $id      The id.
			 * @param ObjectFindOptions $options The options.
			 *
			 * @return mixed
			 */
			public function find(string $id, ObjectFindOptions $options): mixed {
				$this->finds[] = [$id, $options];
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}
				return $this->found;
			}//end find()
		};
	}//end objectService()

	/**
	 * The notice is appended to the case's stored list, read as the system, and written whole.
	 *
	 * @return void
	 */
	public function testANoticeIsAppendedToTheStoredList(): void {
		$store = $this->objectService(found: ['id' => 'case-1', 'outboundCommunications' => [['moment' => 'received']]]);
		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->expects($this->once())->method('write')->with(
			$store,
			'dossiq',
			'case',
			['id' => 'case-1'],
			['outboundCommunications' => [['moment' => 'received'], ['moment' => 'extension']]]
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		(new CaseNoticeLog(writer: $writer, logger: $logger))->append(location: [$store, 'dossiq', 'case', 'case-1'], record: ['moment' => 'extension']);

		self::assertSame(1, $store->system);
		self::assertSame('case-1', $store->finds[0][0]);
		self::assertSame('dossiq', $store->finds[0][1]->register);
		self::assertSame('case', $store->finds[0][1]->schema);
	}//end testANoticeIsAppendedToTheStoredList()

	/**
	 * A case without a list, with a malformed one, or not found starts a fresh list.
	 *
	 * @return void
	 */
	public function testAMissingOrMalformedListStartsFresh(): void {
		foreach ([['id' => 'case-1'], ['id' => 'case-1', 'outboundCommunications' => 'garbage'], new DoesNotExistException('gone')] as $found) {
			$store = $this->objectService(found: $found, runsAsSystem: false);
			$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
			$writer->expects($this->once())->method('write')->with(
				$store,
				'dossiq',
				'case',
				['id' => 'case-1'],
				['outboundCommunications' => [['moment' => 'extension']]]
			);

			(new CaseNoticeLog(writer: $writer, logger: $this->createMock(originalClassName: LoggerInterface::class)))
				->append(location: [$store, 'dossiq', 'case', 'case-1'], record: ['moment' => 'extension']);
		}
	}//end testAMissingOrMalformedListStartsFresh()

	/**
	 * A failing write is an error line naming the case, never an exception.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsLoggedNotThrown(): void {
		$store = $this->objectService(found: ['id' => 'case-1']);
		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->method('write')->willThrowException(new RuntimeException('locked'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq requester notice: case {case} could not record the notice',
			['case' => 'case-1', 'reason' => 'locked']
		);

		(new CaseNoticeLog(writer: $writer, logger: $logger))->append(location: [$store, 'dossiq', 'case', 'case-1'], record: ['moment' => 'extension']);
	}//end testAFailingWriteIsLoggedNotThrown()

	/**
	 * A failing read is logged the same way and nothing is written.
	 *
	 * @return void
	 */
	public function testAFailingReadWritesNothing(): void {
		$store = $this->objectService(found: new RuntimeException('db down'));
		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->expects($this->never())->method('write');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq requester notice: case {case} could not record the notice',
			['case' => 'case-1', 'reason' => 'db down']
		);

		(new CaseNoticeLog(writer: $writer, logger: $logger))->append(location: [$store, 'dossiq', 'case', 'case-1'], record: ['moment' => 'extension']);
	}//end testAFailingReadWritesNothing()

	/**
	 * Every optional field present on the result is carried, and extras win over the result.
	 *
	 * @return void
	 */
	public function testEveryPresentOptionalFieldIsCarried(): void {
		$log = new CaseNoticeLog(writer: null, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$result = [
			'moment' => 'decision',
			'template' => 't-1',
			'channel' => 'post',
			'status' => 'failed',
			'channelsTried' => ['email', 'post'],
			'attemptedAt' => '2026-12-07T10:00:00+00:00',
			'messageId' => 'm-1',
			'reasonCode' => 'no-address',
			'reason' => 'No postal address',
		];

		$record = $log->record(result: $result, extras: ['status' => 'override']);

		self::assertSame('override', $record['status']);
		self::assertSame('m-1', $record['messageId']);
		self::assertSame('no-address', $record['reasonCode']);
		self::assertSame('No postal address', $record['reason']);
		self::assertArrayNotHasKey('sentAt', $record);
	}//end testEveryPresentOptionalFieldIsCarried()
}//end class
