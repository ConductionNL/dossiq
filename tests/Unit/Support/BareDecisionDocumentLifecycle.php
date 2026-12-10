<?php

/**
 * A decision-document lifecycle for unit tests of a kind without rules, act or number series.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * The real core with nothing bound: a kind without rules, act or series never asks the container or the numberer.
 */
final class BareDecisionDocumentLifecycle {

	/**
	 * The lifecycle.
	 *
	 * @return DecisionDocumentLifecycle The core.
	 */
	public static function make(): DecisionDocumentLifecycle {
		$container = new class implements ContainerInterface {
			/**
			 * Nothing is bound.
			 *
			 * @param string $id The id.
			 *
			 * @return mixed Never.
			 */
			public function get(string $id): mixed {
				throw new RuntimeException('Nothing is bound: ' . $id);
			}

			/**
			 * Nothing is bound.
			 *
			 * @param string $id The id.
			 *
			 * @return bool False.
			 */
			public function has(string $id): bool {
				return false;
			}
		};

		return new DecisionDocumentLifecycle(
			validator: new DecisionDocumentValidator(container: $container),
			numberer: (new ReflectionClass(DocumentSeriesNumberer::class))->newInstanceWithoutConstructor(),
			container: $container,
		);
	}//end make()
}//end class
