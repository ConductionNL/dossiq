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
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @uses \OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar
 * @uses \OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar
 * @uses \OCA\Dossiq\Contribution\ContributionContractRegistrar
 * @uses \OCA\Dossiq\Disclosure\DisclosureContractRegistrar
 * @uses \OCA\Dossiq\Integration\IntegrationContractRegistrar
 * @uses \OCA\Dossiq\Notification\NotificationContractRegistrar
 * @uses \OCA\Dossiq\Portal\PortalContractRegistrar
 * @uses \OCA\Dossiq\Portal\PortalResidentActsContractRegistrar
 * @uses \OCA\Dossiq\Review\ReviewContractRegistrar
 * @uses \OCA\Dossiq\Review\ReviewPlanContractRegistrar
 * @uses \OCA\Dossiq\AppInfo\OpenRegisterAutoloader
 * @uses \OCA\Dossiq\Dashboard\DashboardWidgetList
 * @uses \OCA\Dossiq\Lifecycle\LifecycleRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\BulkActionRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PrioritisedSubscription
 * @uses \OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CasePriorityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars
 * @uses \OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TermTimerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar
 * @uses \OCA\Dossiq\Middleware\MiddlewareRegistrar
 * @uses \OCA\Dossiq\Repair\RepairPortRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\AppHostRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\BespokeServiceRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\BrkRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\ExternalRegisterRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\MailIntakeRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\ServiceRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\WozRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PreSaveBlock
 */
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
