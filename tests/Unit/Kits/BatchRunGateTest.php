<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use GoBuildWP\Kits\BatchRun;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Hosts\WPPilotHost;
use WPPilot\Tests\Unit\Kits\BatchRun\State;
use WPPilot\Tests\Unit\Kits\BatchRun\StepAbility;
use WPPilot_Test_State;

require_once __DIR__ . '/BatchRun/doubles.php';

/**
 * The batch kit inside GoBuildWP: each step goes through the host's own gate (profile and
 * confirmation), and the kit's risk class matches the one GoBuildWP gives the same ability.
 */
final class BatchRunGateTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedFilters = [];

    /** @var array<string, mixed> */
    private array $savedOptions = [];

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 3);
        require_once $root . '/includes/kits/_runtime/runtime.php';
        require_once $root . '/includes/kits/_runtime/hosts/wppilot.php';
        require_once $root . '/includes/kits/batch-run/src/batch.php';
    }

    protected function setUp(): void
    {
        $this->savedFilters = $GLOBALS['wp_filter'] ?? [];
        $this->savedOptions = WPPilot_Test_State::$options;
        unset($GLOBALS['wp_filter']['wppilot_pre_ability_execute']);
        WPPilot_Test_State::$options[WPPILOT_SAFETY_PROFILE_OPTION] = 'production';
        WPPilot_Test_State::$options['wppilot_ability_rules'] = [];
        Runtime\host(new WPPilotHost());
        State::$abilities = [];
        State::$ran = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_filter'] = $this->savedFilters;
        WPPilot_Test_State::$options = $this->savedOptions;
    }

    /** Confirming the batch is not confirming its destructive step: the step needs its own. */
    public function testADestructiveStepNeedsItsOwnConfirm(): void
    {
        self::add('test/get-a', ['readonly' => true]);
        self::add('test/delete-b', ['readonly' => false, 'destructive' => true]);

        $result = BatchRun\run(['confirm' => true, 'steps' => [
            ['ability' => 'test/get-a'],
            ['ability' => 'test/delete-b', 'input' => ['id' => 4]],
        ]], false);

        self::assertSame(['completed' => 1, 'failed' => 1, 'skipped' => 0, 'stopped_at' => 1], array_slice($result, 0, 4));
        self::assertSame('error', $result['steps'][1]['status']);
        self::assertSame('wppilot_confirmation_required', $result['steps'][1]['error']['code']);
        self::assertSame(['test/get-a'], State::$ran);

        $confirmed = BatchRun\run(['confirm' => true, 'steps' => [
            ['ability' => 'test/delete-b', 'input' => ['id' => 4, 'confirm' => true]],
        ]], false);
        self::assertSame('ok', $confirmed['steps'][0]['status']);
        self::assertSame(['id' => 4], $confirmed['steps'][0]['result']['echo'], 'confirm is stripped, as for any transport');
    }

    public function testTheReadOnlyProfileBlocksAWriteStep(): void
    {
        WPPilot_Test_State::$options[WPPILOT_SAFETY_PROFILE_OPTION] = 'readonly';
        self::add('test/get-a', ['readonly' => true]);
        self::add('test/update-b', ['readonly' => false]);

        $result = BatchRun\run(['confirm' => true, 'continue_on_error' => true, 'steps' => [
            ['ability' => 'test/update-b'],
            ['ability' => 'test/get-a'],
        ]], false);

        self::assertSame('wppilot_safety_profile_blocked', $result['steps'][0]['error']['code']);
        self::assertSame('ok', $result['steps'][1]['status']);
        self::assertSame(['test/get-a'], State::$ran);
    }

    /**
     * @param array<string, mixed> $annotations
     */
    #[DataProvider('abilities')]
    public function testTheKitsRiskMatchesGoBuildWPs(string $name, array $annotations, string $category, string $type, string $expected): void
    {
        $ability = new StepAbility($name, ['annotations' => $annotations, 'mcp' => ['public' => true, 'type' => $type]], [], $category);

        self::assertSame($expected, \wppilot_ability_risk($ability));
        self::assertSame(\wppilot_ability_risk($ability), BatchRun\risk($ability));
    }

    /** @return array<string, array{string, array<string, mixed>, string, string, string}> */
    public static function abilities(): array
    {
        return [
            'readonly' => ['test/get-a', ['readonly' => true], 'wordpress', 'tool', 'read'],
            'mcp read hint' => ['test/get-a', ['readOnlyHint' => true], 'wordpress', 'tool', 'read'],
            'contradictory hints' => ['test/get-a', ['readOnlyHint' => true, 'destructiveHint' => true], 'wordpress', 'tool', 'destructive'],
            'no annotations' => ['test/get-a', [], 'wordpress', 'tool', 'write'],
            'resource' => ['test/update-a', ['readonly' => false], 'wordpress', 'resource', 'read'],
            'prompt' => ['test/update-a', ['readonly' => false], 'wordpress', 'prompt', 'read'],
            'write' => ['test/update-a', ['readonly' => false], 'wordpress', 'tool', 'write'],
            'destructive annotation' => ['test/update-a', ['readonly' => false, 'destructive' => true], 'wordpress', 'tool', 'destructive'],
            'destructive hint' => ['test/update-a', ['destructiveHint' => true], 'wordpress', 'tool', 'destructive'],
            'delete name' => ['test/delete-a', ['readonly' => false], 'wordpress', 'tool', 'destructive'],
            'refund name' => ['test/refund-order', ['readonly' => false], 'wordpress', 'tool', 'destructive'],
            'switch theme' => ['test/switch-theme', ['readonly' => false], 'wordpress', 'tool', 'destructive'],
            'update plugin' => ['test/update-plugin', ['readonly' => false], 'wordpress', 'tool', 'destructive'],
            'critical category' => ['test/update-a', ['readonly' => false], 'database', 'tool', 'critical'],
            'critical category case' => ['test/update-a', ['readonly' => false], 'Code-Execution', 'tool', 'critical'],
            'critical name' => ['test/execute-php', ['readonly' => false], 'wordpress', 'tool', 'critical'],
            'critical over destructive' => ['test/delete-file', ['readonly' => false, 'destructive' => true], 'wordpress', 'tool', 'critical'],
            'install plugin' => ['test/install-plugin', ['readonly' => false], 'wordpress', 'tool', 'critical'],
            'create user' => ['test/create-user', ['readonly' => false], 'wordpress', 'tool', 'critical'],
            'readonly beats critical name' => ['test/read-file', ['readonly' => true], 'wordpress', 'tool', 'read'],
        ];
    }

    /** @param array<string, mixed> $annotations */
    private static function add(string $name, array $annotations): void
    {
        $meta = ['annotations' => $annotations, 'mcp' => ['public' => true, 'type' => 'tool']];
        State::$abilities[$name] = new StepAbility($name, $meta, ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], 'wordpress');
    }
}
