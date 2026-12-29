<?php

/**
 * `occ list launchpad:dashboard` shows only the dashboard commands.
 *
 * The names are read from the command classes appinfo/info.xml registers, so
 * a command renamed out of (or into) the namespace changes what this lists.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/cli-commands/spec.md#requirement-req-cli-001-namespace-convention
 */

declare(strict_types=1);

namespace Unit\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Lists the registered command names by sub-namespace through Symfony's own `list`.
 */
class CommandNamespaceListTest extends TestCase
{


    /**
     * The command names of the classes appinfo/info.xml registers, read from each class's setName().
     *
     * @return list<string> The names.
     */
    private static function registeredNames(): array
    {
        $root = dirname(__DIR__, 3);
        $info = (string) file_get_contents($root.'/appinfo/info.xml');
        preg_match_all('#<command>OCA\\\\LaunchPad\\\\Command\\\\(\w+)</command>#', $info, $classes);
        $names = [];
        foreach ($classes[1] as $class) {
            $source = (string) file_get_contents($root.'/lib/Command/'.$class.'.php');
            if (preg_match("#setName\(\s*(?:name:\s*)?'([^']+)'#", $source, $match) === 1) {
                $names[] = $match[1];
            }
        }

        return $names;

    }//end registeredNames()


    /**
     * `list launchpad:dashboard` shows exactly the `launchpad:dashboard:` commands.
     *
     * @spec openspec/specs/cli-commands/spec.md#requirement-req-cli-001-namespace-convention
     *
     * @return void
     */
    public function testListingBySubNamespaceShowsOnlyThatNamespace(): void
    {
        $names = self::registeredNames();
        $dashboard = array_values(array_filter($names, static fn (string $name): bool => str_starts_with($name, 'launchpad:dashboard:')));
        $this->assertGreaterThanOrEqual(minimum: 3, actual: count($dashboard));
        $this->assertGreaterThan(minimum: count($dashboard), actual: count($names));

        $app = new Application();
        $app->setAutoExit(false);
        foreach ($names as $name) {
            $app->add(new Command($name));
        }

        $tester = new ApplicationTester($app);
        $tester->run(['command' => 'list', 'namespace' => 'launchpad:dashboard', '--raw' => true]);
        $lines  = explode("\n", trim($tester->getDisplay()));
        $listed = array_values(array_filter(array_map(static fn (string $line): string => (string) strtok($line, ' '), $lines)));

        sort($dashboard);
        sort($listed);
        $this->assertSame(expected: $dashboard, actual: $listed);

    }//end testListingBySubNamespaceShowsOnlyThatNamespace()


}//end class
