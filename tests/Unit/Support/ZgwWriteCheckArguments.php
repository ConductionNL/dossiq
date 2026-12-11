<?php

/**
 * A ZGW write check as the ten arguments `validate()` took before it took the check.
 *
 * Since method-decomposition 8bf5 `ZgwBusinessRulesServiceInterface::validate()`
 * takes one `ZgwWriteCheck`. The tests that stand in for the rules recorded,
 * matched and answered on the ten arguments in their old order; this hands them
 * those arguments, so each test keeps asserting what it asserted before.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use Closure;
use OCA\Dossiq\Service\ZgwWriteCheck;
use PHPUnit\Framework\Constraint\Callback;

/**
 * The old argument list of a write check, and the check built from it.
 */
final class ZgwWriteCheckArguments {

	/**
	 * The names of the ten arguments, in their old order.
	 */
	public const NAMES = [
		'zgwApi',
		'resource',
		'action',
		'body',
		'existingObject',
		'objectService',
		'mappingConfig',
		'parentCaseTypeDraft',
		'caseClosed',
		'hasGeforceerd',
	];

	/**
	 * The ten arguments of a check, in their old order.
	 *
	 * @param ZgwWriteCheck $write The check.
	 *
	 * @return list<mixed>
	 */
	public static function of(ZgwWriteCheck $write): array {
		return [
			$write->zgwApi,
			$write->resource,
			$write->action,
			$write->body,
			$write->existingObject,
			$write->objectService,
			$write->mappingConfig,
			$write->parentCaseTypeDraft,
			$write->caseClosed,
			$write->hasGeforceerd,
		];
	}//end of()

	/**
	 * A rules stand-in that answers on the ten arguments, built once in the caller's scope.
	 *
	 * @param callable $callback What the test answered with on the ten arguments.
	 *
	 * @return Closure(ZgwWriteCheck): mixed
	 */
	public static function spread(callable $callback): Closure {
		return static fn (ZgwWriteCheck $write): mixed => $callback(...self::of(write: $write));
	}//end spread()

	/**
	 * A `with()` constraint: the check's leading arguments equal the expected ones, as `with()` compared them.
	 *
	 * @param mixed ...$expected The leading arguments, in their old order.
	 *
	 * @return Callback
	 */
	public static function startsWith(mixed ...$expected): Callback {
		return new Callback(
			static fn (mixed $write): bool => $write instanceof ZgwWriteCheck
				&& array_slice(self::of(write: $write), 0, count($expected)) == $expected
		);
	}//end startsWith()

	/**
	 * The check a direct call used to describe with its arguments, the old defaults kept.
	 *
	 * @param string      $zgwApi              The ZGW API group.
	 * @param string      $resource            The resource.
	 * @param string      $action              The action.
	 * @param array       $body                The request body.
	 * @param array|null  $existingObject      The stored object.
	 * @param object|null $objectService       The ObjectService.
	 * @param array|null  $mappingConfig       The mapping config.
	 * @param bool|null   $parentCaseTypeDraft Whether the parent zaaktype is a draft.
	 * @param bool|null   $caseClosed          Whether the zaak is closed.
	 * @param bool        $hasGeforceerd       Whether the consumer holds geforceerd-bijwerken.
	 *
	 * @return ZgwWriteCheck
	 */
	public static function check(
		string $zgwApi,
		string $resource,
		string $action,
		array $body,
		?array $existingObject = null,
		?object $objectService = null,
		?array $mappingConfig = null,
		?bool $parentCaseTypeDraft = null,
		?bool $caseClosed = null,
		bool $hasGeforceerd = true,
	): ZgwWriteCheck {
		$write = new ZgwWriteCheck(zgwApi: $zgwApi, resource: $resource, action: $action, body: $body);
		$write->existingObject      = $existingObject;
		$write->objectService       = $objectService;
		$write->mappingConfig       = $mappingConfig;
		$write->parentCaseTypeDraft = $parentCaseTypeDraft;
		$write->caseClosed          = $caseClosed;
		$write->hasGeforceerd       = $hasGeforceerd;

		return $write;
	}//end check()
}//end class
