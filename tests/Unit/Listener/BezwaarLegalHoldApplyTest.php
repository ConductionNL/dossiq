<?php

/**
 * How the legal-hold listener places and releases holds through OpenRegister.
 *
 * OpenRegister's LegalHoldService and MagicMapper are absent from a unit run,
 * and the listener only resolves a class that exists. These tests declare the
 * two classes inside their own process, so no other test sees them, and hand
 * the listener recording fakes through the container.
 *
 * Characterisation written against the unsplit methods and run green on them
 * before they were split.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\Dossiq\Listener\CaseLegalHoldListener;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\CaseLegalHoldListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\EventObjectPayload::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Support\OptionalService::class)]
class BezwaarLegalHoldApplyTest extends TestCase {

	/**
	 * Every call the fakes saw, and every warning, in order.
	 *
	 * @var array<int, string>
	 */
	public array $calls = [];

	/**
	 * Cases that carry an active hold.
	 *
	 * @var array<int, string>
	 */
	public array $held = [];

	/**
	 * Declare the two OpenRegister classes the listener checks for, in this process only.
	 *
	 * @return void
	 */
	private function declareOpenRegisterClasses(): void {
		if (class_exists('OCA\\OpenRegister\\Service\\Archival\\LegalHoldService') === false) {
			eval('namespace OCA\\OpenRegister\\Service\\Archival; class LegalHoldService {}');
		}

		if (class_exists('OCA\\OpenRegister\\Db\\MagicMapper') === false) {
			eval('namespace OCA\\OpenRegister\\Db; class MagicMapper {}');
		}
	}//end declareOpenRegisterClasses()

	/**
	 * Handle one created proceeding.
	 *
	 * @param string               $slug   The schema slug.
	 * @param array<string, mixed> $object  The proceeding's fields.
	 * @param bool                 $updated Whether the proceeding was updated (else created).
	 *
	 * @return void
	 */
	private function created(string $slug, array $object, bool $updated=false): void {
		$test = $this;
		$holds = new class($test) {
			/**
			 * @param BezwaarLegalHoldApplyTest $test The test.
			 */
			public function __construct(private readonly BezwaarLegalHoldApplyTest $test) {
			}//end __construct()

			/**
			 * @param object $object The case.
			 *
			 * @return bool
			 */
			public function hasActiveHold(object $object): bool {
				$this->test->calls[] = 'has ' . $object->id;
				if ($object->id === 'case-boom') {
					throw new \RuntimeException('hold store down');
				}

				return in_array($object->id, $this->test->held, true);
			}

			/**
			 * @param object $object The case.
			 * @param object $order  The order.
			 *
			 * @return void
			 */
			public function placeHold(object $object, object $order): void {
				$this->test->calls[] = 'place ' . $object->id . ': ' . $order->reason;
			}

			/**
			 * @param object $object The case.
			 * @param object $order  The order.
			 *
			 * @return void
			 */
			public function releaseHold(object $object, object $order): void {
				$this->test->calls[] = 'release ' . $object->id . ': ' . $order->reason;
			}
		};
		$mapper = new class($test) {
			/**
			 * @param BezwaarLegalHoldApplyTest $test The test.
			 */
			public function __construct(private readonly BezwaarLegalHoldApplyTest $test) {
			}//end __construct()

			/**
			 * @param MagicIdentifierFind $find The lookup.
			 * @param object|null $table Unused.
			 * @param bool   $_rbac         Unused.
			 * @param bool   $_multitenancy Unused.
			 *
			 * @return object|null
			 */
			public function findObject(MagicIdentifierFind $find, ?object $table = null, bool $_rbac = true, bool $_multitenancy = true): ?object {
				$identifier = (string)$find->identifier;
				$this->test->calls[] = 'find ' . $identifier . ' ' . var_export($_rbac, true) . ' ' . var_export($_multitenancy, true);
				if ($identifier === 'case-missing' || $identifier === 'objection-missing') {
					return null;
				}

				if ($identifier === 'objection-boom') {
					throw new \RuntimeException('mapper down');
				}

				$found = new class {
					/**
					 * @var string
					 */
					public string $id = '';

					/**
					 * @var mixed
					 */
					public mixed $data = [];

					/**
					 * @return mixed
					 */
					public function getObject(): mixed {
						return $this->data;
					}
				};
				$found->id = $identifier;
				$found->data = match ($identifier) {
					'objection-1' => ['case' => 'case-9'],
					'objection-text' => 'not an object',
					default => [],
				};
				return $found;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => (str_ends_with($id, 'LegalHoldService') === true) ? $holds : $mapper
		);

		$resolver = $this->createMock(ObjectSchemaSlugResolver::class);
		$resolver->method('resolveFromPayload')->willReturn($slug);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context=[]): void {
				$this->calls[] = 'warning ' . $message . ' ' . json_encode($context);
			}
		);

		$entity = new ObjectEntity();
		$entity->setObject($object);
		$event = new ObjectCreatedEvent($entity);
		if ($updated === true) {
			$event = new ObjectUpdatedEvent($entity);
		}

		$listener = new CaseLegalHoldListener(container: $container, slugResolver: $resolver, logger: $logger);
		$listener->handle(event: $event);
	}//end created()

	/**
	 * A hold is placed only when none is active, released only when one is, and a failure is logged.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testHoldsArePlacedAndReleasedOnlyWhenTheyChangeSomething(): void {
		$this->declareOpenRegisterClasses();
		$this->held = ['case-2', 'case-3'];

		$this->created(slug: 'objection', object: ['case' => 'case-1']);
		$this->created(slug: 'appeal', object: ['case' => 'case-2']);
		$this->created(slug: 'appealDecision', object: ['case' => 'case-3']);
		$this->created(slug: 'appealDecision', object: ['case' => 'case-4']);
		$this->created(slug: 'objection', object: ['case' => 'case-boom']);
		$this->created(slug: 'objection', object: ['case' => 'case-missing']);

		$this->assertSame(
			[
				'find case-1 false false',
				'has case-1',
				'place case-1: Awb-procedure (objection) geregistreerd — archivering opgeschort',
				'find case-2 false false',
				'has case-2',
				'find case-3 false false',
				'has case-3',
				'release case-3: Awb-procedure (appealDecision) afgehandeld — archivering hervat',
				'find case-4 false false',
				'has case-4',
				'find case-boom false false',
				'has case-boom',
				'warning Dossiq legal-hold: could not apply hold {"app":"dossiq","caseId":"case-boom","place":true,"error":"hold store down"}',
				'find case-missing false false',
				'warning Dossiq legal-hold: NOT applied, collaborator or case unresolved {"app":"dossiq","caseId":"case-missing","place":true,"haveService":true,"haveCaseObject":false}',
			],
			$this->calls
		);
	}//end testHoldsArePlacedAndReleasedOnlyWhenTheyChangeSomething()

	/**
	 * An objection decision releases the hold on the case of its objection, when the objection can be read.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnObjectionDecisionReleasesTheHoldOnItsObjectionsCase(): void {
		$this->declareOpenRegisterClasses();
		$this->held = ['case-9'];

		$this->created(slug: 'objectionDecision', object: ['objectionProceeding' => 'objection-1']);
		$this->created(slug: 'objectionDecision', object: ['objectionProceeding' => 'objection-missing']);
		$this->created(slug: 'objectionDecision', object: ['objectionProceeding' => 'objection-text']);
		$this->created(slug: 'objectionDecision', object: ['objectionProceeding' => 'objection-2']);
		$this->created(slug: 'objectionDecision', object: ['objectionProceeding' => 'objection-boom']);

		$this->assertSame(
			[
				'find objection-1 false false',
				'find case-9 false false',
				'has case-9',
				'release case-9: Awb-procedure (objectionDecision) afgehandeld — archivering hervat',
				'find objection-missing false false',
				'find objection-text false false',
				'find objection-2 false false',
				'find objection-boom false false',
				'warning Dossiq legal-hold: could not resolve proceeding for case linkage {"app":"dossiq","proceedingId":"objection-boom","error":"mapper down"}',
			],
			$this->calls
		);
	}//end testAnObjectionDecisionReleasesTheHoldOnItsObjectionsCase()

	/**
	 * An objection proceeding that reaches a final status releases its case's hold; a running one changes nothing.
	 *
	 * Withdrawn and Inadmissible proceedings produce no decision record, so their
	 * own status is what ends the hold (decision 29 Nov 2026).
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-finished-objection-releases-its-hold/tasks.md
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAFinalStatusReleasesTheHoldAndARunningUpdateChangesNothing(): void {
		$this->declareOpenRegisterClasses();
		$this->held = ['case-w', 'case-i', 'case-h', 'case-r'];

		$this->created(slug: 'objectionProceeding', object: ['case' => 'case-w', 'status' => 'Withdrawn'], updated: true);
		$this->created(slug: 'objectionProceeding', object: ['case' => 'case-i', 'status' => 'Inadmissible'], updated: true);
		$this->created(slug: 'objectionProceeding', object: ['case' => 'case-h', 'status' => 'Handled'], updated: true);
		$this->created(slug: 'objectionProceeding', object: ['case' => 'case-r', 'status' => 'In handling'], updated: true);
		$this->created(slug: 'objection', object: ['case' => 'case-o'], updated: true);
		$this->created(slug: 'objectionProceeding', object: ['case' => 'case-n', 'status' => 'Withdrawn']);
		$this->created(slug: 'objectionProceeding', object: ['case' => 'case-p', 'status' => 'Received']);

		$this->assertSame(
			expected: 			[
				'find case-w false false',
				'has case-w',
				'release case-w: Awb-procedure (objectionProceeding) afgehandeld — archivering hervat',
				'find case-i false false',
				'has case-i',
				'release case-i: Awb-procedure (objectionProceeding) afgehandeld — archivering hervat',
				'find case-h false false',
				'has case-h',
				'release case-h: Awb-procedure (objectionProceeding) afgehandeld — archivering hervat',
				'find case-n false false',
				'has case-n',
				'find case-p false false',
				'has case-p',
				'place case-p: Awb-procedure (objectionProceeding) geregistreerd — archivering opgeschort',
			],
			actual: $this->calls
		);
	}//end testAFinalStatusReleasesTheHoldAndARunningUpdateChangesNothing()
}//end class
