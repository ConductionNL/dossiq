<?php

/**
 * Page instances are listed as the pages dossiq declares.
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
 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;

/**
 * DeclaredManifestPages over a small manifest and over the shipped one.
 *
 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
 */
class DeclaredManifestPagesTest extends TestCase {
	/**
	 * A manifest without instances is its pages.
	 *
	 * @return void
	 */
	public function testAManifestWithoutInstancesIsItsPages(): void {
		$pages = [['id' => 'A', 'config' => ['widgets' => []]]];

		$this->assertSame(expected: $pages, actual: DeclaredManifestPages::of(manifest: ['pages' => $pages]));
		$this->assertSame(expected: [], actual: DeclaredManifestPages::of(manifest: []));
	}//end testAManifestWithoutInstancesIsItsPages()

	/**
	 * An instance follows the pages, with its parameters' and override's widgets and not the removed ones.
	 *
	 * @return void
	 */
	public function testAnInstanceIsThePageItsParametersAndOverrideDeclare(): void {
		$manifest = [
			'pages'         => [['id' => 'A']],
			'pageInstances' => [
				[
					'templateRef' => 'cn:organisation-detail',
					'register'    => 'dossiq',
					'schema'      => 'kvkCompany',
					'params'      => [
						'id'            => 'OrganisationDetail',
						'route'         => '/organisations/:id',
						'title'         => 'Organisation',
						'headerActions' => [['id' => 'new-case']],
						'widgets'       => [['id' => 'own-card']],
					],
					'override'    => [
						'config' => [
							'sideColumn' => ['own-card'],
							'widgets'    => [
								['id' => 'org-cases', '$op' => 'remove'],
								['id' => 'added-card'],
							],
						],
					],
				],
			],
		];

		$pages = DeclaredManifestPages::of(manifest: $manifest);

		$this->assertSame(expected: ['A', 'OrganisationDetail'], actual: array_column($pages, 'id'));
		$page = $pages[1];
		$this->assertSame(expected: '/organisations/:id', actual: $page['route']);
		$this->assertSame(expected: 'cn:organisation-detail', actual: $page['templateRef']);
		$this->assertSame(expected: 'dossiq', actual: $page['config']['register']);
		$this->assertSame(expected: 'kvkCompany', actual: $page['config']['schema']);
		$this->assertSame(expected: ['own-card'], actual: $page['config']['sideColumn']);
		$this->assertSame(expected: [['id' => 'new-case']], actual: $page['config']['headerActions']);
		$this->assertSame(expected: ['own-card', 'added-card'], actual: array_column($page['config']['widgets'], 'id'));
	}//end testAnInstanceIsThePageItsParametersAndOverrideDeclare()

	/**
	 * The shipped manifest lists the organisation page with dossiq's own cards.
	 *
	 * @return void
	 */
	public function testTheShippedOrganisationPageKeepsItsOwnCards(): void {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$this->assertIsArray(actual: $manifest);

		$pages = array_column(DeclaredManifestPages::of(manifest: $manifest), null, 'id');
		$this->assertArrayHasKey(key: 'OrganisationDetail', array: $pages);
		$ids = array_column($pages['OrganisationDetail']['config']['widgets'], 'id');
		foreach (['contact-panels', 'contact-open-cases', 'contact-history', 'org-contact-persons'] as $id) {
			$this->assertContains(needle: $id, haystack: $ids);
		}
	}//end testTheShippedOrganisationPageKeepsItsOwnCards()
}//end class
