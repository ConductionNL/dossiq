<?php

/**
 * OpenRegister FlowExpression stub.
 *
 * Declaration-only mirror of OpenRegister's JSONLogic evaluator, the same
 * discipline as the other OpenRegister stubs: `CaseConditionEvaluator` builds
 * it by its FQN behind a class_exists() guard and is analysed without the
 * openregister runtime present, so without a stub psalm reports the
 * construction as naming a class that does not exist. The one method dossiq
 * calls mirrors the real one; StubApiDriftTest holds it to the real class.
 *
 * NOT psr-4 autoloadable: `tests/Stubs/` maps to `OCA\\OpenRegister\\`, so a
 * class under `tests/Stubs/OpenRegister/` resolves to no autoload path and
 * cannot collide with the real class, nor make class_exists() true in a test.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec exclude A declaration-only mirror of another app's expression evaluator,
 * not behaviour of this one: the dossiq side it lets the analysers see is
 * CaseConditionEvaluator's conditional status requirements.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * JSONLogic evaluation with a flow-shaped data context.
 */
class FlowExpression {
	/**
	 * Whether an expression holds for a data document.
	 *
	 * @param mixed $logic The expression.
	 * @param array $data  The data document.
	 *
	 * @return boolean Whether the condition holds.
	 */
	public function isTrue(mixed $logic, array $data): bool {
		return false;
	}//end isTrue()
}//end class
