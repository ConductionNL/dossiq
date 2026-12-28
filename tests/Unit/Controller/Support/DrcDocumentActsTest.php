<?php

/**
 * Own test for DrcDocumentActs, the holder of the Documenten API's act helpers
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

use OCA\Dossiq\Controller\Support\DocumentReferenceRules;
use OCA\Dossiq\Controller\Support\DrcChunkedUpload;
use OCA\Dossiq\Controller\Support\DrcDocumentActs;
use OCA\Dossiq\Controller\Support\DrcDocumentCreate;
use OCA\Dossiq\Controller\Support\DrcDocumentLocks;
use OCA\Dossiq\Controller\Support\DrcDocumentRemoval;
use OCA\Dossiq\Controller\Support\DrcDocumentUpdate;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Psr\Log\LoggerInterface;

/**
 * The holder builds each helper once, and the helpers share what they shared in the controller.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
final class DrcDocumentActsTest extends TestCase {


	/**
	 * Each accessor answers its own helper, the same instance on every call.
	 *
	 * @return void
	 */
	public function testEachActHasOneHelperBuiltOnce(): void {
		$acts = $this->acts();

		$this->assertInstanceOf(expected: DocumentReferenceRules::class, actual: $acts->referenceRules());
		$this->assertInstanceOf(expected: DrcDocumentLocks::class, actual: $acts->locks());
		$this->assertInstanceOf(expected: DrcDocumentUpdate::class, actual: $acts->update());
		$this->assertInstanceOf(expected: DrcChunkedUpload::class, actual: $acts->chunkedUpload());
		$this->assertInstanceOf(expected: DrcDocumentCreate::class, actual: $acts->create());
		$this->assertInstanceOf(expected: DrcDocumentRemoval::class, actual: $acts->removal());

		$this->assertSame(expected: $acts->locks(), actual: $acts->locks());
		$this->assertSame(expected: $acts->create(), actual: $acts->create());
	}//end testEachActHasOneHelperBuiltOnce()

	/**
	 * The create reads the same upload in parts, and the removal the same reference rules, as the holder answers.
	 *
	 * @return void
	 */
	public function testTheHelpersShareTheirCollaborators(): void {
		$acts = $this->acts();

		$this->assertSame(
			expected: $acts->chunkedUpload(),
			actual: $this->property(object: $acts->create(), name: 'chunkedUpload')
		);
		$this->assertSame(
			expected: $acts->referenceRules(),
			actual: $this->property(object: $acts->removal(), name: 'referenceRules')
		);
		$this->assertSame(
			expected: $this->property(object: $acts->locks(), name: 'objects'),
			actual: $this->property(object: $acts->update(), name: 'objects'),
			message: 'every helper works over the one MappedObjectCalls'
		);
	}//end testTheHelpersShareTheirCollaborators()

	/**
	 * A holder over mocked services.
	 *
	 * @return DrcDocumentActs
	 */
	private function acts(): DrcDocumentActs {
		return new DrcDocumentActs(
			zgwService: $this->createMock(originalClassName: ZgwServiceInterface::class),
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			documents: $this->createMock(originalClassName: ZgwDocumentService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->createMock(originalClassName: OpenRegisterBridge::class)
		);
	}//end acts()

	/**
	 * A private property of a helper.
	 *
	 * @param object $object The helper.
	 * @param string $name   The property name.
	 *
	 * @return mixed
	 */
	private function property(object $object, string $name): mixed {
		return (new ReflectionProperty(class: $object, property: $name))->getValue(object: $object);
	}//end property()
}//end class
