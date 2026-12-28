<?php

/**
 * Unit test for ContractBindings.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IContainer;
use Psr\Container\ContainerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every Kernel contract is aliased once, to a class that implements it.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ContractBindings::class)]
class ContractBindingsTest extends TestCase {

	/**
	 * One registration pass aliases every contract exactly once, to its implementation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testEveryContractIsAliasedOnceToItsImplementation(): void {
		$aliases = [];
		(new ContractBindings())->bind(container: $this->recordingContainer(aliases: $aliases));

		$this->assertNotEmpty(actual: $aliases, message: 'the contracts are bound');

		$contracts = array_column(array: $aliases, column_key: 0);
		$this->assertSame(
			expected: array_values(array: array_unique(array: $contracts)),
			actual: $contracts,
			message: 'no contract is bound twice'
		);

		foreach ($aliases as [$contract, $implementation]) {
			$this->assertTrue(
				condition: interface_exists(interface: $contract),
				message: $contract . ' is an interface'
			);
			$this->assertTrue(
				condition: is_a(object_or_class: $implementation, class: $contract, allow_string: true),
				message: $implementation . ' implements ' . $contract
			);
		}
	}//end testEveryContractIsAliasedOnceToItsImplementation()

	/**
	 * Nothing is bound until a contract is loaded; then everything, once.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function testTheContractsAreBoundWhenTheFirstOneIsLoaded(): void {
		$aliases = [];
		(new ContractBindings())->bindOnFirstUse(container: $this->recordingContainer(aliases: $aliases));

		// A class outside the contracts leaves the binding alone.
		class_exists(class: 'OCA\\Dossiq\\Service\\NoSuchServiceForContractBindingsTest');
		$this->assertSame(expected: [], actual: $aliases, message: 'nothing is bound before a contract is loaded');

		// Names that do not exist still pass through every autoloader, so the watcher sees them.
		interface_exists(interface: ContractBindings::CONTRACT_NAMESPACE . 'NoSuchContractForContractBindingsTest');
		$bound = count(value: $aliases);
		$this->assertGreaterThan(expected: 400, actual: $bound, message: 'the first contract binds every contract');

		interface_exists(interface: ContractBindings::CONTRACT_NAMESPACE . 'AnotherMissingContractForContractBindingsTest');
		$this->assertSame(expected: $bound, actual: count(value: $aliases), message: 'the watcher binds once and steps aside');
	}//end testTheContractsAreBoundWhenTheFirstOneIsLoaded()

	/**
	 * No code asks the server container for a contract by name.
	 *
	 * That is the one lookup that does not fall back into dossiq's container,
	 * so on a request where no contract was loaded yet it would find no alias.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function testNoCodeAsksTheServerContainerForAContract(): void {
		$offenders = [];
		$files     = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib'));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents(filename: $file->getPathname());
			preg_match_all(
				pattern: '/^use OCA\\\\Dossiq\\\\Kernel\\\\Contracts\\\\(\\w+)(?: as (\\w+))?;/m',
				subject: $source,
				matches: $uses,
				flags: PREG_SET_ORDER
			);
			$names = ['(?:\\\\?OCA\\\\Dossiq\\\\Kernel\\\\Contracts\\\\\\w+)'];
			foreach ($uses as $use) {
				$name = $use[1];
				if (($use[2] ?? '') !== '') {
					$name = $use[2];
				}

				$names[] = preg_quote(str: $name, delimiter: '/');
			}

			$pattern = '/Server::get\\(\\s*(?:' . implode(separator: '|', array: $names) . ')::class'
				. '|Server::get\\(\\s*[\'"]OCA\\\\{1,2}Dossiq\\\\{1,2}Kernel\\\\{1,2}Contracts/';
			if (preg_match(pattern: $pattern, subject: $source) === 1) {
				$offenders[] = $file->getPathname();
			}
		}

		$this->assertSame(expected: [], actual: $offenders, message: 'resolve a Kernel contract by autowiring or dossiq\'s own container');
	}//end testNoCodeAsksTheServerContainerForAContract()

	/**
	 * A container that takes no aliases gets them through the context, at once.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function testAContainerWithoutAliasesGetsThemThroughTheContext(): void {
		$aliases = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			callback: function (string $alias, string $target) use (&$aliases): void {
				$aliases[] = [$alias, $target];
			}
		);

		(new ContractBindings())->register(context: $context, container: $this->createMock(originalClassName: ContainerInterface::class));

		$this->assertGreaterThan(expected: 400, actual: count(value: $aliases), message: 'every contract is bound through the context');
	}//end testAContainerWithoutAliasesGetsThemThroughTheContext()

	/**
	 * A container that takes aliases gets them on first use, never through
	 * the context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function testAContainerWithAliasesIsBoundOnFirstUseNotThroughTheContext(): void {
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->never())->method('registerServiceAlias');
		$aliases = [];

		(new ContractBindings())->register(context: $context, container: $this->recordingContainer(aliases: $aliases));
		$this->assertSame(expected: [], actual: $aliases, message: 'nothing is bound before a contract is loaded');

		interface_exists(interface: ContractBindings::CONTRACT_NAMESPACE . 'RegisteredMissingContractForContractBindingsTest');
		$this->assertGreaterThan(expected: 400, actual: count(value: $aliases), message: 'the first contract binds every contract into the container');
	}//end testAContainerWithAliasesIsBoundOnFirstUseNotThroughTheContext()

	/**
	 * A container that records every alias written into it.
	 *
	 * @param array<int, array{0: string, 1: string}> $aliases The recorded aliases.
	 *
	 * @return IContainer
	 */
	private function recordingContainer(array &$aliases): IContainer {
		$container = $this->createMock(originalClassName: IContainer::class);
		$container->method('registerAlias')->willReturnCallback(
			callback: function (string $alias, string $target) use (&$aliases): void {
				$aliases[] = [$alias, $target];
			}
		);
		return $container;
	}//end recordingContainer()
}//end class
