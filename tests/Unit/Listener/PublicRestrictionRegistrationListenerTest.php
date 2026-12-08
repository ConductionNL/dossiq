<?php

/**
 * Tests for PublicRestrictionRegistrationListener.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 * @spec openspec/specs/public-restriction-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\PublicRestrictionRegistrationListener;
use OCA\Dossiq\Service\Cases\PublicRestrictionRequests;
use OCA\Integriq\Event\GatewayDeliveryRequestedEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A decision on a case type that declares a public-law restriction is handed to integriq.
 *
 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
 */
class PublicRestrictionRegistrationListenerTest extends TestCase {

	/**
	 * The requests dispatched to integriq.
	 *
	 * @var array<int, GatewayDeliveryRequestedEvent>
	 */
	private array $dispatched = [];

	/**
	 * Build the listener over a case of a case type declaring $restrictionType.
	 *
	 * @param string                           $restrictionType The case type's declaration.
	 * @param array<int, array<string, mixed>> $locations       The case's locations.
	 * @param LoggerInterface|null             $logger          The logger.
	 * @param array<string, mixed>|null        $delivery        What integriq answers, null for no answer.
	 *
	 * @return PublicRestrictionRegistrationListener
	 */
	private function listener(
		string $restrictionType,
		array $locations,
		?LoggerInterface $logger = null,
		?array $delivery = ['delivered' => true, 'identifier' => 'kad-1'],
	): PublicRestrictionRegistrationListener {
		$resolver = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$resolver->method('resolveFromPayload')->willReturnCallback(
			static fn (array $payload): string => (string)($payload['@self']['schema'] ?? '')
		);

		$cases = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->willReturnCallback(
			static fn (string $caseUuid): ?array => ['case-1' => ['id' => 'case-1', 'caseType' => 'ct-1']][$caseUuid] ?? null
		);
		$cases->method('loadCaseType')->with('ct-1')->willReturn(['id' => 'ct-1', 'publicRestrictionType' => $restrictionType]);

		$registry = $this->createMock(originalClassName: ConfiguredRegistryServiceInterface::class);
		$registry->method('list')->with('location_schema', ['case' => 'case-1'])->willReturn($locations);

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (GatewayDeliveryRequestedEvent $event) use ($delivery): void {
				if ($delivery !== null) {
					$event->setDelivery(delivery: $delivery);
				}

				$this->dispatched[] = $event;
			}
		);

		return new PublicRestrictionRegistrationListener(
			slugResolver: $resolver,
			requests: new PublicRestrictionRequests(cases: $cases, registry: $registry),
			dispatcher: $dispatcher,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * A created object event for a record in a schema.
	 *
	 * @param array<string, mixed> $record The fields.
	 * @param string               $schema The schema slug.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function created(array $record, string $schema = 'decision'): ObjectCreatedEvent {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(array_merge(['@self' => ['id' => 'dec-1', 'schema' => $schema]], $record));

		return new ObjectCreatedEvent(object: $entity);
	}//end created()

	/**
	 * One request per distinct BAG address, shaped for the wkpb gateway.
	 *
	 * @spec openspec/specs/public-restriction-registration/spec.md#scenario-a-decision-on-a-restriction-declaring-case-type-is-handed-over
	 *
	 * @return void
	 */
	public function testADecisionIsHandedOverOncePerAddress(): void {
		$listener = $this->listener(
			restrictionType: 'Last onder dwangsom',
			locations: [
				['addressDesignationId' => '0363200000123456'],
				['addressDesignationId' => '0363200000123456'],
				['addressDesignationId' => ''],
				['addressDesignationId' => '0363200000654321'],
			]
		);

		$listener->handle(event: $this->created(record: ['id' => 'dec-1', 'case' => 'case-1', 'decisionDate' => '2026-12-08']));

		self::assertCount(expectedCount: 2, haystack: $this->dispatched);
		self::assertSame(expected: 'wkpb', actual: $this->dispatched[0]->getGatewayId());
		self::assertSame(expected: 'dossiq', actual: $this->dispatched[0]->getSourceApp());
		self::assertSame(
			expected: [
				'propertyReference' => '0363200000123456',
				'restriction' => [
					'restrictionType'   => 'Last onder dwangsom',
					'decisionDate'      => '2026-12-08',
					'decisionReference' => 'dec-1',
				],
			],
			actual: $this->dispatched[0]->getRequest()
		);
		self::assertSame(expected: '0363200000654321', actual: $this->dispatched[1]->getRequest()['propertyReference']);
	}//end testADecisionIsHandedOverOncePerAddress()

	/**
	 * A case type without a declaration hands nothing over.
	 *
	 * @spec openspec/specs/public-restriction-registration/spec.md#scenario-a-case-type-without-a-restriction-hands-nothing-over
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutARestrictionHandsNothingOver(): void {
		$listener = $this->listener(restrictionType: '', locations: [['addressDesignationId' => '0363200000123456']]);

		$listener->handle(event: $this->created(record: ['id' => 'dec-1', 'case' => 'case-1', 'decisionDate' => '2026-12-08']));

		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testACaseTypeWithoutARestrictionHandsNothingOver()

	/**
	 * Only a decision is handed over, not another record on the case.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsIgnored(): void {
		$listener = $this->listener(restrictionType: 'Bestuursdwang', locations: [['addressDesignationId' => '0363200000123456']]);

		$listener->handle(event: $this->created(record: ['id' => 'n-1', 'case' => 'case-1'], schema: 'note'));

		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testAnotherSchemaIsIgnored()

	/**
	 * A case without a BAG address hands nothing over and says why.
	 *
	 * @return void
	 */
	public function testACaseWithoutAnAddressIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains(string: 'no BAG address'));
		$listener = $this->listener(restrictionType: 'Bestuursdwang', locations: [['addressDesignationId' => '']], logger: $logger);

		$listener->handle(event: $this->created(record: ['id' => 'dec-1', 'case' => 'case-1', 'decisionDate' => '2026-12-08']));

		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testACaseWithoutAnAddressIsLogged()

	/**
	 * A request integriq does not answer is logged as not registered.
	 *
	 * @return void
	 */
	public function testAnUnansweredRequestIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains(string: 'was not registered'),
			self::callback(callback: static fn (array $context): bool => $context['reason'] === 'integriq did not answer')
		);
		$listener = $this->listener(
			restrictionType: 'Bestuursdwang',
			locations: [['addressDesignationId' => '0363200000123456']],
			logger: $logger,
			delivery: null
		);

		$listener->handle(event: $this->created(record: ['id' => 'dec-1', 'case' => 'case-1', 'decisionDate' => '2026-12-08']));

		self::assertCount(expectedCount: 1, haystack: $this->dispatched);
	}//end testAnUnansweredRequestIsLogged()

	/**
	 * A failing read never blocks the decision's save.
	 *
	 * @return void
	 */
	public function testAFailingReadIsSwallowed(): void {
		$resolver = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$resolver->method('resolveFromPayload')->willReturn('decision');
		$cases = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		$listener = new PublicRestrictionRegistrationListener(
			slugResolver: $resolver,
			requests: new PublicRestrictionRequests(
				cases: $cases,
				registry: $this->createMock(originalClassName: ConfiguredRegistryServiceInterface::class)
			),
			dispatcher: $this->createMock(originalClassName: IEventDispatcher::class),
			logger: $logger
		);
		$listener->handle(event: $this->created(record: ['id' => 'dec-1', 'case' => 'case-1']));

		self::addToAssertionCount(count: 1);
	}//end testAFailingReadIsSwallowed()
}//end class
