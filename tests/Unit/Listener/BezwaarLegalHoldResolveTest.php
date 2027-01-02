<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\Dossiq\Listener\CaseLegalHoldListener;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A legal hold that cannot be applied, because the case or an OpenRegister
 * collaborator cannot be resolved, is never silent and places nothing.
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseLegalHoldListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\EventObjectPayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\PublicationSources::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Support\OptionalService::class)]
class BezwaarLegalHoldResolveTest extends TestCase {

	/**
	 * @var array<int, string> Every hold call and warning, in order.
	 */
	public array $calls = [];

	/**
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testACaseTheMapperCannotReadIsLoggedAndNotHeld(): void {
		$this->declareOpenRegisterClasses();

		$this->created(container: $this->container(mapper: new class {
			public function findObject(MagicIdentifierFind $find, ?object $table = null, bool $_rbac = true, bool $_multitenancy = true): ?object {
				throw new RuntimeException('mapper down');
			}
		}));

		$this->assertSame(
			[
				'warning Dossiq legal-hold: could not resolve case object {"app":"dossiq","caseId":"case-1","error":"mapper down"}',
				'warning Dossiq legal-hold: NOT applied, collaborator or case unresolved {"app":"dossiq","caseId":"case-1","place":true,"haveService":true,"haveCaseObject":false}',
			],
			$this->calls
		);
	}//end testACaseTheMapperCannotReadIsLoggedAndNotHeld()

	/**
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testACollaboratorTheContainerCannotGiveLeavesTheHoldUnapplied(): void {
		$this->declareOpenRegisterClasses();

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('not registered'));
		$this->created(container: $failing);

		$notAnObject = $this->createMock(ContainerInterface::class);
		$notAnObject->method('get')->willReturn('LegalHoldService');
		$this->created(container: $notAnObject);

		$unapplied = 'warning Dossiq legal-hold: NOT applied, collaborator or case unresolved {"app":"dossiq","caseId":"case-1","place":true,"haveService":false,"haveCaseObject":false}';
		$this->assertSame([$unapplied, $unapplied], $this->calls);
	}//end testACollaboratorTheContainerCannotGiveLeavesTheHoldUnapplied()

	/**
	 * Declare the two OpenRegister classes the listener checks for, in this process only.
	 *
	 * @return void
	 */
	/**
	 * A decision on an objection names its proceeding in `bezwaar`, the
	 * schema's required reference; that is what releases the hold the
	 * proceeding placed on the case (found live 29 Nov 2026: the listener
	 * read `objectionProceeding`, which no decision carries, so the hold
	 * stayed on for good).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
	 */
	public function testADecisionNamingItsBezwaarReleasesTheHold(): void {
		$this->declareOpenRegisterClasses();

		$objection = new ObjectEntity();
		$objection->setObject(object: ['case' => 'case-1']);
		// The listener calls find() with named arguments, so the stand-in
		// carries the mapper's own parameter names.
		$mapper = new class($objection) {
			/**
			 * Hold the objection every lookup answers.
			 *
			 * @param ObjectEntity $objection The proceeding.
			 */
			public function __construct(private readonly ObjectEntity $objection) {
			}

			/**
			 * Answer the proceeding, and the case behind it, for any identifier.
			 *
			 * @param MagicIdentifierFind $find The lookup.
			 * @param object|null $table Unused.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return ObjectEntity The proceeding.
			 */
			public function findObject(MagicIdentifierFind $find, ?object $table = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				return $this->objection;
			}
		};

		$container = $this->container(mapper: $mapper, active: true);

		$resolver = $this->createMock(ObjectSchemaSlugResolver::class);
		$resolver->method('resolveFromPayload')->willReturn('objectionDecision');
		$decision = new ObjectEntity();
		$decision->setObject(object: ['bezwaar' => 'proceeding-1', 'dispositionType' => 'dismissed']);

		$listener = new CaseLegalHoldListener(
			container: $container,
			slugResolver: $resolver,
			logger: $this->createMock(LoggerInterface::class)
		);
		$listener->handle(event: new ObjectCreatedEvent($decision));

		$this->assertSame(expected: ['has', 'release'], actual: $this->calls);
	}//end testADecisionNamingItsBezwaarReleasesTheHold()

	private function declareOpenRegisterClasses(): void {
		if (class_exists('OCA\\OpenRegister\\Service\\Archival\\LegalHoldService') === false) {
			eval('namespace OCA\\OpenRegister\\Service\\Archival; class LegalHoldService {}');
		}

		if (class_exists('OCA\\OpenRegister\\Db\\MagicMapper') === false) {
			eval('namespace OCA\\OpenRegister\\Db; class MagicMapper {}');
		}
	}//end declareOpenRegisterClasses()

	/**
	 * A container whose hold service records calls and whose mapper is the given one.
	 *
	 * @param object $mapper The object mapper.
	 * @param bool   $active Whether the case already carries a hold.
	 *
	 * @return ContainerInterface
	 */
	private function container(object $mapper, bool $active=false): ContainerInterface {
		$holds = new class($this, $active) {
			/**
			 * Keep the test that collects the calls and the hold state.
			 *
			 * @param BezwaarLegalHoldResolveTest $test   The test collecting the calls.
			 * @param bool                        $active Whether the case already carries a hold.
			 */
			public function __construct(private readonly BezwaarLegalHoldResolveTest $test, private readonly bool $active) {
			}

			public function hasActiveHold(object $object): bool {
				$this->test->calls[] = 'has';
				return $this->active;
			}

			public function placeHold(object $object, object $order): void {
				$this->test->calls[] = 'place';
			}

			public function releaseHold(object $object, object $order): void {
				$this->test->calls[] = 'release';
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => (str_ends_with($id, 'LegalHoldService') === true) ? $holds : $mapper
		);

		return $container;
	}//end container()

	/**
	 * Handle a created objection on case-1.
	 *
	 * @param ContainerInterface $container Where the OpenRegister collaborators come from.
	 *
	 * @return void
	 */
	private function created(ContainerInterface $container): void {
		$resolver = $this->createMock(ObjectSchemaSlugResolver::class);
		$resolver->method('resolveFromPayload')->willReturn('objection');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->calls[] = 'warning ' . $message . ' ' . json_encode($context);
			}
		);

		$entity = new ObjectEntity();
		$entity->setObject(['case' => 'case-1']);
		(new CaseLegalHoldListener(container: $container, slugResolver: $resolver, logger: $logger))->handle(new ObjectCreatedEvent($entity));
	}//end created()
}//end class
