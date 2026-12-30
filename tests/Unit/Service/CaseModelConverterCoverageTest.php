<?php

/**
 * CaseModelConverter malformed-model refusal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/retire-cmmn-caseplanstate/spec.md#requirement-req-rcmn-001-case-semantics-are-consumed-from-openregister
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseModelConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A malformed case model is refused with a sentence naming what is wrong.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseModelConverter::class)]
#[UsesClass(\OCA\Dossiq\Service\SentryConverter::class)]
#[UsesClass(\OCA\Dossiq\Service\PlanItemIndex::class)]
class CaseModelConverterCoverageTest extends TestCase {

	/**
	 * Malformed models and the refusal each earns.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function malformedModels(): array {
		return [
			'planItems not a list' => [
				['planItems' => 'stage-1'],
				'caseModel.planItems must be a list of plan items.',
			],
			'item not an object' => [
				['planItems' => ['stage-1']],
				'caseModel.planItems[0] must be an object.',
			],
			'item without id' => [
				['planItems' => [['id' => 'a', 'type' => 'stage'], ['id' => '  ', 'type' => 'stage']]],
				'caseModel.planItems[1] has no id.',
			],
			'unknown type' => [
				['planItems' => [['id' => 'x', 'type' => 'processTask']]],
				"caseModel plan item 'x' has type 'processTask'; expected stage, humanTask or milestone.",
			],
			'undeclared parent' => [
				['planItems' => [['id' => 't', 'type' => 'humanTask', 'parentId' => 'ghost']]],
				"caseModel plan item 't' names parent 'ghost', which the model does not declare.",
			],
		];
	}//end malformedModels()

	/**
	 * Each malformed model is refused with its sentence.
	 *
	 * @param array<string, mixed> $model   The model.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformedModels')]
	public function testAMalformedModelIsRefused(array $model, string $message): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: $message);

		(new CaseModelConverter())->convertModel(caseModel: $model);
	}//end testAMalformedModelIsRefused()
}//end class
