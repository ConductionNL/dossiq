<?php

/**
 * Unit tests for SupervisionClusterWords: the words of a supervision cluster.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionClusterWords;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A cluster's title, count text and summary line.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionClusterWords::class)]
#[UsesClass(\OCA\Dossiq\Service\Tenant\BillingWords::class)]
class SupervisionClusterWordsTest extends TestCase {

	/**
	 * The words over an l10n that formats like Nextcloud's.
	 *
	 * @return SupervisionClusterWords
	 */
	private function words(): SupervisionClusterWords {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p=[]): string => vsprintf($text, $p));
		$l10n->method('n')->willReturnCallback(static fn (string $one, string $many, int $n): string => str_replace('%n', (string)$n, ($n === 1 ? $one : $many)));

		return new SupervisionClusterWords($l10n);
	}//end words()

	/**
	 * More than two streets: the first and surroundings; a range of inspections, categories, days, inspectors and km.
	 *
	 * @return void
	 */
	public function testAWideClusterNamesItsFirstStreet(): void {
		$cluster = $this->words()->wordCluster(
			['number' => '3', 'streets' => ['Kerkstraat', 'Dorpsweg', 'Molenlaan'], 'first' => 4, 'last' => 9, 'categories' => ['Horeca', 'Bouw'], 'days' => 2, 'inspectors' => 1, 'km' => 3.6, 'count' => 6, 'keep' => 'me']
		);

		$this->assertSame('Cluster 3 · Kerkstraat and surroundings', $cluster['title']);
		$this->assertSame('6 inspections', $cluster['countText']);
		$this->assertSame('Inspections 4 to 9 · horeca and bouw · 2 days, 1 inspector · 4 km', $cluster['summary']);
		$this->assertSame('me', $cluster['keep']);
	}//end testAWideClusterNamesItsFirstStreet()

	/**
	 * Two streets are listed; one inspection, no categories, no inspectors, under a km.
	 *
	 * @return void
	 */
	public function testANarrowClusterListsItsStreets(): void {
		$cluster = $this->words()->wordCluster(['number' => '1', 'streets' => ['A-straat', 'B-straat'], 'first' => 5, 'last' => 5, 'days' => 1, 'km' => 0.99, 'count' => 1]);

		$this->assertSame('Cluster 1 · A-straat and B-straat', $cluster['title']);
		$this->assertSame('1 inspection', $cluster['countText']);
		$this->assertSame('Inspection 5 · 1 day · less than 1 km', $cluster['summary']);
	}//end testANarrowClusterListsItsStreets()

	/**
	 * No streets: just the number; one street: that street; exactly 1 km counts as km.
	 *
	 * @return void
	 */
	public function testAClusterWithoutOrWithOneStreet(): void {
		$bare = $this->words()->wordCluster([]);
		$this->assertSame(['Cluster ', '0 inspections', 'Inspection 0 · 0 days · less than 1 km'], [$bare['title'], $bare['countText'], $bare['summary']]);

		$one = $this->words()->wordCluster(['number' => '2', 'streets' => ['x' => 'Kade'], 'km' => 1, 'inspectors' => 3]);
		$this->assertSame('Cluster 2 · Kade', $one['title']);
		$this->assertSame('Inspection 0 · 0 days, 3 inspectors · 1 km', $one['summary']);
	}//end testAClusterWithoutOrWithOneStreet()

	/**
	 * A map's clusters are each worded; the rest of the map stays.
	 *
	 * @return void
	 */
	public function testAMapWordsEveryCluster(): void {
		$map = $this->words()->wordMap(['clusters' => [['number' => '1'], ['number' => '2']], 'bounds' => [1, 2]]);

		$this->assertSame(['Cluster 1', 'Cluster 2'], array_column($map['clusters'], 'title'));
		$this->assertSame([1, 2], $map['bounds']);
		$this->assertSame(['clusters' => []], $this->words()->wordMap([]));
	}//end testAMapWordsEveryCluster()
}//end class
