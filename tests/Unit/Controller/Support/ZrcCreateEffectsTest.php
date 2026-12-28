<?php

/**
 * Own test for ZrcCreateEffects, what a saved ZRC create does beside its own save
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcCreateEffects;
use OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync;
use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Controller\ZrcCreateRun;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The side effects per resource of a saved create.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCreateEffects::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZrcCreateRun::class)]
final class ZrcCreateEffectsTest extends TestCase {

	/**
	 * The zaak's relevanteAndereZaken.
	 *
	 * @var ZrcRelatedCases&MockObject
	 */
	private ZrcRelatedCases&MockObject $related;

	/**
	 * The DRC side of a join.
	 *
	 * @var ZrcDocumentLinkSync&MockObject
	 */
	private ZrcDocumentLinkSync&MockObject $links;

	/**
	 * What a status or resultaat does to its zaak.
	 *
	 * @var ZrcStatusEffectsInterface&MockObject
	 */
	private ZrcStatusEffectsInterface&MockObject $status;

	/**
	 * Moves a joined file into its case.
	 *
	 * @var DocumentJoinHomingInterface&MockObject
	 */
	private DocumentJoinHomingInterface&MockObject $homing;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->related = $this->createMock(originalClassName: ZrcRelatedCases::class);
		$this->links   = $this->createMock(originalClassName: ZrcDocumentLinkSync::class);
		$this->status  = $this->createMock(originalClassName: ZrcStatusEffectsInterface::class);
		$this->homing  = $this->createMock(originalClassName: DocumentJoinHomingInterface::class);
	}//end setUp()

	/**
	 * A saved zaak routes the related zaken it was sent, and a refused relation is the answer.
	 *
	 * @return void
	 */
	public function testASavedZaakRoutesItsRelatedCases(): void {
		$refused = new JSONResponse(data: ['code' => 'invalid'], statusCode: 400);
		$this->related->expects($this->once())->method('applyInboundRelevanteAndereCases')
			->with('z-1', ['relevanteAndereZaken' => ['x']])
			->willReturn($refused);
		$this->status->expects($this->never())->method('applyStatusEffect');

		$this->assertSame(
			expected: $refused,
			actual: $this->effects()->afterSave(create: $this->createRun(resource: 'zaken'), objectUuid: 'z-1', objectData: [])
		);
	}//end testASavedZaakRoutesItsRelatedCases()

	/**
	 * A saved status applies its effect with the saved object; a resultaat its result effect; a rol nothing.
	 *
	 * @return void
	 */
	public function testAStatusAndAResultApplyTheirEffect(): void {
		$this->status->expects($this->once())->method('applyStatusEffect')
			->with(['relevanteAndereZaken' => ['x']], ['id' => 's-1']);
		$this->status->expects($this->once())->method('applyResultEffect')->with(['relevanteAndereZaken' => ['x']]);
		$this->related->expects($this->never())->method('applyInboundRelevanteAndereCases');

		$status = $this->createRun(resource: 'statussen');
		$this->assertNull(actual: $this->effects()->afterSave(create: $status, objectUuid: 's-1', objectData: ['id' => 's-1']));
		$this->assertNull(actual: $this->effects()->afterSave(create: $this->createRun(resource: 'resultaten'), objectUuid: 'r-1', objectData: []));
		$this->assertNull(actual: $this->effects()->afterSave(create: $this->createRun(resource: 'rollen'), objectUuid: 'o-1', objectData: []));
	}//end testAStatusAndAResultApplyTheirEffect()

	/**
	 * A created join gets its DRC link first, then its file homed in the case; a zaak answers its related zaken.
	 *
	 * @return void
	 */
	public function testAJoinIsLinkedThenHomed(): void {
		$order = [];
		$this->links->expects($this->once())->method('syncCreateObjectInformatieObject')
			->with('https://h/zaken/z-1', 'https://h/io/1')
			->willReturnCallback(function () use (&$order): void {
				$order[] = 'link';
			});
		$this->homing->expects($this->once())->method('home')
			->with('https://h/zaken/z-1', 'https://h/io/1')
			->willReturnCallback(function () use (&$order): bool {
				$order[] = 'home';
				return true;
			});
		$this->related->method('buildRelevanteAndereCases')->with(['url' => 'z'])->willReturn(['r']);

		$this->effects()->linkJoin(caseUrl: 'https://h/zaken/z-1', ioUrl: 'https://h/io/1');

		$this->assertSame(expected: ['link', 'home'], actual: $order);
		$this->assertSame(expected: ['r'], actual: $this->effects()->relatedOf(mapped: ['url' => 'z']));
	}//end testAJoinIsLinkedThenHomed()

	/**
	 * A create run for a resource, its body as sent naming one related zaak.
	 *
	 * @param string $resource The resource.
	 *
	 * @return ZrcCreateRun
	 */
	private function createRun(string $resource): ZrcCreateRun {
		return new ZrcCreateRun(resource: $resource, mappingConfig: [], originalBody: ['relevanteAndereZaken' => ['x']], body: []);
	}//end createRun()

	/**
	 * The effects over this test's collaborators.
	 *
	 * @return ZrcCreateEffects
	 */
	private function effects(): ZrcCreateEffects {
		return new ZrcCreateEffects(
			relatedCases: $this->related,
			documentLinks: $this->links,
			statusEffects: $this->status,
			joinHoming: $this->homing
		);
	}//end effects()
}//end class
