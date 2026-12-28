<?php

/**
 * WiringRegistrar and ComponentContractRegistrar Unit Tests
 *
 * Each composite makes exactly the registrations its registrars make when run
 * one by one, in the order Application::register() ran them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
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

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\AppInfo\Registrar\ComponentContractRegistrar;
use OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar;
use OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar;
use OCA\Dossiq\AppInfo\Registrar\WiringRegistrar;
use OCA\Dossiq\Contribution\ContributionContractRegistrar;
use OCA\Dossiq\Integration\IntegrationContractRegistrar;
use OCA\Dossiq\Lifecycle\LifecycleRegistrar;
use OCA\Dossiq\Listener\Registrar\ListenerRegistrar;
use OCA\Dossiq\Notification\NotificationContractRegistrar;
use OCA\Dossiq\Portal\PortalContractRegistrar;
use OCA\Dossiq\Review\ReviewContractRegistrar;
use OCA\Dossiq\Service\Registrar\ServiceRegistrar;
use OCA\Dossiq\Disclosure\DisclosureContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Contribution\ContributionContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Integration\IntegrationContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Notification\NotificationContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalResidentActsContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewPlanContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\DashboardWidgetList::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\LifecycleRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\BulkActionRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CasePriorityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TermTimerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Middleware\MiddlewareRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Repair\RepairPortRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\AppHostRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\BespokeServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\BrkRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ExternalRegisterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\MailIntakeRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\WozRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
#[CoversClass(\OCA\Dossiq\AppInfo\Registrar\WiringRegistrar::class)]
#[CoversClass(\OCA\Dossiq\AppInfo\Registrar\ComponentContractRegistrar::class)]
final class WiringRegistrarTest extends TestCase {

	/**
	 * The contract composite registers what the six component registrars and the two document registrars register, in order.
	 *
	 * @return void
	 */
	public function testTheContractCompositeRunsTheSixInOrder(): void {
		$direct = $this->recording();
		foreach ([new ContributionContractRegistrar(), new IntegrationContractRegistrar(), new NotificationContractRegistrar()] as $registrar) {
			$registrar->register(context: $direct['context']);
		}

		foreach ([new PortalContractRegistrar(), new ReviewContractRegistrar(), new DisclosureContractRegistrar()] as $registrar) {
			$registrar->register(context: $direct['context']);
		}

		foreach ([new DocumentCollectionContractRegistrar(), new DocumentDeliveryContractRegistrar()] as $registrar) {
			$registrar->register(context: $direct['context']);
		}

		$composite = $this->recording();
		(new ComponentContractRegistrar())->register(context: $composite['context']);

		$this->assertNotSame(expected: [], actual: $direct['calls']->getArrayCopy());
		$this->assertSame(expected: $direct['calls']->getArrayCopy(), actual: $composite['calls']->getArrayCopy());
	}//end testTheContractCompositeRunsTheSixInOrder()

	/**
	 * The wiring composite registers what the lifecycle, service, contract and listener registrars register, in order.
	 *
	 * @return void
	 */
	public function testTheWiringCompositeRunsTheFourInOrder(): void {
		$direct = $this->recording();
		(new LifecycleRegistrar())->register(context: $direct['context']);
		(new ServiceRegistrar())->register(context: $direct['context']);
		(new ComponentContractRegistrar())->register(context: $direct['context']);
		(new ListenerRegistrar())->register(context: $direct['context']);

		$composite = $this->recording();
		(new WiringRegistrar())->register(context: $composite['context']);

		$this->assertNotSame(expected: [], actual: $direct['calls']->getArrayCopy());
		$this->assertSame(expected: $direct['calls']->getArrayCopy(), actual: $composite['calls']->getArrayCopy());
	}//end testTheWiringCompositeRunsTheFourInOrder()

	/**
	 * A registration context that records every call: the method and its
	 * arguments, a closure recorded as `closure` since two closures are never
	 * the same instance.
	 *
	 * @return array{context: IRegistrationContext, calls: \ArrayObject<int, array<int, mixed>>}
	 */
	private function recording(): array {
		$calls = new \ArrayObject();
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		foreach ((new ReflectionClass(objectOrClass: IRegistrationContext::class))->getMethods() as $method) {
			$name = $method->getName();
			$context->expects($this->any())->method(constraint: $name)->willReturnCallback(
				callback: static function (mixed ...$args) use ($calls, $name): void {
					$recorded = [$name];
					foreach ($args as $arg) {
						if ($arg instanceof \Closure) {
							$arg = 'closure';
						}

						$recorded[] = $arg;
					}

					$calls->append(value: $recorded);
				}
			);
		}

		return ['context' => $context, 'calls' => $calls];
	}//end recording()
}//end class
