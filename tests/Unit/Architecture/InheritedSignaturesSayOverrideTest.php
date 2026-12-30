<?php

/**
 * An inherited signature says so with #[Override] instead of hiding its unused parameters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * PHPMD's UnusedFormalParameter skips a method that carries `#[Override]`, and
 * PHP refuses to load a class whose `#[Override]` names no parent method. So
 * each method below proves it implements its parent's or interface's signature,
 * and none needs a suppression for the parameters that signature fixes.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class InheritedSignaturesSayOverrideTest extends TestCase {

	/**
	 * The methods method-decomposition 8ov1 marked.
	 *
	 * @return array<int, array{0: class-string, 1: string}>
	 */
	public static function inheritedSignatures(): array {
		return [
			[\OCA\Dossiq\BackgroundJob\AutoCloseOnSilenceJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\CaseEmailMatchJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\CaseTeamAccessProjectionJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\DocumentIntegrityCheckJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\EmailPdfRetryJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\InboundEmailJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\IntakeObligationLapseJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\PauseChaseJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\PaymentStateProjectionJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\PlannedFollowUpSweepJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\RaiseDuePayments::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\ResetMonthlyQuotasJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\SentimentAnalysisJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\ShareMaintenanceJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\SpecialistBeschikbaarheidRefreshJob::class, 'run'],
			[\OCA\Dossiq\BackgroundJob\TriageWakeJob::class, 'run'],
			[\OCA\Dossiq\Command\MigratePartnersCommand::class, 'execute'],
			[\OCA\Dossiq\Lifecycle\TermNotExceededGuard::class, 'check'],
			[\OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard::class, 'check'],
			[\OCA\Dossiq\Middleware\ApiContractMiddleware::class, 'afterController'],
			[\OCA\Dossiq\Middleware\ZgwAuthMiddleware::class, 'afterException'],
			[\OCA\Dossiq\Middleware\ZgwAuthMiddleware::class, 'beforeController'],
			[\OCA\Dossiq\Search\CaseSearchProvider::class, 'getOrder'],
			[\OCA\Dossiq\Search\CaseSearchProvider::class, 'search'],
			[\OCA\Dossiq\Service\BerichtenboxAdapter\MockAdapter::class, 'sendMessage'],
			[\OCA\Dossiq\Service\Substitution\RegisteredOnBehalfRecipients::class, 'resolve'],
		];
	}//end inheritedSignatures()

	/**
	 * Each carries #[Override], and its file no UnusedFormalParameter suppression.
	 *
	 * @param class-string $class  The class.
	 * @param string       $method The method.
	 *
	 * @return void
	 */
	#[DataProvider('inheritedSignatures')]
	public function testTheSignatureSaysItIsInherited(string $class, string $method): void {
		$reflection = new ReflectionMethod(objectOrMethod: $class, method: $method);

		self::assertCount(expectedCount: 1, haystack: $reflection->getAttributes(name: Override::class));
		self::assertStringNotContainsString(
			needle: 'PHPMD.UnusedFormalParameter',
			haystack: (string) file_get_contents(filename: (string) $reflection->getFileName())
		);
	}//end testTheSignatureSaysItIsInherited()
}//end class
