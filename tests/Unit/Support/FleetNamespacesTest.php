<?php

/**
 * Unit test for FleetNamespaces.
 *
 * @category Tests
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use ArrayObject;
use OCA\Dossiq\Support\FleetAppId;
use OCA\Dossiq\Support\FleetNamespaces;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The class names of a renamed fleet app resolve under every namespace it has shipped.
 *
 * @covers \OCA\Dossiq\Support\FleetNamespaces
 */
class FleetNamespacesTest extends TestCase {

	/**
	 * The candidates run newest namespace first, and a leading backslash is dropped.
	 *
	 * @return void
	 *
	 * @spec exclude Infrastructure utility with no feature requirement of its own.
	 */
	public function testCandidatesRunNewestNamespaceFirst(): void {
		$this->assertSame(
			expected: ['OCA\Filinq\Service\PdfService', 'OCA\DocuDesk\Service\PdfService'],
			actual: FleetNamespaces::classCandidates(canonical: 'filinq', relative: '\Service\PdfService')
		);
		$this->assertSame(expected: [], actual: FleetNamespaces::classCandidates(canonical: 'unknown', relative: 'X'));
	}//end testCandidatesRunNewestNamespaceFirst()

	/**
	 * The first candidate that exists wins, and a class that exists nowhere answers null.
	 *
	 * @return void
	 *
	 * @spec exclude Infrastructure utility with no feature requirement of its own.
	 */
	public function testResolveClassAnswersTheClassThatExists(): void {
		$this->assertSame(
			expected: 'OCA\Dossiq\Support\FleetNamespaces',
			actual: FleetNamespaces::resolveClass(canonical: 'dossiq', relative: 'Support\FleetNamespaces')
		);
		$this->assertNull(actual: FleetNamespaces::resolveClass(canonical: 'dossiq', relative: 'Support\NoSuchClass'));
	}//end testResolveClassAnswersTheClassThatExists()

	/**
	 * The service comes from the first candidate the container holds; an absent app answers null.
	 *
	 * @return void
	 *
	 * @spec exclude Infrastructure utility with no feature requirement of its own.
	 */
	public function testGetServiceTriesEachNamespaceUntilTheContainerAnswers(): void {
		$old       = new ArrayObject();
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($old): object {
				if ($id === 'OCA\DocuDesk\Service\PdfService') {
					return $old;
				}

				throw new RuntimeException('not registered');
			}
		);

		$this->assertSame(
			expected: $old,
			actual: FleetNamespaces::getService(container: $container, canonical: 'filinq', relative: 'Service\PdfService')
		);
		$this->assertNull(
			actual: FleetNamespaces::getService(container: $container, canonical: 'filinq', relative: 'Service\Other')
		);
	}//end testGetServiceTriesEachNamespaceUntilTheContainerAnswers()

	/**
	 * A value counts as an instance under the old namespace too, and FleetAppId still answers the same.
	 *
	 * @return void
	 *
	 * @spec exclude Infrastructure utility with no feature requirement of its own.
	 */
	public function testAValueIsAnInstanceUnderAnyCandidateNamespace(): void {
		$this->assertFalse(
			condition: FleetNamespaces::isInstanceOf(value: new ArrayObject(), canonical: 'dossiq', relative: 'Support\FleetNamespaces')
		);
		$this->assertTrue(
			condition: FleetNamespaces::isInstanceOf(
				value: new FleetNamespaces(),
				canonical: 'dossiq',
				relative: 'Support\FleetNamespaces'
			)
		);
		$this->assertSame(
			expected: FleetNamespaces::classCandidates(canonical: 'keepiq', relative: 'Service\Vault'),
			actual: FleetAppId::classCandidates(canonical: 'keepiq', relative: 'Service\Vault')
		);
	}//end testAValueIsAnInstanceUnderAnyCandidateNamespace()
}//end class
