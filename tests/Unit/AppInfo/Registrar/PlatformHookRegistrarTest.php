<?php

/**
 * The setup checks and the unified search provider are registered.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo\Registrar;

use OCA\Dossiq\AppInfo\Registrar\BootRegistrar;
use OCA\Dossiq\AppInfo\Registrar\PlatformHookRegistrar;
use OCA\Dossiq\Search\CaseSearchProvider;
use OCA\Dossiq\Service\Map\MapLayerHosts;
use OCA\Dossiq\SetupCheck\ApiConsumerUserCheck;
use OCA\Dossiq\SetupCheck\BackgroundServiceAccountCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\Security\IContentSecurityPolicyManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Listener\Registrar\PreSaveBlock;

#[CoversClass(\OCA\Dossiq\AppInfo\Registrar\PlatformHookRegistrar::class)]
#[CoversClass(\OCA\Dossiq\AppInfo\Registrar\BootRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\FilteredSubscription::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\MapCspRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CasePriorityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class PlatformHookRegistrarTest extends TestCase {

	/**
	 * Both setup checks and the case search provider are registered.
	 *
	 * @return void
	 */
	public function testSetupChecksAndSearchProviderAreRegistered(): void {
		$checks  = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerSetupCheck')->willReturnCallback(
			static function (string $class) use (&$checks): void {
				$checks[] = $class;
			}
		);
		$context->expects($this->once())->method('registerSearchProvider')->with(CaseSearchProvider::class);

		(new PlatformHookRegistrar())->register(context: $context);

		$this->assertSame(expected: [BackgroundServiceAccountCheck::class, ApiConsumerUserCheck::class], actual: $checks);
	}//end testSetupChecksAndSearchProviderAreRegistered()

	/**
	 * Boot subscribes the objection listeners and the map policy, and reads
	 * neither the CSP manager nor the map layer hosts: a request that builds no
	 * page must not pay for them.
	 *
	 * @return void
	 */
	public function testBootRunsTheObjectionAndMapRegistrars(): void {
		$asked  = [];
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			function (string $id) use (&$asked): object {
				$asked[] = $id;
				if ($id === LoggerInterface::class) {
					return $this->createMock(originalClassName: LoggerInterface::class);
				}

				throw new RuntimeException('not registered');
			}
		);

		$proxyLoaded = class_exists('\\OCA\\OpenRegister\\Event\\ObjectEventSubscription');
		$dispatcher  = $this->createMock(originalClassName: IEventDispatcher::class);
		$takesPriority = $proxyLoaded === true
			&& in_array('priority', array_map(static fn (\ReflectionParameter $p): string => $p->getName(), (new \ReflectionMethod('\\OCA\\OpenRegister\\Event\\ObjectEventSubscription', 'subscribe'))->getParameters()), true);
		// Without OpenRegister: the 7 narrowed listeners fall back (the role handover also on delete), and so do the
		// 17 prioritised case listeners: the receipt dates on create and update,
		// the deadline chain (inherited, anchored,
		// term note and handler name on create and update, the term deadline on
		// update, the planned end on create) and the derivations (priority and
		// markers on create and update, the derived status on update).
		$plain = ($proxyLoaded === true ? 0 : 7) + ($takesPriority === true ? 0 : 17);
		// The pre-save block is plain unless the slot stops on propagation and takes a priority.
		$slotStops = $takesPriority === true && defined('OCA\\OpenRegister\\Event\\ObjectEventSubscription::STOPS_ON_PROPAGATION') === true;
		$plain    += ($slotStops === true ? 0 : array_sum(array_map(static fn (array $entry): int => count($entry[1]), PreSaveBlock::ENTRIES)));
		$dispatcher->expects($this->exactly(count: $plain))->method('addServiceListener');
		$dispatcher->expects($this->once())->method('addListener')
			->with(AddContentSecurityPolicyEvent::class, $this->isType('callable'));

		(new BootRegistrar())->boot(dispatcher: $dispatcher, server: $server);

		$this->assertNotContains(needle: IContentSecurityPolicyManager::class, haystack: $asked);
		$this->assertNotContains(needle: MapLayerHosts::class, haystack: $asked);
	}//end testBootRunsTheObjectionAndMapRegistrars()
}//end class
