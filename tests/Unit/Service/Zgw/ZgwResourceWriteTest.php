<?php

/**
 * Tests for ZgwResourceWrite and ZgwWriteStore: the create and update of one ZGW object.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ResourceWrite;
use OCA\Dossiq\Service\Zgw\RuleFlags;
use OCA\Dossiq\Service\Zgw\ZgwResourceWrite;
use OCA\Dossiq\Service\Zgw\ZgwWriteMapping;
use OCA\Dossiq\Service\Zgw\ZgwWriteRules;
use OCA\Dossiq\Service\Zgw\ZgwWriteStore;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Body, rules, inbound mapping, then the store (decidiq or the mapped schema), the notification and the answer.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceWrite::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwWriteStore::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwWriteMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RuleFlags::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwReadOnlyEcho::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteRules::class)]
final class ZgwResourceWriteTest extends TestCase {

	use StubsZgwServiceParts;

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * Every step, in order.
	 *
	 * @var array
	 */
	private array $steps = [];

	/**
	 * The writer over a store, rules and ZGW service that record each step.
	 *
	 * @param array|null $refusal The rule result a refusing rule answers, or null to accept.
	 *
	 * @return ZgwResourceWrite
	 */
	private function writer(?array $refusal = null): ZgwResourceWrite {
		$steps = &$this->steps;
		$store = new class($steps) {
			/**
			 * @param array $steps The recorded steps.
			 */
			public function __construct(private array &$steps) {
			}

			/**
			 * @param array             $object  The data.
			 * @param ObjectSaveOptions $options Where it goes.
			 *
			 * @return array The saved data.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->steps[] = ['save', $object];
				return $object + ['id' => 'nieuw-1'];
			}
		};

		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturnCallback(ZgwWriteCheckArguments::spread(callback:
			function () use (&$steps, $refusal): array {
				$steps[] = ['validate'];
				$accepted = ['valid' => true, 'status' => 200, 'enrichedBody' => ['naam' => 'Nieuw', '_directFields' => ['tags' => ['a'], 'uuid' => 'kaping']]];
				return ($refusal ?? $accepted);
			}
		));

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->partsOf($zgw)->method('body')->willReturn(['naam' => 'Nieuw']);
		$this->answersOf($zgw)->method('validationError')->willReturnCallback(static fn (array $ruleResult): array => ['refused' => $ruleResult['detail']]);
		$this->mappingOf($zgw)->method('inboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('inbound')->willReturnCallback(static fn (array $body): array => ['name' => $body['naam']]);
		$this->mappingOf($zgw)->method('outbound')->willReturnCallback(static fn (array $objectData): array => ['zgw' => $objectData]);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://host/zaken');
		$this->notificationsOf($zgw)->method('publish')->willReturnCallback(
			function (string $zgwApi, string $resource, string $resourceUrl, string $action) use (&$steps): void {
				$steps[] = ['notify', $action, $resourceUrl];
			}
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message) use (&$steps): void {
				$steps[] = ['log', $message];
			}
		);

		$mapping = new ZgwWriteMapping(zgw: $zgw);
		return new ZgwResourceWrite(
			zgw: $zgw,
			rules: new ZgwWriteRules(zgw: $zgw, rules: $rules, objectService: $store),
			mapping: $mapping,
			store: new ZgwWriteStore(zgw: $zgw, mapping: $mapping, objectService: $store, logger: $logger),
			logger: $logger
		);
	}//end writer()

	/**
	 * A POST of a zaak.
	 *
	 * @return array{0: ResourceWrite, 1: RuleFlags}
	 */
	private function createWrite(): array {
		$route = new ResourceRoute(request: $this->createMock(originalClassName: IRequest::class), api: 'zaken', resource: 'zaken');
		return [
			new ResourceWrite(route: $route, mapping: ['sourceRegister' => 'r', 'sourceSchema' => 's']),
			new RuleFlags(action: 'create', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: true),
		];
	}//end createWrite()

	/**
	 * Accepted: mapped without the keys that name a stored object, saved in the mapped schema, announced, 201.
	 *
	 * @return void
	 */
	public function testAnAcceptedCreateIsMappedSavedAnnouncedAndCreated(): void {
		[$write, $flags] = $this->createWrite();
		$asked    = 0;
		$decidiq  = function () use (&$asked): ?DecidiqDecisionStore {
			$asked++;
			return null;
		};
		$response = $this->writer()->create(draft: $write, flags: $flags, decidiq: $decidiq);

		$saved = ['name' => 'Nieuw', 'tags' => ['a']];
		self::assertSame(expected: 201, actual: $response->getStatus());
		self::assertSame(expected: ['zgw' => $saved + ['id' => 'nieuw-1']], actual: $response->getData());
		self::assertSame(expected: 1, actual: $asked);
		self::assertSame(
			expected: [['validate'], ['save', $saved], ['notify', 'create', 'https://host/zaken/nieuw-1']],
			actual: $this->steps
		);
	}//end testAnAcceptedCreateIsMappedSavedAnnouncedAndCreated()

	/**
	 * A new besluit decidiq carries is written there; a refused delegation is a 503 and nothing is stored or announced.
	 *
	 * @return void
	 */
	public function testANewBesluitGoesToDecidiqAndFailsClosed(): void {
		[$write, $flags] = $this->createWrite();
		$decidiq = $this->createMock(originalClassName: DecidiqDecisionStore::class);
		$decidiq->method('write')->willReturnOnConsecutiveCalls(
			['id' => 'besluit-1', 'heldBy' => 'decidiq'],
			self::throwException(exception: new RuntimeException(message: 'geweigerd'))
		);

		$created = $this->writer()->create(draft: $write, flags: $flags, decidiq: static fn (): DecidiqDecisionStore => $decidiq);
		self::assertSame(expected: 201, actual: $created->getStatus());
		self::assertSame(expected: 'decidiq', actual: $created->getData()['zgw']['heldBy']);

		$refused = $this->writer()->create(draft: $write, flags: $flags, decidiq: static fn (): DecidiqDecisionStore => $decidiq);
		self::assertSame(expected: 503, actual: $refused->getStatus());
		self::assertStringEndsWith(suffix: 'geweigerd', string: $refused->getData()['detail']);
		self::assertSame(
			expected: [
				['validate'],
				['notify', 'create', 'https://host/zaken/besluit-1'],
				['validate'],
				['log', 'ZgwService: decidiq did not store the besluit'],
			],
			actual: $this->steps
		);
	}//end testANewBesluitGoesToDecidiqAndFailsClosed()

	/**
	 * Refused: the rule's status and error; the decidiq lookup is never asked and nothing is saved.
	 *
	 * @return void
	 */
	public function testARefusedCreateStoresNothing(): void {
		[$write, $flags] = $this->createWrite();
		$decidiq  = static fn (): ?DecidiqDecisionStore => throw new RuntimeException(message: 'asked');
		$refusal  = ['valid' => false, 'status' => 400, 'detail' => 'nee'];
		$response = $this->writer(refusal: $refusal)->create(draft: $write, flags: $flags, decidiq: $decidiq);

		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['refused' => 'nee'], actual: $response->getData());
		self::assertSame(expected: [['validate']], actual: $this->steps);
	}//end testARefusedCreateStoresNothing()

	/**
	 * A failure while storing is logged and answered 400 with its message.
	 *
	 * @return void
	 */
	public function testAFailingCreateIsLoggedAndABadRequest(): void {
		[$write, $flags] = $this->createWrite();
		$decidiq  = static fn (): ?DecidiqDecisionStore => throw new RuntimeException(message: 'decidiq down');
		$response = $this->writer()->create(draft: $write, flags: $flags, decidiq: $decidiq);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'decidiq down'], actual: $response->getData());
		self::assertSame(expected: [['validate'], ['log', 'ZGW create error: decidiq down']], actual: $this->steps);
	}//end testAFailingCreateIsLoggedAndABadRequest()

	/**
	 * A PUT of zaak 1.
	 *
	 * @return array{0: ResourceWrite, 1: RuleFlags}
	 */
	private function updateWrite(): array {
		$route = new ResourceRoute(request: $this->createMock(originalClassName: IRequest::class), api: 'zaken', resource: 'zaken', uuid: self::UUID);
		return [
			new ResourceWrite(route: $route, mapping: ['sourceRegister' => 'r', 'sourceSchema' => 's'], existing: ['id' => 1]),
			new RuleFlags(action: 'update', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: true),
		];
	}//end updateWrite()

	/**
	 * Accepted: mapped with its id and direct fields, saved in the mapped schema, announced and answered outbound.
	 *
	 * @return void
	 */
	public function testAnAcceptedUpdateIsMappedSavedAnnouncedAndAnswered(): void {
		[$write, $flags] = $this->updateWrite();
		$asked    = 0;
		$records  = function () use (&$asked): ?DecidiqBesluitRecords {
			$asked++;
			return null;
		};
		$response = $this->writer()->update(draft: $write, flags: $flags, records: $records);

		// An update keeps the direct fields as sent; only a create drops the keys that name a stored object.
		$saved = ['name' => 'Nieuw', 'tags' => ['a'], 'uuid' => 'kaping', 'id' => self::UUID];
		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['zgw' => $saved], actual: $response->getData());
		self::assertSame(expected: 1, actual: $asked);
		self::assertSame(
			expected: [['validate'], ['save', $saved], ['notify', 'update', 'https://host/zaken/' . self::UUID]],
			actual: $this->steps
		);
	}//end testAnAcceptedUpdateIsMappedSavedAnnouncedAndAnswered()

	/**
	 * A besluit decidiq holds is saved there, not in the mapped schema.
	 *
	 * @return void
	 */
	public function testABesluitDecidiqHoldsIsSavedThere(): void {
		[$write, $flags] = $this->updateWrite();
		$decidiq = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$decidiq->method('find')->willReturn(['id' => self::UUID]);
		$decidiq->expects($this->once())->method('save')->willReturnCallback(
			static fn (string $uuid, array $besluit): array => $besluit + ['heldBy' => 'decidiq']
		);

		$response = $this->writer()->update(draft: $write, flags: $flags, records: static fn (): DecidiqBesluitRecords => $decidiq);

		self::assertSame(expected: 'decidiq', actual: $response->getData()['zgw']['heldBy']);
		self::assertSame(expected: [['validate'], ['notify', 'update', 'https://host/zaken/' . self::UUID]], actual: $this->steps);
	}//end testABesluitDecidiqHoldsIsSavedThere()

	/**
	 * Refused: the rule's status and error; the decidiq lookup is never asked and nothing is saved.
	 *
	 * @return void
	 */
	public function testARefusedUpdateStoresNothing(): void {
		[$write, $flags] = $this->updateWrite();
		$records  = static fn (): ?DecidiqBesluitRecords => throw new RuntimeException(message: 'asked');
		$refusal  = ['valid' => false, 'status' => 400, 'detail' => 'nee'];
		$response = $this->writer(refusal: $refusal)->update(draft: $write, flags: $flags, records: $records);

		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['refused' => 'nee'], actual: $response->getData());
		self::assertSame(expected: [['validate']], actual: $this->steps);
	}//end testARefusedUpdateStoresNothing()

	/**
	 * A failure while storing is logged with the object and answered 400 with its message.
	 *
	 * @return void
	 */
	public function testAFailingUpdateIsLoggedAndABadRequest(): void {
		[$write, $flags] = $this->updateWrite();
		$records  = static fn (): ?DecidiqBesluitRecords => throw new RuntimeException(message: 'decidiq down');
		$response = $this->writer()->update(draft: $write, flags: $flags, records: $records);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'decidiq down'], actual: $response->getData());
		self::assertSame(expected: 'log', actual: $this->steps[1][0]);
		self::assertStringStartsWith(prefix: 'ZGW update error (', string: $this->steps[1][1]);
		self::assertStringEndsWith(suffix: '): decidiq down', string: $this->steps[1][1]);
	}//end testAFailingUpdateIsLoggedAndABadRequest()
}//end class
