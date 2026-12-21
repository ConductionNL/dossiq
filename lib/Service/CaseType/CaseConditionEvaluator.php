<?php

/**
 * A JSONLogic condition over a case, evaluated by OpenRegister's flow expressions.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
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
 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

/**
 * The same evaluation a rule flow's filter does: the case under `json`.
 *
 * Null means OpenRegister's evaluator is not there, so the caller decides how
 * to read an unanswerable condition rather than this class guessing.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
 */
class CaseConditionEvaluator {

	/**
	 * OpenRegister's expression class.
	 *
	 * @var string
	 */
	private const EXPRESSIONS = 'OCA\OpenRegister\Service\Flow\FlowExpression';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves OpenRegister's expression service. Null leaves only
	 *                                           the static method of an OpenRegister from before the service.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Whether the condition holds for the case.
	 *
	 * @param array<string, mixed> $condition The JSONLogic expression, as RuleConditionLogic writes it.
	 * @param array<string, mixed> $case      The case.
	 *
	 * @return bool|null True or false, or null when no evaluator is available.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	public function holds(array $condition, array $case): ?bool {
		if (class_exists(self::EXPRESSIONS) === false) {
			return null;
		}

		$isTrue = $this->isTrue();
		if ($isTrue === null) {
			return null;
		}

		return (bool)call_user_func($isTrue, $condition, ['json' => $case]);
	}//end holds()

	/**
	 * OpenRegister's `isTrue`: on the service from the container, or the static method of an older OpenRegister.
	 *
	 * @return callable|null The callable, or null when neither is reachable.
	 */
	private function isTrue(): ?callable {
		if ($this->container !== null) {
			try {
				return [$this->container->get(self::EXPRESSIONS), 'isTrue'];
			} catch (ContainerExceptionInterface) {
				return null;
			}
		}

		// Since PHP 8 an instance method is not callable as a static pair.
		$legacy = [self::EXPRESSIONS, 'isTrue'];
		return match (is_callable($legacy)) {
			true => $legacy,
			false => null,
		};
	}//end isTrue()
}//end class
