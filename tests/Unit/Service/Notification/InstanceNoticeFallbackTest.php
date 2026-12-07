<?php

/**
 * InstanceNoticeFallback: the instance text goes out only on a declared, switched-on moment.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Notification\ApplicantMessage;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * When the instance text goes out, and with what.
 *
 * @covers \OCA\Dossiq\Service\Notification\InstanceNoticeFallback
 * @uses \OCA\Dossiq\Service\Support\ReferenceId
 * @uses \OCA\Dossiq\Service\CaseType\CaseTypeHandling
 */
class InstanceNoticeFallbackTest extends TestCase {

	/**
	 * The calls to ApplicantMessage::send, as their named arguments.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $sends = [];

	/**
	 * A fallback over a case type with these notification moments.
	 *
	 * @param mixed                $declared The case type's notificationMoments.
	 * @param bool                 $sent     What the send answers.
	 * @param array<string, mixed> $extra    More case type fields.
	 *
	 * @return InstanceNoticeFallback
	 */
	private function fallback(mixed $declared, bool $sent = true, array $extra = []): InstanceNoticeFallback {
		$caseTypes = $this->createMock(CaseTypeResolverInterface::class);
		$caseTypes->method('effectiveCaseType')->willReturn(['id' => 'ct-1', 'notificationMoments' => $declared] + $extra);
		$messages = $this->createMock(ApplicantMessage::class);
		$messages->method('declares')->willReturnCallback(
			static function (array $caseType, string $moment): bool {
				foreach ((array)($caseType['notificationMoments'] ?? []) as $entry) {
					if (($entry['moment'] ?? '') === $moment) {
						return (($entry['enabled'] ?? true) !== false);
					}
				}

				return false;
			}
		);
		$messages->method('send')->willReturnCallback(
			function (array $case, array $caseType, string $moment, string $template, array $context = []) use ($sent): array {
				$this->sends[] = ['moment' => $moment, 'template' => $template, 'context' => $context];
				return ['sent' => $sent, 'reason' => ($sent === true ? '' : 'no-address')];
			}
		);
		$statuses = $this->createMock(CaseStatusStore::class);
		$statuses->method('lookupStatusName')->with('st-2')->willReturn('In behandeling');

		return new InstanceNoticeFallback(caseTypes: $caseTypes, messages: $messages, statuses: $statuses, logger: new NullLogger());
	}//end fallback()

	/**
	 * The case the tests send for.
	 *
	 * @return array<string, mixed>
	 */
	private static function case(): array {
		return ['id' => 'case-1', 'title' => 'Dakkapel', 'caseType' => ['id' => 'ct-1'], 'status' => 'st-2'];
	}//end case()

	/**
	 * A declared status change sends the status-changed text with the status name, keyed once per occurrence.
	 *
	 * @return void
	 */
	public function testADeclaredStatusChangeSendsTheInstanceText(): void {
		$this->assertTrue($this->fallback(declared: [['moment' => 'status-changed']])->send(case: self::case(), moment: 'status-changed', occurrence: 'st-2@t1'));
		$this->assertSame(
			[
				[
					'moment' => 'status-changed',
					'template' => 'status-changed',
					'context' => [
						'subject' => 'Dakkapel',
						'dedupeKey' => 'message-moment:status-changed:instance:case-1:st-2@t1',
						'status' => 'In behandeling',
					],
				],
			],
			$this->sends
		);
	}//end testADeclaredStatusChangeSendsTheInstanceText()

	/**
	 * A decision is declared as case-decided and sends the decision-made text.
	 *
	 * @return void
	 */
	public function testADecisionIsDeclaredAsCaseDecided(): void {
		$this->assertTrue($this->fallback(declared: [['moment' => 'case-decided', 'enabled' => true]])->send(case: self::case(), moment: 'decision-made', occurrence: 'd-1'));
		$this->assertSame('case-decided', $this->sends[0]['moment']);
		$this->assertSame('decision-made', $this->sends[0]['template']);
		$this->assertArrayNotHasKey('status', $this->sends[0]['context']);
	}//end testADecisionIsDeclaredAsCaseDecided()

	/**
	 * An undeclared moment, one switched off, the close and a case without a type send nothing.
	 *
	 * @return void
	 */
	public function testNoMailWhereNoneWentBefore(): void {
		$this->assertFalse($this->fallback(declared: [['moment' => 'case-received']])->send(case: self::case(), moment: 'status-changed', occurrence: 'st-2'));
		$this->assertFalse($this->fallback(declared: null)->send(case: self::case(), moment: 'decision-made', occurrence: 'd-1'));
		$this->assertFalse($this->fallback(declared: [['moment' => 'status-changed', 'enabled' => false]])->send(case: self::case(), moment: 'status-changed', occurrence: 'st-2'));
		$this->assertFalse($this->fallback(declared: [['moment' => 'status-changed']])->send(case: self::case(), moment: 'case-closed', occurrence: ''));
		$this->assertFalse($this->fallback(declared: [['moment' => 'status-changed']])->send(case: ['id' => 'case-1'], moment: 'status-changed', occurrence: 'st-2'));
		$this->assertSame([], $this->sends);
	}//end testNoMailWhereNoneWentBefore()

	/**
	 * A case type whose automaticMessages list leaves the instance text out sends nothing; one that names it sends.
	 *
	 * @return void
	 */
	public function testAnExplicitAutomaticMessagesListDecides(): void {
		$without = ['handling' => ['automaticMessages' => ['ontvangstbevestiging']]];
		$with = ['handling' => ['automaticMessages' => ['ontvangstbevestiging', 'status-changed']]];

		$this->assertFalse($this->fallback(declared: [['moment' => 'status-changed']], extra: $without)->send(case: self::case(), moment: 'status-changed', occurrence: 'st-2'));
		$this->assertSame([], $this->sends);
		$this->assertTrue($this->fallback(declared: [['moment' => 'status-changed']], extra: $with)->send(case: self::case(), moment: 'status-changed', occurrence: 'st-2'));
	}//end testAnExplicitAutomaticMessagesListDecides()

	/**
	 * A send that did not go out (no address) is not counted.
	 *
	 * @return void
	 */
	public function testANoticeThatDidNotGoOutIsNotCounted(): void {
		$this->assertFalse($this->fallback(declared: [['moment' => 'status-changed']], sent: false)->send(case: self::case(), moment: 'status-changed', occurrence: 'st-2'));
		$this->assertCount(1, $this->sends);
	}//end testANoticeThatDidNotGoOutIsNotCounted()
}//end class
