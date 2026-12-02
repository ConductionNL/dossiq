<?php

/**
 * Tests for CaseMailConnectedListener.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\CaseMailConnectedListener;
use OCA\Dossiq\Service\Email\ConnectedMailFiling;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The mails a save connects to a case are filed, once, as the person who connected them.
 *
 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
 */
class CaseMailConnectedListenerTest extends TestCase {

	/** @var array<int, array{0: string, 1: string, 2: string}> Filing calls: case, reference, user. */
	private array $filed = [];

	/**
	 * A listener over a recording filing, for a schema slug and a signed-in user.
	 *
	 * @param string    $slug   What the resolver answers.
	 * @param bool      $signed Whether a user is signed in.
	 * @param bool      $throws Whether filing throws.
	 *
	 * @return CaseMailConnectedListener
	 */
	private function listener(string $slug = 'case', bool $signed = true, bool $throws = false): CaseMailConnectedListener {
		$resolver = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$resolver->method('resolveFromPayload')->willReturn($slug);

		$filing = $this->createMock(ConnectedMailFiling::class);
		$filing->method('fileOnCase')->willReturnCallback(
			function (string $caseId, string $reference, string $userId) use ($throws): array {
				if ($throws === true) {
					throw new RuntimeException('mail server down');
				}

				$this->filed[] = [$caseId, $reference, $userId];
				return ['filed' => true, 'files' => 1, 'reason' => ''];
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signed === true ? $user : null);

		return new CaseMailConnectedListener(slugResolver: $resolver, filing: $filing, userSession: $session, logger: new NullLogger());
	}//end listener()

	/**
	 * A case with these linked mail ids.
	 *
	 * @param array<int, string>|null $mail The ids.
	 *
	 * @return ObjectEntity
	 */
	private function caseWith(?array $mail): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setObject(['title' => 'Vergunning']);
		$entity->setMail($mail);

		return $entity;
	}//end caseWith()

	/**
	 * Only the id the save added is filed, on the case, as the signed-in user.
	 *
	 * @return void
	 */
	public function testTheAddedMailIsFiled(): void {
		$this->listener()->handle(new ObjectUpdatedEvent($this->caseWith(['7/41', '7/42']), $this->caseWith(['7/41'])));

		self::assertSame([['case-1', '7/42', 'behandelaar']], $this->filed);
	}//end testTheAddedMailIsFiled()

	/**
	 * A first connection on a case without mail ids is filed too.
	 *
	 * @return void
	 */
	public function testTheFirstMailOnACaseIsFiled(): void {
		$this->listener()->handle(new ObjectUpdatedEvent($this->caseWith(['7/42']), $this->caseWith(null)));

		self::assertSame([['case-1', '7/42', 'behandelaar']], $this->filed);
	}//end testTheFirstMailOnACaseIsFiled()

	/**
	 * A save that connects nothing, removes a mail, touches another schema or has no user files nothing.
	 *
	 * @return void
	 */
	public function testNothingElseIsFiled(): void {
		$this->listener()->handle(new ObjectUpdatedEvent($this->caseWith(['7/42']), $this->caseWith(['7/42'])));
		$this->listener()->handle(new ObjectUpdatedEvent($this->caseWith([]), $this->caseWith(['7/42'])));
		$this->listener(slug: 'task')->handle(new ObjectUpdatedEvent($this->caseWith(['7/42']), $this->caseWith([])));
		$this->listener(signed: false)->handle(new ObjectUpdatedEvent($this->caseWith(['7/42']), $this->caseWith([])));
		$this->listener()->handle(new ObjectCreatedEvent($this->caseWith(['7/42'])));

		self::assertSame([], $this->filed);
	}//end testNothingElseIsFiled()

	/**
	 * A failing filing never reaches the save that connected the mail.
	 *
	 * @return void
	 */
	public function testAFailingFilingDoesNotThrow(): void {
		$this->listener(throws: true)->handle(new ObjectUpdatedEvent($this->caseWith(['7/42']), $this->caseWith([])));

		self::assertSame([], $this->filed);
	}//end testAFailingFilingDoesNotThrow()
}//end class
