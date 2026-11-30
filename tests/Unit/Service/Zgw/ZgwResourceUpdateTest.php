<?php

/**
 * Tests for ZgwResourceUpdate and ZgwUpdateStore: the update of one stored ZGW object.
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
 * @spec openspec/changes/method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ResourceWrite;
use OCA\Dossiq\Service\Zgw\RuleFlags;
use OCA\Dossiq\Service\Zgw\ZgwResourceUpdate;
use OCA\Dossiq\Service\Zgw\ZgwUpdateStore;
use OCA\Dossiq\Service\Zgw\ZgwWriteMapping;
use OCA\Dossiq\Service\Zgw\ZgwWriteRules;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Body, rules, inbound mapping, then the store (decidiq or the mapped schema), the notification and the answer.
 *
 * @covers \OCA\Dossiq\Service\Zgw\ZgwResourceUpdate
 * @covers \OCA\Dossiq\Service\Zgw\ZgwUpdateStore
 * @covers \OCA\Dossiq\Service\Zgw\ZgwWriteMapping
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class ZgwResourceUpdateTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * Every step, in order.
	 *
	 * @var array
	 */
	private array $steps = [];

	/**
	 * The update over a store, rules and ZGW service that record each step.
	 *
	 * @param array|null $refusal The rule result a refusing rule answers, or null to accept.
	 *
	 * @return ZgwResourceUpdate
	 */
	private function updater(?array $refusal = null): ZgwResourceUpdate {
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
				return $object;
			}
		};

		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturnCallback(
			function () use (&$steps, $refusal): array {
				$steps[] = ['validate'];
				$accepted = ['valid' => true, 'status' => 200, 'enrichedBody' => ['naam' => 'Nieuw', '_directFields' => ['tags' => ['a']]]];
				return ($refusal ?? $accepted);
			}
		);

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$zgw->method('getRequestBody')->willReturn(['naam' => 'Nieuw']);
		$zgw->method('buildValidationError')->willReturnCallback(static fn (array $ruleResult): array => ['refused' => $ruleResult['detail']]);
		$zgw->method('createInboundMapping')->willReturn(new \stdClass());
		$zgw->method('createOutboundMapping')->willReturn(new \stdClass());
		$zgw->method('applyInboundMapping')->willReturnCallback(static fn (array $body): array => ['name' => $body['naam']]);
		$zgw->method('applyOutboundMapping')->willReturnCallback(static fn (array $objectData): array => ['zgw' => $objectData]);
		$zgw->method('buildBaseUrl')->willReturn('https://host/zaken');
		$zgw->method('publishNotification')->willReturnCallback(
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

		$zgw->method('getLogger')->willReturn($logger);

		$mapping = new ZgwWriteMapping(zgw: $zgw);
		return new ZgwResourceUpdate(
			zgw: $zgw,
			rules: new ZgwWriteRules(zgw: $zgw, rules: $rules, objectService: $store),
			mapping: $mapping,
			store: new ZgwUpdateStore(zgw: $zgw, mapping: $mapping, objectService: $store)
		);
	}//end updater()

	/**
	 * A PUT of zaak 1.
	 *
	 * @return array{0: ResourceWrite, 1: RuleFlags}
	 */
	private function write(): array {
		$route = new ResourceRoute(request: $this->createMock(originalClassName: IRequest::class), api: 'zaken', resource: 'zaken', uuid: self::UUID);
		return [
			new ResourceWrite(route: $route, mapping: ['sourceRegister' => 'r', 'sourceSchema' => 's'], existing: ['id' => 1]),
			new RuleFlags(action: 'update', parentCaseTypeDraft: null, caseClosed: null, hasGeforceerd: true),
		];
	}//end write()

	/**
	 * Accepted: mapped with its id and direct fields, saved in the mapped schema, announced and answered outbound.
	 *
	 * @return void
	 */
	public function testAnAcceptedUpdateIsMappedSavedAnnouncedAndAnswered(): void {
		[$write, $flags] = $this->write();
		$asked    = 0;
		$records  = function () use (&$asked): ?DecidiqBesluitRecords {
			$asked++;
			return null;
		};
		$response = $this->updater()->update(draft: $write, flags: $flags, records: $records);

		$saved = ['name' => 'Nieuw', 'tags' => ['a'], 'id' => self::UUID];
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
		[$write, $flags] = $this->write();
		$decidiq = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$decidiq->method('find')->willReturn(['id' => self::UUID]);
		$decidiq->expects($this->once())->method('save')->willReturnCallback(
			static fn (string $uuid, array $besluit): array => $besluit + ['heldBy' => 'decidiq']
		);

		$response = $this->updater()->update(draft: $write, flags: $flags, records: static fn (): DecidiqBesluitRecords => $decidiq);

		self::assertSame(expected: 'decidiq', actual: $response->getData()['zgw']['heldBy']);
		self::assertSame(expected: [['validate'], ['notify', 'update', 'https://host/zaken/' . self::UUID]], actual: $this->steps);
	}//end testABesluitDecidiqHoldsIsSavedThere()

	/**
	 * Refused: the rule's status and error; the decidiq lookup is never asked and nothing is saved.
	 *
	 * @return void
	 */
	public function testARefusedUpdateStoresNothing(): void {
		[$write, $flags] = $this->write();
		$records  = static fn (): ?DecidiqBesluitRecords => throw new RuntimeException(message: 'asked');
		$refusal  = ['valid' => false, 'status' => 400, 'detail' => 'nee'];
		$response = $this->updater(refusal: $refusal)->update(draft: $write, flags: $flags, records: $records);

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
		[$write, $flags] = $this->write();
		$records  = static fn (): ?DecidiqBesluitRecords => throw new RuntimeException(message: 'decidiq down');
		$response = $this->updater()->update(draft: $write, flags: $flags, records: $records);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'decidiq down'], actual: $response->getData());
		self::assertSame(expected: 'log', actual: $this->steps[1][0]);
		self::assertStringStartsWith(prefix: 'ZGW update error (', string: $this->steps[1][1]);
		self::assertStringEndsWith(suffix: '): decidiq down', string: $this->steps[1][1]);
	}//end testAFailingUpdateIsLoggedAndABadRequest()
}//end class
