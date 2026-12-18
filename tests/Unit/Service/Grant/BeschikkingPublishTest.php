<?php

/**
 * GrantDecisionService::publish() Unit Tests.
 *
 * Pins who may be published: only a signed beschikking, which is granted
 * with its publication day and bezwaartermijn; an unknown one, one whose
 * lookup fails, an unsigned one and a failed save are each refused.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Grant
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

namespace OCA\Dossiq\Tests\Unit\Service\Grant;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Grant\DecisionStatusMoves;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
use OCA\Dossiq\Service\Grant\GrantService;
use OCA\Dossiq\Tests\Unit\Service\FakeStoredObject;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for GrantDecisionService::publish().
 */
class BeschikkingPublishTest extends TestCase {
	/**
	 * Stored beschikkingen by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $store = [];

	/**
	 * Saved changes, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * The service over an in-memory store.
	 *
	 * @param string $fail '' for none, 'find' or 'save' to make that call throw.
	 *
	 * @return GrantDecisionService
	 */
	private function service(string $fail = ''): GrantDecisionService {
		$test = $this;
		$objects = new class ($test, $fail) {
			/**
			 * Constructor.
			 *
			 * @param BeschikkingPublishTest $test Where rows live.
			 * @param string                 $fail Which call throws.
			 */
			public function __construct(private BeschikkingPublishTest $test, private string $fail) {
			}//end __construct()

			/**
			 * @param int|string      $id       The id.
			 * @param array|null      $_extend  Unused.
			 * @param bool            $files    Unused.
			 * @param string|int|null $register Unused.
			 * @param string|int|null $schema   Unused.
			 *
			 * @return FakeStoredObject The row.
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): FakeStoredObject {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($this->fail === 'find') {
					throw new RuntimeException('store down');
				}

				if (isset($this->test->store[(string)$id]) === false) {
					throw new DoesNotExistException('missing');
				}

				return new FakeStoredObject($this->test->store[(string)$id]);
			}//end find()

			/**
			 * @param array<string, mixed> $object   The changes.
			 * @param array|null           $extend   Unused.
			 * @param string|int|null      $register Unused.
			 * @param string|int|null      $schema   Unused.
			 * @param string|null          $uuid     The id.
			 *
			 * @return FakeStoredObject The saved row.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): FakeStoredObject {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if ($this->fail === 'save') {
					throw new RuntimeException('disk full');
				}

				$this->test->saved[] = $object;
				$merged = array_merge(($this->test->store[(string)$uuid] ?? []), $object, ['id' => $uuid]);
				$this->test->store[(string)$uuid] = $merged;
				return new FakeStoredObject($merged);
			}//end saveObject()
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'subsidie_beschikking_schema' => 'beschikking',
				default => $default,
			}
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new GrantDecisionService(
			settingsService: $settings,
			subsidyService: new GrantService(settingsService: $settings, logger: $logger),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $logger,
			moves: new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make())
		);
	}//end service()

	/**
	 * The refusal a publish answers, or 'published'.
	 *
	 * @param GrantDecisionService $service The service.
	 * @param string             $id      The beschikking.
	 *
	 * @return string The refusal.
	 */
	private static function outcome(GrantDecisionService $service, string $id): string {
		try {
			$service->publish($id);
			return 'published';
		} catch (OCSBadRequestException $e) {
			return $e->getMessage();
		}
	}//end outcome()

	/**
	 * A signed beschikking is granted with its publication day and bezwaartermijn.
	 *
	 * @return void
	 */
	public function testASignedBeschikkingIsPublished(): void {
		$this->store['b-1'] = ['id' => 'b-1', 'status' => 'draft', 'signedBy' => 'wethouder'];

		$result = $this->service()->publish('b-1');

		self::assertSame('granted', $result['status']);
		self::assertSame('granted', $this->saved[0]['status']);
		self::assertSame('wethouder', $this->saved[0]['signedBy']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $this->saved[0]['publicationDate']);
		self::assertGreaterThan($this->saved[0]['publicationDate'], $this->saved[0]['objectionPeriodEnd']);
		self::assertSame('granted', $this->saved[0]['currentStatus']);
		self::assertArrayHasKey('sentAt', $this->saved[0]);
	}//end testASignedBeschikkingIsPublished()

	/**
	 * A grant signed on the lifecycle is granted there; a granted or withdrawn one is not granted again.
	 *
	 * @return void
	 */
	public function testGrantingIsTheLifecycleSentMove(): void {
		$this->store['b-4'] = ['id' => 'b-4', 'status' => 'draft', 'currentStatus' => 'signed', 'signedBy' => 'wethouder'];
		$this->store['b-5'] = ['id' => 'b-5', 'status' => 'granted', 'currentStatus' => 'granted', 'signedBy' => 'wethouder'];
		$this->store['b-6'] = ['id' => 'b-6', 'status' => 'withdrawn', 'currentStatus' => 'withdrawn', 'signedBy' => 'wethouder'];

		self::assertSame(
			['published', 'A decision cannot move from sent to sent.', 'A decision cannot move from archived to sent.'],
			[
				self::outcome($this->service(), 'b-4'),
				self::outcome($this->service(), 'b-5'),
				self::outcome($this->service(), 'b-6'),
			]
		);
		self::assertCount(1, $this->saved);
		self::assertSame('granted', $this->saved[0]['currentStatus']);
		self::assertSame('granted', $this->saved[0]['status']);
	}//end testGrantingIsTheLifecycleSentMove()

	/**
	 * Unknown, unreadable, unsigned and unsaved publishes are each refused.
	 *
	 * @return void
	 */
	public function testEveryOtherPublishIsRefused(): void {
		$this->store['b-2'] = ['id' => 'b-2', 'status' => 'draft', 'signedBy' => ''];
		$this->store['b-3'] = ['id' => 'b-3', 'status' => 'draft', 'signedBy' => 'wethouder'];

		self::assertSame(
			['Beschikking niet gevonden', 'Beschikking niet gevonden', 'Beschikking moet eerst worden ondertekend', 'Kon beschikking niet publiceren'],
			[
				self::outcome($this->service(), 'missing'),
				self::outcome($this->service('find'), 'b-3'),
				self::outcome($this->service(), 'b-2'),
				self::outcome($this->service('save'), 'b-3'),
			]
		);
		self::assertSame([], $this->saved);
	}//end testEveryOtherPublishIsRefused()
}//end class
