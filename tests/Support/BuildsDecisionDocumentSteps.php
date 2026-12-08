<?php

/**
 * Builds DecisionDocumentSteps over the real decision-document core, for tests of the classes that move a beschikking.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use Psr\Container\ContainerInterface;

/**
 * For a TestCase: the steps with the beschikking kind's defaults, the real lifecycle, and the given declared-lifecycle double.
 */
trait BuildsDecisionDocumentSteps {

	/**
	 * The steps over the real core, with no authority bound and no numbering.
	 *
	 * @param DecisionMoves $moves The declared lifecycle's guard and log, usually a double.
	 *
	 * @return DecisionDocumentSteps
	 */
	private function decisionDocumentSteps(DecisionMoves $moves): DecisionDocumentSteps {
		$kinds = $this->createMock(originalClassName: MandaatVerifier::class);
		$kinds->method('definitionFor')->willReturn(new DecisionDocumentDefinition(kind: MandaatVerifier::KIND, block: MandaatVerifier::DEFAULTS));
		$container = $this->createMock(originalClassName: ContainerInterface::class);

		return new DecisionDocumentSteps(
			kinds: $kinds,
			lifecycle: new DecisionDocumentLifecycle(
				validator: new DecisionDocumentValidator(container: $container),
				numberer: $this->createMock(originalClassName: DocumentSeriesNumberer::class),
				container: $container,
			),
			moves: $moves,
		);
	}//end decisionDocumentSteps()
}//end trait
