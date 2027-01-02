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
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator;
use OCA\Dossiq\Service\DecisionDocument\PackageKindMoves;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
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

	/**
	 * The grant decision's moves on the bare core, as the subsidie package declares the kind.
	 *
	 * @return PackageKindMoves The moves.
	 */
	public static function grantMoves(): PackageKindMoves {
		return new PackageKindMoves(
			lifecycle: self::make(),
			reference: new DeclaredKindReference(
				package: GrantDecisionService::PACKAGE,
				kind: GrantDecisionService::KIND,
				olderStatuses: GrantDecisionService::OLDER_STATUSES
			)
		);
	}//end grantMoves()
}//end class
