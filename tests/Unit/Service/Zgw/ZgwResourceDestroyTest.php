<?php

/**
 * Tests for ZgwResourceDestroy and ZgwWriteRules: the delete of one stored ZGW object.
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
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ResourceWrite;
use OCA\Dossiq\Service\Zgw\RuleFlags;
use OCA\Dossiq\Service\Zgw\ZgwResourceDestroy;
use OCA\Dossiq\Service\Zgw\ZgwWriteRules;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * The rules first, then the delete, then the notification; a refusal or failure stops before the next step.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RuleFlags::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceDestroy::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwWriteRules::class)]
final class ZgwResourceDestroyTest extends TestCase {

	use StubsZgwServiceParts;

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * Every step, in order.
	 *
	 * @var array
	 */
	private array $steps = [];

	/**
	 * The delete over a store and rules that record each step.
	 *
	 * @param array|null $refusal The rule result a refusing rule answers, or null to accept.
	 * @param bool       $fails   Whether the store's delete throws.
	 *
	 * @return ZgwResourceDestroy
	 */
	private function destroyer(?array $refusal = null, bool $fails = false): ZgwResourceDestroy {
		$steps = &$this->steps;
		$store = new class($steps, $fails) {
			/**
			 * @param array $steps The recorded steps.
			 * @param bool  $fails Whether the delete throws.
			 */
			public function __construct(private array &$steps, private bool $fails) {
			}

			/**
			 * @param ObjectDeletion $deletion The delete.
			 *
			 * @return bool Always true.
			 */
			public function deleteObject(ObjectDeletion $deletion): bool {
				$this->steps[] = 'delete ' . $deletion->uuid;
				if ($this->fails === true) {
					throw new RuntimeException(message: 'store down');
				}

				return true;
			}
		};

		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturnCallback(ZgwWriteCheckArguments::spread(callback:
			function (mixed ...$values) use (&$steps, $refusal, $store): array {
				$steps[] = $this->validateStep(values: $values, store: $store);
				return ($refusal ?? ['valid' => true, 'status' => 200]);
			}
		));

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->answersOf($zgw)->method('validationError')->willReturnCallback(
			static fn (array $ruleResult): array => ['refused' => $ruleResult['detail']]
		);
		$this->answersOf($zgw)->method('storeFailure')->willReturnCallback(
			static fn (\Throwable $error, string $operation, string $object): JSONResponse => new JSONResponse(
				data: ['failure' => $operation . ' ' . $object . ': ' . $error->getMessage()],
				statusCode: 503
			)
		);
		$this->notificationsOf($zgw)->method('deleted')->willReturnCallback(
			function (IRequest $request, string $zgwApi, string $resource, string $uuid) use (&$steps): void {
				$steps[] = 'notify ' . $zgwApi . ' ' . $resource . ' ' . $uuid;
			}
		);

		return new ZgwResourceDestroy(zgw: $zgw, rules: new ZgwWriteRules(zgw: $zgw, rules: $rules, objectService: $store), objectService: $store);
	}//end destroyer()

	/**
	 * One rule call as a step: action, resource, whether the store was handed over, existing object, closed flag.
	 *
	 * @param array  $values The positional arguments of the validate call.
	 * @param object $store  The store the rules should be handed.
	 *
	 * @return string The step.
	 */
	private function validateStep(array $values, object $store): string {
		$names  = ZgwWriteCheckArguments::NAMES;
		$args   = array_combine(keys: array_slice(array: $names, offset: 0, length: count(value: $values)), values: $values);
		$handed = 'none';
		if (($args['objectService'] ?? null) === $store) {
			$handed = 'store';
		}

		return implode(
			separator: ' ',
			array: [
				'validate',
				$args['action'],
				$args['resource'],
				$handed,
				json_encode(value: $args['existingObject']),
				var_export(value: $args['caseClosed'], return: true),
			]
		);
	}//end validateStep()

	/**
	 * A delete of zaak 1 with a closed parent.
	 *
	 * @return array{0: ResourceWrite, 1: RuleFlags}
	 */
	private function write(): array {
		$route = new ResourceRoute(request: $this->createMock(originalClassName: IRequest::class), api: 'zaken', resource: 'zaken', uuid: self::UUID);
		return [
			new ResourceWrite(route: $route, mapping: ['sourceRegister' => 'r', 'sourceSchema' => 's'], existing: ['id' => 1]),
			new RuleFlags(action: 'destroy', parentCaseTypeDraft: null, caseClosed: true, hasGeforceerd: false),
		];
	}//end write()

	/**
	 * Accepted: the rules are asked with the store and the existing object, then the delete, then the notification.
	 *
	 * @return void
	 */
	public function testAnAcceptedDeleteIsDoneAnnouncedAndAnswersNoContent(): void {
		[$write, $flags] = $this->write();
		$response = $this->destroyer()->destroy(write: $write, flags: $flags);

		self::assertSame(expected: 204, actual: $response->getStatus());
		self::assertSame(
			expected: ['validate destroy zaken store {"id":1} true', 'delete ' . self::UUID, 'notify zaken zaken ' . self::UUID],
			actual: $this->steps
		);
	}//end testAnAcceptedDeleteIsDoneAnnouncedAndAnswersNoContent()

	/**
	 * Refused: the rule's status and validation error, nothing deleted or announced.
	 *
	 * @return void
	 */
	public function testARefusedDeleteDeletesNothing(): void {
		[$write, $flags] = $this->write();
		$refusal  = ['valid' => false, 'status' => 403, 'detail' => 'nee'];
		$response = $this->destroyer(refusal: $refusal)->destroy(write: $write, flags: $flags);

		self::assertSame(expected: 403, actual: $response->getStatus());
		self::assertSame(expected: ['refused' => 'nee'], actual: $response->getData());
		self::assertCount(expectedCount: 1, haystack: $this->steps);
	}//end testARefusedDeleteDeletesNothing()

	/**
	 * A failing delete: the store failure answer for `ZGW delete`, nothing announced.
	 *
	 * @return void
	 */
	public function testAFailingDeleteIsTheStoreFailureAnswerAndIsNotAnnounced(): void {
		[$write, $flags] = $this->write();
		$response = $this->destroyer(fails: true)->destroy(write: $write, flags: $flags);

		self::assertSame(expected: 503, actual: $response->getStatus());
		self::assertStringStartsWith(prefix: 'ZGW delete ', string: $response->getData()['failure']);
		self::assertStringEndsWith(suffix: ': store down', string: $response->getData()['failure']);
		self::assertSame(expected: ['validate destroy zaken store {"id":1} true', 'delete ' . self::UUID], actual: $this->steps);
	}//end testAFailingDeleteIsTheStoreFailureAnswerAndIsNotAnnounced()
}//end class
