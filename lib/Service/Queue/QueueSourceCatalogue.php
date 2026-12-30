<?php

/**
 * The sources a personal queue is built from.
 *
 * This list IS the queue. A mechanism that wants to reach a person adds itself
 * here and implements {@see QueueSource}; no page changes. The architecture
 * test reads this same constant, so a mechanism that asks a person for
 * something and is missing from it fails the build rather than quietly
 * reaching nobody.
 *
 * A source that will not construct is reported as unavailable, not skipped.
 * Skipping it would let an instance with a broken dependency show a shorter
 * queue that looks exactly like a quiet day, which is the ADR-102 failure this
 * whole change is written against.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/add-work-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

use OCA\Dossiq\Service\Queue\Source\ApprovalSource;
use OCA\Dossiq\Service\Queue\Source\AssignedCasesSource;
use OCA\Dossiq\Service\Queue\Source\ConsultationSource;
use OCA\Dossiq\Service\Queue\Source\CoordinatorSeatSource;
use OCA\Dossiq\Service\Queue\Source\CoveredWorkSource;
use OCA\Dossiq\Service\Queue\Source\EngineTaskSource;
use OCA\Dossiq\Service\Queue\Source\MentionSource;
use OCA\Dossiq\Service\Queue\Source\OpenIncidentSource;
use OCA\Dossiq\Service\Queue\Source\QualificationRenewalSource;
use OCA\Dossiq\Service\Queue\Source\PlannedActionSource;
use OCA\Dossiq\Service\Queue\Source\PlannedItemSource;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The declared queue sources, resolved.
 *
 * @spec openspec/specs/add-work-queue/spec.md
 */
class QueueSourceCatalogue {
	/**
	 * Every mechanism that may put something on a person's queue.
	 *
	 * @var array<int, class-string<QueueSource>>
	 */
	public const SOURCES = [
		AssignedCasesSource::class,
		CoordinatorSeatSource::class,
		EngineTaskSource::class,
		ConsultationSource::class,
		ApprovalSource::class,
		MentionSource::class,
		CoveredWorkSource::class,
		PlannedItemSource::class,
		PlannedActionSource::class,
		OpenIncidentSource::class,
		QualificationRenewalSource::class,
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The declared source classes.
	 *
	 * @return array<int, string> The class names.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	public function declared(): array {
		return self::SOURCES;
	}//end declared()

	/**
	 * Resolve every declared source.
	 *
	 * @return array{sources: array<int, QueueSource>, unavailable: array<int, array<string, string>>}
	 *         The sources that resolved, and one entry per source that did not.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	public function resolve(): array {
		$sources = [];
		$unavailable = [];

		foreach (self::SOURCES as $class) {
			[$source, $reason] = $this->attempt(class: $class);
			if ($source === null) {
				$unavailable[] = ['source' => $class, 'label' => $class, 'reason' => $reason];
				continue;
			}

			$sources[] = $source;
		}

		return ['sources' => $sources, 'unavailable' => $unavailable];
	}//end resolve()

	/**
	 * Build one source, or say why it is unavailable.
	 *
	 * @param string $class The source class.
	 *
	 * @return array{0: QueueSource|null, 1: string} The source, or null and the reason.
	 */
	private function attempt(string $class): array {
		try {
			$source = $this->container->get($class);
		} catch (Throwable $e) {
			return [null, $e->getMessage()];
		}

		if (($source instanceof QueueSource) === false) {
			return [null, 'This source does not implement the queue source contract.'];
		}

		return [$source, ''];
	}//end attempt()
}//end class
