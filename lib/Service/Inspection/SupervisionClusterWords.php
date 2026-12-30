<?php

/**
 * A proposed route cluster in the reader's words, as board DqSupervisionPlan writes it.
 *
 * "Cluster 1 · Stationsweg en omgeving", "8 inspecties" and "Inspecties 1 tot
 * en met 8 · horeca en bouw · 1 dag, 1 inspecteur · 6 km".
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

use OCA\Dossiq\Service\Tenant\BillingWords;
use OCP\IL10N;

/**
 * Word the clusters of the planned-inspections map.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */
class SupervisionClusterWords {

	/**
	 * Joins names as a sentence.
	 *
	 * @var BillingWords
	 */
	private BillingWords $words;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
		$this->words = new BillingWords(l10n: $l10n);
	}//end __construct()

	/**
	 * The map answer with `title`, `countText` and `summary` on each cluster.
	 *
	 * @param array<string, mixed> $map The map answer.
	 *
	 * @return array<string, mixed> The answer with its clusters worded.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function wordMap(array $map): array {
		$map['clusters'] = array_map(fn (array $cluster): array => $this->wordCluster(cluster: $cluster), (array)($map['clusters'] ?? []));

		return $map;
	}//end wordMap()

	/**
	 * One cluster with its words.
	 *
	 * @param array<string, mixed> $cluster The cluster.
	 *
	 * @return array<string, mixed> The cluster with `title`, `countText` and `summary`.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function wordCluster(array $cluster): array {
		$parts = [
			$this->rangeText(cluster: $cluster),
			$this->categoriesText(cluster: $cluster),
			$this->effortText(cluster: $cluster),
			$this->distanceText(cluster: $cluster),
		];

		$cluster['title']     = $this->titleOf(cluster: $cluster);
		$cluster['countText'] = $this->l10n->n('%n inspection', '%n inspections', (int)($cluster['count'] ?? 0));
		$cluster['summary']   = implode(' · ', array_filter($parts, static fn (?string $part): bool => $part !== null));

		return $cluster;
	}//end wordCluster()

	/**
	 * The cluster's title: its number, and its street or streets.
	 *
	 * @param array<string, mixed> $cluster The cluster.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	private function titleOf(array $cluster): string {
		$number  = (string)($cluster['number'] ?? '');
		$streets = array_values((array)($cluster['streets'] ?? []));
		if (count($streets) > 2) {
			return $this->l10n->t('Cluster %1$s · %2$s and surroundings', [$number, $streets[0]]);
		}

		if ($streets !== []) {
			return $this->l10n->t('Cluster %1$s · %2$s', [$number, $this->words->listOf(names: $streets)]);
		}

		return $this->l10n->t('Cluster %s', [$number]);
	}//end titleOf()

	/**
	 * Which inspections the cluster holds: one, or a range.
	 *
	 * @param array<string, mixed> $cluster The cluster.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	private function rangeText(array $cluster): string {
		$first = (int)($cluster['first'] ?? 0);
		$last  = (int)($cluster['last'] ?? 0);
		if ($first === $last) {
			return $this->l10n->t('Inspection %s', [(string)$first]);
		}

		return $this->l10n->t('Inspections %1$s to %2$s', [(string)$first, (string)$last]);
	}//end rangeText()

	/**
	 * The cluster's categories, lower case, or null when it has none.
	 *
	 * @param array<string, mixed> $cluster The cluster.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	private function categoriesText(array $cluster): ?string {
		$categories = array_map(static fn (string $name): string => mb_strtolower($name), (array)($cluster['categories'] ?? []));
		if ($categories === []) {
			return null;
		}

		return $this->words->listOf(names: $categories);
	}//end categoriesText()

	/**
	 * The effort: days, and inspectors when any are planned.
	 *
	 * @param array<string, mixed> $cluster The cluster.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	private function effortText(array $cluster): string {
		$effort = [$this->l10n->n('%n day', '%n days', (int)($cluster['days'] ?? 0))];
		if ((int)($cluster['inspectors'] ?? 0) > 0) {
			$effort[] = $this->l10n->n('%n inspector', '%n inspectors', (int)$cluster['inspectors']);
		}

		return implode(', ', $effort);
	}//end effortText()

	/**
	 * The distance the cluster spans, in whole kilometres.
	 *
	 * @param array<string, mixed> $cluster The cluster.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	private function distanceText(array $cluster): string {
		if ((float)($cluster['km'] ?? 0) >= 1) {
			return $this->l10n->t('%s km', [(string)(int)round((float)$cluster['km'])]);
		}

		return $this->l10n->t('less than 1 km');
	}//end distanceText()
}//end class
