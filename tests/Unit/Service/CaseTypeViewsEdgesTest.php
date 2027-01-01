<?php

/**
 * CaseTypeViews unit tests
 *
 * The slug, the per-user views, the declared instance views and the menu
 * entries of case types shown as views on the case list.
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
 * @spec openspec/specs/case-type-navigation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseTypeViews;
use OCA\Dossiq\Service\MenuCaseTypesService;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edge cases of CaseTypeViews.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTypeViews::class)]
class CaseTypeViewsEdgesTest extends TestCase {

	/**
	 * The class under test.
	 *
	 * @var CaseTypeViews
	 */
	private CaseTypeViews $views;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->views = new CaseTypeViews();
	}//end setUp()

	/**
	 * The Woo case type maps to the shipped view, any other to a per-user slug.
	 *
	 * @return void
	 */
	public function testSlugFor(): void {
		$this->assertSame(expected: 'woo-requests', actual: $this->views->slugFor(caseTypeId: MenuCaseTypesService::DEFAULT_CASE_TYPE));
		$this->assertSame(expected: 'case-type-ct-1', actual: $this->views->slugFor(caseTypeId: 'ct-1'));
	}//end testSlugFor()

	/**
	 * The Woo case type is skipped; the rest get a filtered secondary view with
	 * a trimmed description (title when blank) and an icon only when named.
	 *
	 * @spec openspec/specs/case-type-views-under-more/spec.md
	 *
	 * @return void
	 */
	public function testViewsSkipWooAndShapeTheRest(): void {
		$result = $this->views->views(
			caseTypes: [
				['id' => MenuCaseTypesService::DEFAULT_CASE_TYPE, 'title' => 'Woo'],
				['id' => 'ct-1', 'title' => 'Klacht', 'icon' => ' AlertCircle ', 'description' => '  Klachten  '],
				['id' => 'ct-2', 'title' => 'Bezwaar', 'icon' => '   ', 'description' => '   '],
				['id' => 'ct-3', 'title' => 'Melding', 'icon' => 42, 'description' => ['not', 'text']],
			]
		);

		$this->assertSame(
			expected: [
				[
					'slug' => 'case-type-ct-1',
					'name' => 'Klacht',
					'description' => 'Klachten',
					'secondary' => true,
					'filters' => ['caseType' => 'ct-1', 'statusHiddenInLists' => false, 'isDraft' => false],
					'icon' => 'AlertCircle',
				],
				[
					'slug' => 'case-type-ct-2',
					'name' => 'Bezwaar',
					'description' => 'Bezwaar',
					'secondary' => true,
					'filters' => ['caseType' => 'ct-2', 'statusHiddenInLists' => false, 'isDraft' => false],
				],
				[
					'slug' => 'case-type-ct-3',
					'name' => 'Melding',
					'description' => 'Melding',
					'secondary' => true,
					'filters' => ['caseType' => 'ct-3', 'statusHiddenInLists' => false, 'isDraft' => false],
				],
			],
			actual: $result
		);
	}//end testViewsSkipWooAndShapeTheRest()

	/**
	 * The declared views are those of lib/Settings/case-type-views.json.
	 *
	 * @return void
	 */
	public function testDeclaredViewsReadTheShippedFile(): void {
		$file = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/case-type-views.json'), true);
		$expected = [];
		foreach ($file['views'] as $view) {
			$expected[] = [
				'slug' => $view['slug'],
				'name' => (string)($view['name'] ?? $view['slug']),
				'description' => (string)($view['description'] ?? ''),
				'caseTypeIdentifier' => $view['caseTypeIdentifier'],
			];
		}

		$declared = $this->views->declaredViews();

		$this->assertNotSame(expected: [], actual: $declared);
		$this->assertSame(expected: $expected, actual: $declared);
		$this->assertContains(
			needle: [
				'slug' => 'complaints',
				'name' => 'Complaints',
				'description' => 'Case type complaint handling',
				'caseTypeIdentifier' => 'klacht-behandeling',
			],
			haystack: $declared
		);
	}//end testDeclaredViewsReadTheShippedFile()

	/**
	 * A declared view is added only for a case type the instance has, filtering on its id.
	 *
	 * @spec openspec/specs/case-type-views-under-more/spec.md
	 *
	 * @return void
	 */
	public function testInstanceViewsResolveIdentifiersTheInstanceHas(): void {
		$this->assertSame(expected: [], actual: $this->views->instanceViews(byIdentifier: []));
		$this->assertSame(expected: [], actual: $this->views->instanceViews(byIdentifier: ['other' => ['id' => 'x', 'title' => 'X']]));

		$result = $this->views->instanceViews(
			byIdentifier: ['klacht-behandeling' => ['id' => 'ct-klacht', 'title' => 'Klachtbehandeling', 'description' => 'Own text']]
		);

		$this->assertSame(
			expected: [
				[
					'slug' => 'complaints',
					'name' => 'Complaints',
					'description' => 'Case type complaint handling',
					'secondary' => true,
					'filters' => ['caseType' => 'ct-klacht', 'statusHiddenInLists' => false, 'isDraft' => false],
				],
			],
			actual: $result
		);
	}//end testInstanceViewsResolveIdentifiersTheInstanceHas()

	/**
	 * A declared view without a description of its own borrows the case type's.
	 *
	 * @return void
	 */
	public function testAnUndescribedDeclaredViewBorrowsTheCaseTypeDescription(): void {
		$declared = json_encode(['views' => [['slug' => 'complaints', 'caseTypeIdentifier' => 'klacht-behandeling']]]);
		$result = FunctionShadow::with(
			function: 'file_get_contents',
			impl: static fn (string $path): string|false => str_ends_with($path, 'case-type-views.json') === true ? $declared : \file_get_contents($path),
			body: fn (): array => $this->views->instanceViews(
				byIdentifier: ['klacht-behandeling' => ['id' => 'ct-klacht', 'title' => 'Klachtbehandeling', 'description' => '  Own text  ']]
			)
		);

		$this->assertSame(expected: 'complaints', actual: $result[0]['name']);
		$this->assertSame(expected: 'Own text', actual: $result[0]['description']);
	}//end testAnUndescribedDeclaredViewBorrowsTheCaseTypeDescription()

	/**
	 * Menu entries keep the order, re-index, and carry an icon only when named.
	 *
	 * @return void
	 */
	public function testMenuEntries(): void {
		$result = $this->views->menuEntries(
			caseTypes: [
				5 => ['id' => MenuCaseTypesService::DEFAULT_CASE_TYPE, 'title' => 'Woo', 'icon' => 'FileDocument'],
				9 => ['id' => 'ct-1', 'title' => 'Klacht'],
			]
		);

		$this->assertSame(
			expected: [
				['id' => 'default:woo-requests', 'page' => 'Cases', 'name' => 'Woo', 'icon' => 'FileDocument'],
				['id' => 'default:case-type-ct-1', 'page' => 'Cases', 'name' => 'Klacht'],
			],
			actual: $result
		);
		$this->assertSame(expected: [], actual: $this->views->menuEntries(caseTypes: []));
	}//end testMenuEntries()
}//end class
