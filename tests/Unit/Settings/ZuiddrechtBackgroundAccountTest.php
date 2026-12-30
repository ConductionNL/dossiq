<?php

/**
 * The zuiddrecht example set makes dossiq ready to run its background jobs.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The set declares the background account in the group dossiq's background schemas grant,
 * points dossiq's config at it, and links both finished cases to their result.
 *
 * @spec openspec/specs/example-set/spec.md
 */
class ZuiddrechtBackgroundAccountTest extends TestCase
{

    private const SET = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json';


    /**
     * The set's main file, decoded.
     *
     * @return array<string, mixed>
     */
    private function set(): array
    {
        return json_decode((string) file_get_contents(self::SET), true);
    }//end set()


    /**
     * Scenario "Background jobs have an account after install": the config key dossiq reads
     * names the set's account, and that account is in the group dossiq's background schemas grant.
     *
     * @return void
     *
     * @spec openspec/specs/example-set/spec.md
     */
    public function testTheConfiguredAccountIsTheSetsBackgroundAccount(): void
    {
        $set = $this->set();

        $config = array_column($set['appConfig'], 'value', 'key');
        self::assertArrayHasKey(BackgroundServiceAccount::CONFIG_KEY, $config);
        self::assertSame(1, preg_match('/^\{\{account:([^.}]+)\.uid\}\}$/', $config[BackgroundServiceAccount::CONFIG_KEY], $match));

        $accounts = array_column($set['serviceAccounts'], null, 'key');
        self::assertArrayHasKey($match[1], $accounts, 'the config names an account the set declares');
        self::assertSame('dossiq-background', $accounts[$match[1]]['uid']);
        self::assertContains(BackgroundServiceAccount::GROUP, $accounts[$match[1]]['groups']);
    }//end testTheConfiguredAccountIsTheSetsBackgroundAccount()


    /**
     * The two finished cases and their result objects.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function finishedCases(): array
    {
        return [
            'granted parking permit' => ['parkeren-henk', 'parkeren-henk-resultaat'],
            'handled Woo request'    => ['woo-zaaksysteem', 'woo-zaaksysteem-resultaat'],
        ];
    }//end finishedCases()


    /**
     * Scenario "Background jobs have an account after install": after its objects, a change
     * links each finished case to the result the set holds for that same case.
     *
     * @param string $case   The case's key.
     * @param string $result The result's key.
     *
     * @return void
     *
     * @spec openspec/specs/example-set/spec.md
     */
    #[DataProvider('finishedCases')]
    public function testAFinishedCasePointsAtItsResult(string $case, string $result): void
    {
        $set     = $this->set();
        $objects = array_column($set['objects'], null, 'key');

        self::assertSame('case', $objects[$case]['schema']);
        self::assertSame('result', $objects[$result]['schema']);
        self::assertSame('{{object:'.$case.'.id}}', $objects[$result]['data']['case'], 'the result belongs to the case');
        self::assertNotEmpty($objects[$case]['data']['endDate'] ?? '', 'the case is finished');

        $links = array_values(
            array_filter(
                $set['changes'],
                static fn (array $change): bool => ($change['object'] ?? '') === $case && isset($change['set']['result']) === true
            )
        );
        self::assertCount(1, $links, $case.' is linked to its result once');
        self::assertSame('case', $links[0]['schema']);
        self::assertSame('{{object:'.$result.'.id}}', $links[0]['set']['result']);
    }//end testAFinishedCasePointsAtItsResult()
}//end class
