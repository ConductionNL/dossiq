<?php

/**
 * CaseAccessPurposeService edge-case unit tests
 *
 * The paths the main suite does not walk: a role binding that is refused or
 * throws, a role trail line that cannot be written, a role read that throws,
 * a case without an `id` in its data, a lookup answering no object, and case
 * and case-type records that ask no purpose or are read through
 * `jsonSerialize()`.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-access-purpose/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\CaseAccessPurposeService;
use OCA\Dossiq\Service\People\CaseRoleHolder;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of CaseAccessPurposeService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseAccessPurposeService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseVisit::class)]
#[UsesClass(\OCA\Dossiq\Service\AccessPurposeRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseAccessPurposeServiceEdgesTest extends TestCase {

	/**
	 * Audit entries written, as [action, context].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $written = [];

	/**
	 * The role holder double.
	 *
	 * @var CaseRoleHolder&MockObject
	 */
	private CaseRoleHolder $roles;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->roles = $this->createMock(CaseRoleHolder::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over a register answering the given objects by id.
	 *
	 * @param array<string, mixed> $objects     Answers of find(), by id: an object, or anything else.
	 * @param string|null          $failsAction The audit action whose write throws, if any.
	 *
	 * @return CaseAccessPurposeService The service.
	 */
	private function service(array $objects, ?string $failsAction = null): CaseAccessPurposeService {
		$objectService = new class($objects) {
			/**
			 * @param array<string, mixed> $objects The answers.
			 */
			public function __construct(private array $objects) {
			}

			/**
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The target.
			 *
			 * @return mixed The answer.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): mixed {
				if (array_key_exists($id, $this->objects) === false) {
					throw new RuntimeException('Object not found');
				}

				return $this->objects[$id];
			}
		};

		$test = $this;
		$mapper = new class($test, $failsAction) {
			/**
			 * @param CaseAccessPurposeServiceEdgesTest $test        The collector.
			 * @param string|null                       $failsAction The failing action.
			 */
			public function __construct(private CaseAccessPurposeServiceEdgesTest $test, private ?string $failsAction) {
			}

			/**
			 * @param ObjectAuditEvent $event The event.
			 *
			 * @return void
			 */
			public function recordObjectEvent(ObjectAuditEvent $event): void {
				if ($event->action === $this->failsAction) {
					throw new RuntimeException('trail is read-only');
				}

				$this->test->collect(action: $event->action, context: $event->context);
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getOpenRegisterClass')->willReturn($mapper);
		$settings->method('getConfigValue')->willReturnMap([
			['register', '', 'dossiq'],
			['case_schema', '', 'case'],
			['case_type_schema', '', 'caseType'],
			[CaseAccessPurposeService::ROLES_KEY, '', ''],
		]);

		return new CaseAccessPurposeService(settingsService: $settings, logger: $this->logger, roles: $this->roles);
	}//end service()

	/**
	 * Collect an audit write.
	 *
	 * @param string               $action  The action.
	 * @param array<string, mixed> $context The context.
	 *
	 * @return void
	 */
	public function collect(string $action, array $context): void {
		$this->written[] = [$action, $context];
	}//end collect()

	/**
	 * An object entity with the given uuid and data.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * A sensitive case (case-1) and its case type.
	 *
	 * @return array<string, mixed> The objects.
	 */
	private static function sensitive(): array {
		return [
			'case-1' => self::entity('case-1', ['caseType' => 'ct-1']),
			'ct-1' => self::entity('ct-1', ['specialDataCategories' => ['health']]),
		];
	}//end sensitive()

	/**
	 * Expect exactly one RefusedException with the given rule and status.
	 *
	 * @param callable $call   The call.
	 * @param string   $rule   The rule.
	 * @param int      $status The status.
	 *
	 * @return RefusedException The refusal.
	 */
	private function refusal(callable $call, string $rule, int $status): RefusedException {
		try {
			$call();
		} catch (RefusedException $e) {
			$this->assertSame($rule, $e->getRule());
			$this->assertSame($status, $e->getStatus());
			return $e;
		}

		$this->fail('expected a refusal');
	}//end refusal()

	/**
	 * A binding the role holder refuses leaves the purpose recorded, reports no
	 * role added, and writes no role line.
	 *
	 * @return void
	 */
	public function testARefusedBindingAddsNoRole(): void {
		$this->roles->expects($this->once())->method('bind')
			->with(['id' => 'case-1', 'caseType' => 'ct-1'], 'pieter', 'handler', '')
			->willReturn(false);

		$result = $this->service(self::sensitive())->record('case-1', 'pieter', 'handling', '');

		$this->assertSame(['recorded' => true, 'required' => true, 'roleAdded' => false], $result);
		$this->assertSame([CaseAccessPurposeService::ACTION], array_column($this->written, 0));
	}//end testARefusedBindingAddsNoRole()

	/**
	 * A case whose data carries no `id` is bound by the entity's uuid.
	 *
	 * @return void
	 */
	public function testACaseWithoutAnIdInItsDataIsBoundByItsUuid(): void {
		$case = new class extends ObjectEntity {
			/**
			 * @return array<string, mixed> The data, without an id.
			 */
			public function getObject(): array {
				return ['caseType' => 'ct-1'];
			}
		};
		$case->setUuid('case-9');

		$this->roles->expects($this->once())->method('bind')
			->with(['caseType' => 'ct-1', 'id' => 'case-9'], 'pieter', 'handler', '')
			->willReturn(true);

		$result = $this->service(['case-9' => $case] + self::sensitive())->record('case-9', 'pieter', 'handling', '');

		$this->assertTrue($result['roleAdded']);
		$this->assertSame([CaseAccessPurposeService::ACTION, CaseAccessPurposeService::ACTION_ROLE], array_column($this->written, 0));
		$this->assertSame(
			['purpose' => 'handling', 'role' => 'handler', 'participant' => 'user:pieter'],
			array_intersect_key($this->written[1][1], ['purpose' => 1, 'role' => 1, 'participant' => 1])
		);
	}//end testACaseWithoutAnIdInItsDataIsBoundByItsUuid()

	/**
	 * A role holder that throws while binding is logged as a warning; the
	 * purpose stays recorded and no role is reported.
	 *
	 * @return void
	 */
	public function testAThrowingBindIsLoggedAndAddsNoRole(): void {
		$this->roles->method('bind')->willThrowException(new RuntimeException('roles gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq: the roles on the case could not be read, so the reader is not bound to the role their purpose names',
			['app' => AppIdentity::APP_ID, 'role' => 'handler', 'exception' => 'roles gone']
		);

		$result = $this->service(self::sensitive())->record('case-1', 'pieter', 'handling', '');

		$this->assertSame(['recorded' => true, 'required' => true, 'roleAdded' => false], $result);
		$this->assertCount(1, $this->written);
	}//end testAThrowingBindIsLoggedAndAddsNoRole()

	/**
	 * When the role line cannot be written the binding still stands: the role
	 * is reported added, the write failure is logged as an error, and the
	 * missing trail line as a warning.
	 *
	 * @return void
	 */
	public function testAnUnwritableRoleLineKeepsTheBinding(): void {
		$this->roles->expects($this->once())->method('bind')->willReturn(true);
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: an access purpose could not be recorded, so the case stays closed',
			['app' => AppIdentity::APP_ID, 'action' => CaseAccessPurposeService::ACTION_ROLE, 'exception' => 'trail is read-only']
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq: the role an access purpose added could not be written to the trail',
			['app' => AppIdentity::APP_ID]
		);

		$result = $this->service(self::sensitive(), CaseAccessPurposeService::ACTION_ROLE)->record('case-1', 'pieter', 'handling', '');

		$this->assertSame(['recorded' => true, 'required' => true, 'roleAdded' => true], $result);
		$this->assertSame([CaseAccessPurposeService::ACTION], array_column($this->written, 0));
	}//end testAnUnwritableRoleLineKeepsTheBinding()

	/**
	 * A role read that throws during the check is logged, and the reader is
	 * asked for a purpose rather than let through; nothing is written.
	 *
	 * @return void
	 */
	public function testAThrowingRoleReadAsksForAPurpose(): void {
		$this->roles->expects($this->once())->method('holdsAny')
			->with(['id' => 'case-1', 'caseType' => 'ct-1'], 'pieter', ['handler'])
			->willThrowException(new RuntimeException('roles unreadable'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq: the roles on the case could not be read, so the reader is asked for a purpose',
			['app' => AppIdentity::APP_ID, 'exception' => 'roles unreadable']
		);

		$result = $this->service(self::sensitive())->check('case-1', 'pieter');

		$this->assertSame(['required' => true, 'recorded' => false], $result);
		$this->assertSame([], $this->written);
	}//end testAThrowingRoleReadAsksForAPurpose()

	/**
	 * A lookup answering something other than an object refuses the case as
	 * not readable.
	 *
	 * @return void
	 */
	public function testALookupThatAnswersNoObjectRefusesTheCase(): void {
		$service = $this->service(['case-1' => null]);

		$this->refusal(fn () => $service->check('case-1', 'pieter'), 'case-not-readable', 404);
		$this->assertSame([], $this->written);
	}//end testALookupThatAnswersNoObjectRefusesTheCase()

	/**
	 * A case without a case type, and a case type whose categories are not a
	 * list, ask no purpose: nothing is required and nothing written.
	 *
	 * @return void
	 */
	public function testCasesWithoutUsableCategoriesAskNoPurpose(): void {
		$service = $this->service([
			'no-type' => self::entity('no-type', ['title' => 'Losse zaak']),
			'odd' => self::entity('odd', ['caseType' => 'ct-odd']),
			'ct-odd' => self::entity('ct-odd', ['specialDataCategories' => 'health']),
		]);
		$this->roles->expects($this->never())->method('holdsAny');

		$this->assertSame(['required' => false, 'recorded' => false], $service->check('no-type', 'pieter'));
		$this->assertSame(['recorded' => false, 'required' => false], $service->record('odd', 'pieter', 'advice', ''));
		$this->assertSame([], $this->written);
	}//end testCasesWithoutUsableCategoriesAskNoPurpose()

	/**
	 * A case type read through `jsonSerialize()` still names its categories; a
	 * case type with neither readable shape asks nothing.
	 *
	 * @return void
	 */
	public function testACaseTypeIsReadThroughJsonSerialize(): void {
		$serialised = new class {
			/**
			 * @return array<string, mixed> The data.
			 */
			public function jsonSerialize(): array {
				return ['specialDataCategories' => ['criminal', '', 'health']];
			}
		};
		$opaque = new class {
			/**
			 * @return string Not an array.
			 */
			public function getObject(): string {
				return 'opaque';
			}

			/**
			 * @return string Not an array.
			 */
			public function jsonSerialize(): string {
				return 'opaque';
			}
		};
		$service = $this->service([
			'case-1' => self::entity('case-1', ['caseType' => 'ct-json']),
			'ct-json' => $serialised,
			'case-2' => self::entity('case-2', ['caseType' => 'ct-opaque']),
			'ct-opaque' => $opaque,
		]);

		$result = $service->record('case-1', 'pieter', 'advice', '');

		$this->assertSame(['recorded' => true, 'required' => true, 'roleAdded' => false], $result);
		$this->assertSame(['criminal', 'health'], $this->written[0][1]['categories']);
		$this->assertSame(['required' => false, 'recorded' => false], $service->check('case-2', 'pieter'));
	}//end testACaseTypeIsReadThroughJsonSerialize()

	/**
	 * A case that is not an object entity is read through `jsonSerialize()`, but
	 * its purpose cannot be written to an audit trail: the write failure is
	 * logged and the case stays closed.
	 *
	 * @return void
	 */
	public function testACaseThatIsNoEntityCannotBeRecorded(): void {
		$case = new class {
			/**
			 * @return array<string, mixed> The data.
			 */
			public function jsonSerialize(): array {
				return ['caseType' => 'ct-1'];
			}
		};
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: an access purpose could not be recorded, so the case stays closed',
			$this->callback(static fn (array $context): bool => $context['action'] === CaseAccessPurposeService::ACTION && $context['app'] === AppIdentity::APP_ID)
		);
		$service = $this->service(['plain' => $case] + self::sensitive());

		$refused = $this->refusal(fn () => $service->record('plain', 'pieter', 'advice', ''), 'access-purpose-not-recorded', RefusedException::STATUS_INDETERMINATE);

		$this->assertInstanceOf(\TypeError::class, $refused->getPrevious());
		$this->assertSame([], $this->written);
	}//end testACaseThatIsNoEntityCannotBeRecorded()
}//end class
