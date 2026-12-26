<?php

/**
 * Tests for CaseAccessQuestion: it finds the case and puts OpenRegister the verb, nothing more.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Access;

use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Access\ObjectActionRight;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * CaseAccessQuestion asks; OpenRegister decides; no answer is no.
 */
class CaseAccessQuestionTest extends TestCase {

	/**
	 * Read and handle each ask OpenRegister for their own verb, about the named user, on the found case.
	 *
	 * @return void
	 */
	public function testAsksOpenRegisterForTheVerbAboutTheNamedUser(): void {
		$case = new stdClass();
		$right = $this->createMock(ObjectActionRight::class);
		$right->expects($this->exactly(2))->method('permits')->willReturnCallback(
			function (object $object, string $schema, string $action, ?string $userId) use ($case): bool {
				$this->assertSame($case, $object);
				$this->assertSame('24', $schema);
				$this->assertSame('alice', $userId);
				return ($action === 'read');
			}
		);

		$question = $this->question(objectService: $this->finding(result: $case), right: $right);

		$this->assertTrue($question->allowsRead('case-1', $this->user(uid: 'alice')));
		$this->assertFalse($question->allowsHandle('case-1', $this->user(uid: 'alice')));
	}//end testAsksOpenRegisterForTheVerbAboutTheNamedUser()

	/**
	 * OpenRegister absent: no, and nobody is asked.
	 *
	 * @return void
	 */
	public function testNoOpenRegisterIsNo(): void {
		$right = $this->createMock(ObjectActionRight::class);
		$right->expects($this->never())->method('permits');

		$this->assertFalse($this->question(objectService: null, right: $right)->allowsRead('case-1', $this->user(uid: 'alice')));
	}//end testNoOpenRegisterIsNo()

	/**
	 * A case that cannot be found, or a find that throws, is no.
	 *
	 * @return void
	 */
	public function testMissingOrUnreadableCaseIsNo(): void {
		$right = $this->createMock(ObjectActionRight::class);
		$right->expects($this->never())->method('permits');

		$this->assertFalse($this->question(objectService: $this->finding(result: null), right: $right)->allowsHandle('case-1', $this->user(uid: 'alice')));
		$this->assertFalse(
			$this->question(objectService: $this->finding(result: new RuntimeException('gone')), right: $right)->allowsHandle('case-1', $this->user(uid: 'alice'))
		);
	}//end testMissingOrUnreadableCaseIsNo()

	/**
	 * An empty uid or case id is no without a question.
	 *
	 * @return void
	 */
	public function testEmptyCallerOrCaseIsNo(): void {
		$right = $this->createMock(ObjectActionRight::class);
		$right->expects($this->never())->method('permits');
		$question = $this->question(objectService: $this->finding(result: new stdClass()), right: $right);

		$this->assertFalse($question->allowsRead('', $this->user(uid: 'alice')));
		$this->assertFalse($question->allowsRead('case-1', $this->user(uid: '')));
	}//end testEmptyCallerOrCaseIsNo()

	/**
	 * assertAllowsHandle refuses with a forbidden when OpenRegister says no.
	 *
	 * @return void
	 */
	public function testAssertMayHandleRefuses(): void {
		$right = $this->createMock(ObjectActionRight::class);
		$right->method('permits')->willReturn(false);

		$this->expectException(OCSForbiddenException::class);
		$this->question(objectService: $this->finding(result: new stdClass()), right: $right)->assertAllowsHandle('case-1', $this->user(uid: 'tom'));
	}//end testAssertMayHandleRefuses()

	/**
	 * Asking by uid asks OpenRegister the handle verb about that uid, and a
	 * permitted handle passes the assert without a refusal.
	 *
	 * @return void
	 */
	public function testAUidAsksTheHandleVerbAndAPermittedAssertPasses(): void {
		$asked = [];
		$right = $this->createMock(ObjectActionRight::class);
		$right->method('permits')->willReturnCallback(
			static function (object $object, string $schema, string $action, ?string $userId) use (&$asked): bool {
				$asked[] = [$action, $userId];
				return ($userId === 'bob');
			}
		);
		$question = $this->question(objectService: $this->finding(result: new stdClass()), right: $right);

		$this->assertTrue($question->allowsUserToHandle('case-1', 'bob'));
		$this->assertFalse($question->allowsUserToHandle('case-1', 'eve'));
		$question->assertAllowsHandle('case-1', $this->user(uid: 'bob'));

		$this->assertSame([[$asked[0][0], 'bob'], [$asked[0][0], 'eve'], [$asked[0][0], 'bob']], $asked);
		$this->assertNotSame('read', $asked[0][0], 'handling is not asked as a read');
	}//end testAUidAsksTheHandleVerbAndAPermittedAssertPasses()

	/**
	 * No register or no case schema configured is no, and nobody is asked; so is a find that answers no object.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterOrSchemaOrANonObjectIsNo(): void {
		$right = $this->createMock(ObjectActionRight::class);
		$right->expects($this->never())->method('permits');
		$service = $this->finding(result: new stdClass());
		foreach ([[['register', '', ''], ['case_schema', '', '24']], [['register', '', '14'], ['case_schema', '', '']]] as $map) {
			$settings = $this->createMock(SettingsService::class);
			$settings->method('getObjectService')->willReturn($service);
			$settings->method('getConfigValue')->willReturnMap($map);
			$question = new CaseAccessQuestion(settingsService: $settings, right: $right, logger: $this->createMock(LoggerInterface::class));

			$this->assertFalse($question->allowsRead('case-1', $this->user(uid: 'alice')));
		}

		$this->assertFalse($this->question(objectService: $this->finding(result: ['id' => 'case-1']), right: $right)->allowsRead('case-1', $this->user(uid: 'alice')));
	}//end testAnUnconfiguredRegisterOrSchemaOrANonObjectIsNo()

	/**
	 * The question over an object service and a right.
	 *
	 * @param object|null       $objectService The object service, null for OpenRegister absent.
	 * @param ObjectActionRight $right         The right.
	 *
	 * @return CaseAccessQuestion The question.
	 */
	private function question(?object $objectService, ObjectActionRight $right): CaseAccessQuestion {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnMap([['register', '', '14'], ['case_schema', '', '24']]);

		return new CaseAccessQuestion(settingsService: $settings, right: $right, logger: $this->createMock(LoggerInterface::class));
	}//end question()

	/**
	 * An object service whose find returns the result, or throws it.
	 *
	 * @param mixed $result The object, null, or a throwable.
	 *
	 * @return object The double.
	 */
	private function finding(mixed $result): object {
		return new class($result) {

			/**
			 * Constructor.
			 *
			 * @param mixed $result What find answers.
			 */
			public function __construct(
				private readonly mixed $result,
			) {
			}

			/**
			 * Find; the RBAC flag must be off, the question is about the named user.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       The options.
			 * @param bool                   $_rbac         Must be false.
			 * @param bool                   $_multitenancy Tenancy.
			 *
			 * @return mixed The result.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				if ($_rbac === true) {
					throw new RuntimeException('the case must be found without RBAC');
				}

				if ($this->result instanceof \Throwable) {
					throw $this->result;
				}

				return $this->result;
			}
		};
	}//end finding()

	/**
	 * A user double.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The double.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()
}//end class
