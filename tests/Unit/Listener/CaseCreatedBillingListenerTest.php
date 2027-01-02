<?php

/**
 * The case-created billing listener adds one `case_created` event per created case.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\CaseCreatedBillingListener;
use OCA\Dossiq\Service\Support\AfterCommit;
use OCA\Dossiq\Service\TenantBillingService;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A created case adds a `case_created` billing event; nothing else does.
 */
class CaseCreatedBillingListenerTest extends TestCase {

	/**
	 * Runs the work at once, as a committed write does.
	 *
	 * @return AfterCommit
	 */
	private function immediate(): AfterCommit {
		return new class extends AfterCommit {
			/**
			 * Run the work.
			 *
			 * @param callable $work The work.
			 *
			 * @return void
			 */
			public function run(callable $work): void {
				$work();
			}
		};
	}

	/**
	 * A created object of the given schema slug, in the given organisation.
	 *
	 * @param string $slug         The schema slug the resolver answers.
	 * @param string $organisation The organisation of the object.
	 * @param bool   $fails        Whether the store throws.
	 *
	 * @return array<int, mixed> The listener, the event, the emitted events and the logger.
	 */
	private function build(string $slug, string $organisation, bool $fails = false): array {
		$emitted = new \ArrayObject();
		$billing = $this->createStub(TenantBillingService::class);
		$billing->method('emitEvent')->willReturnCallback(
			static function (string $tenantId, string $eventType, array $amount = []) use ($emitted, $fails): ?array {
				$emitted[] = [$tenantId, $eventType];
				if ($fails === true) {
					throw new RuntimeException('store down');
				}

				return [];
			}
		);
		$slugs = $this->createStub(ObjectSchemaSlugResolverInterface::class);
		$slugs->method('resolveFromPayload')->willReturn($slug);
		$logger = $this->createStub(LoggerInterface::class);
		if ($fails === true) {
			$logger = $this->createMock(LoggerInterface::class);
		}


		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setObject(['title' => 'A case', 'organisation' => $organisation]);

		$listener = new CaseCreatedBillingListener(
			billing: $billing,
			slugResolver: $slugs,
			logger: $logger,
			afterCommit: $this->immediate(),
		);

		return [$listener, new ObjectCreatedEvent($entity), $emitted, $logger];
	}

	/**
	 * A created case adds one `case_created` event for its tenant.
	 *
	 * @return void
	 */
	public function testACreatedCaseAddsOneCaseCreatedEvent(): void {
		[$listener, $event, $emitted] = $this->build(slug: 'case', organisation: 'tenant-7');
		$listener->handle($event);

		$this->assertSame(expected: [['tenant-7', 'case_created']], actual: $emitted->getArrayCopy());
	}

	/**
	 * An object that is not a case adds nothing.
	 *
	 * @return void
	 */
	public function testAnObjectThatIsNotACaseAddsNothing(): void {
		[$listener, $event, $emitted] = $this->build(slug: 'task', organisation: 'tenant-7');
		$listener->handle($event);

		$this->assertSame(expected: [], actual: $emitted->getArrayCopy());
	}

	/**
	 * A case with no organisation has no tenant to bill, so nothing is added.
	 *
	 * @return void
	 */
	public function testACaseWithNoTenantAddsNothing(): void {
		[$listener, $event, $emitted] = $this->build(slug: 'case', organisation: '');
		$listener->handle($event);

		$this->assertSame(expected: [], actual: $emitted->getArrayCopy());
	}

	/**
	 * An update is not a create, so nothing is added.
	 *
	 * @return void
	 */
	public function testAnUpdateAddsNothing(): void {
		[$listener, , $emitted] = $this->build(slug: 'case', organisation: 'tenant-7');
		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$listener->handle(new ObjectUpdatedEvent($entity, $entity));

		$this->assertSame(expected: [], actual: $emitted->getArrayCopy());
	}

	/**
	 * A store that fails is logged and never reaches the case's create.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsLoggedAndNotThrown(): void {
		[$listener, $event, $emitted, $logger] = $this->build(slug: 'case', organisation: 'tenant-7', fails: true);
		$logger->expects($this->once())->method('warning');
		$listener->handle($event);

		$this->assertSame(expected: [['tenant-7', 'case_created']], actual: $emitted->getArrayCopy());
	}

	/**
	 * Nothing is written inside the case's own write; the commit adds the event once.
	 *
	 * @return void
	 */
	public function testTheEventWaitsForTheCommit(): void {
		$emitted = [];
		$billing = $this->createStub(TenantBillingService::class);
		$billing->method('emitEvent')->willReturnCallback(
			static function (string $tenantId, string $eventType) use (&$emitted): ?array {
				$emitted[] = $tenantId . ':' . $eventType;
				return [];
			}
		);
		$slugs = $this->createStub(ObjectSchemaSlugResolverInterface::class);
		$slugs->method('resolveFromPayload')->willReturn('case');
		$afterCommit = new class extends AfterCommit {
			/**
			 * The work waiting for the commit.
			 *
			 * @var array<int, callable>
			 */
			public array $held = [];

			/**
			 * Hold the work.
			 *
			 * @param callable $work The work.
			 *
			 * @return void
			 */
			public function run(callable $work): void {
				$this->held[] = $work;
			}
		};
		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setObject(['title' => 'A case', 'organisation' => 'tenant-7']);

		(new CaseCreatedBillingListener(
			billing: $billing,
			slugResolver: $slugs,
			logger: $this->createStub(LoggerInterface::class),
			afterCommit: $afterCommit,
		))->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: [], actual: $emitted);
		($afterCommit->held[0])();
		$this->assertSame(expected: ['tenant-7:case_created'], actual: $emitted);
	}
}//end class
