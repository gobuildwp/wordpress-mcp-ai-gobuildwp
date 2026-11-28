<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\BatchRun {
    use PHPUnit\Framework\TestCase;
    use WP_Error;
    use GoBuildWP\Kits\BatchRun;
    use WPPilot\Kits\Runtime;
    use WPPilot\Kits\Runtime\Host;
    use WPPilot\Kits\Runtime\Jobs;
    use WPPilot\Kits\Runtime\Ledger;

    require_once __DIR__ . '/doubles.php';

    /**
     * The batch-run kit: every step checked before any runs, each step run on its own through the
     * runtime's ability runner, and the refusals that keep a batch from carrying more than it says.
     */
    final class BatchRunTest extends TestCase
    {
        public static function setUpBeforeClass(): void
        {
            require_once dirname(__DIR__, 3) . '/doubles/admin.php';
            require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
            $kit = require dirname(__DIR__, 4) . '/includes/kits/batch-run/bootstrap.php';
            Runtime\host(self::host());
            foreach ($kit['ability_files'] as $file) {
                require_once $file;
            }
        }

        protected function setUp(): void
        {
            Runtime\host(self::host());
            State::$abilities = [];
            State::$guarded = [];
            State::$needs_confirm = [];
            State::$ran = [];
        }

        public function testTheAbilitiesAreRegisteredAsDeclared(): void
        {
            $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/includes/kits/batch-run/kit.json'), true);
            self::assertSame([BatchRun\READ_ABILITY, BatchRun\RUN_ABILITY], array_column($manifest['abilities'], 'name'));

            $read = State::$registered[BatchRun\READ_ABILITY]['meta'];
            $run = State::$registered[BatchRun\RUN_ABILITY]['meta'];
            self::assertSame(['readonly' => true, 'destructive' => false, 'idempotent' => true], $read['annotations']);
            // A batch that can carry writes is never shown as read-only.
            self::assertFalse($run['annotations']['readonly']);
            self::assertTrue($run['annotations']['destructive']);
            self::assertTrue($read['mcp']['public']);
            self::assertTrue($run['mcp']['public']);
            self::assertArrayHasKey('confirm', State::$registered[BatchRun\RUN_ABILITY]['input_schema']['properties']);
            self::assertArrayNotHasKey('confirm', State::$registered[BatchRun\READ_ABILITY]['input_schema']['properties']);
            self::assertSame(BatchRun\MAX_STEPS, State::$registered[BatchRun\RUN_ABILITY]['input_schema']['properties']['steps']['maxItems']);
        }

        public function testReadStepsRunInOrderAndReturnTheirResults(): void
        {
            self::add('test/get-a', ['readonly' => true]);
            self::add('test/get-b', ['readonly' => true]);

            $result = BatchRun\run(['steps' => [
                ['ability' => 'test/get-a', 'input' => ['id' => 1]],
                ['ability' => 'test/get-b'],
            ]], true);

            self::assertIsArray($result);
            self::assertSame(['test/get-a', 'test/get-b'], State::$ran);
            self::assertSame(2, $result['completed']);
            self::assertSame(0, $result['failed']);
            self::assertNull($result['stopped_at']);
            self::assertSame(['echo' => ['id' => 1]], $result['steps'][0]['result']);
            self::assertSame('ok', $result['steps'][1]['status']);
        }

        public function testEachStepGoesThroughTheHostsConfirmationWithItsOwnInput(): void
        {
            self::add('test/delete-thing', ['readonly' => false, 'destructive' => true]);
            self::add('test/get-a', ['readonly' => true]);
            State::$needs_confirm = ['test/delete-thing'];

            $result = BatchRun\run(['confirm' => true, 'steps' => [
                ['ability' => 'test/delete-thing', 'input' => ['id' => 4]],
                ['ability' => 'test/get-a'],
            ]], false);

            self::assertIsArray($result);
            // The batch's own confirm reaches the batch's guard, not the step's.
            self::assertSame(BatchRun\RUN_ABILITY, State::$guarded[0]['ability']);
            self::assertSame(['ability' => 'test/delete-thing', 'input' => ['id' => 4]], State::$guarded[1]);
            self::assertSame('error', $result['steps'][0]['status']);
            self::assertSame('kit_confirmation_required', $result['steps'][0]['error']['code']);
            self::assertSame('skipped', $result['steps'][1]['status']);
            self::assertSame([], State::$ran);
            self::assertSame(0, $result['stopped_at']);

            $confirmed = BatchRun\run(['confirm' => true, 'steps' => [
                ['ability' => 'test/delete-thing', 'input' => ['id' => 4, 'confirm' => true]],
            ]], false);
            self::assertSame('ok', $confirmed['steps'][0]['status']);
            // confirm is a transport control: stripped when the step's schema does not declare it.
            self::assertSame(['echo' => ['id' => 4]], $confirmed['steps'][0]['result']);
        }

        public function testTheBatchItselfNeedsConfirmation(): void
        {
            self::add('test/get-a', ['readonly' => true]);
            State::$needs_confirm = [BatchRun\RUN_ABILITY];

            $refused = BatchRun\run(['steps' => [['ability' => 'test/get-a']]], false);

            self::assertInstanceOf(WP_Error::class, $refused);
            self::assertSame('kit_confirmation_required', $refused->get_error_code());
            self::assertSame([], State::$ran);
        }

        public function testTheFirstErrorStopsTheRestUnlessToldToContinue(): void
        {
            self::add('test/get-a', ['readonly' => true]);
            $broken = self::add('test/get-broken', ['readonly' => true]);
            $broken->effect = static fn(): WP_Error => new WP_Error('nope', 'Broken.');
            self::add('test/get-b', ['readonly' => true]);
            $steps = [['ability' => 'test/get-a'], ['ability' => 'test/get-broken'], ['ability' => 'test/get-b']];

            $stopped = BatchRun\run(['steps' => $steps], true);
            self::assertSame(['test/get-a', 'test/get-broken'], State::$ran);
            self::assertSame([1, 1, 1, 1], [$stopped['completed'], $stopped['failed'], $stopped['skipped'], $stopped['stopped_at']]);
            self::assertSame(['code' => 'nope', 'message' => 'Broken.', 'data' => []], $stopped['steps'][1]['error']);

            State::$ran = [];
            $continued = BatchRun\run(['steps' => $steps, 'continue_on_error' => true], true);
            self::assertSame(['test/get-a', 'test/get-broken', 'test/get-b'], State::$ran);
            self::assertSame([2, 1, 0, null], [$continued['completed'], $continued['failed'], $continued['skipped'], $continued['stopped_at']]);
        }

        public function testAThrowingStepIsReportedAsAnError(): void
        {
            $throws = self::add('test/get-throws', ['readonly' => true]);
            $throws->effect = static function (): mixed {
                throw new \RuntimeException('Exploded.');
            };

            $result = BatchRun\run(['steps' => [['ability' => 'test/get-throws']]], true);

            self::assertSame('kit_batch_step_failed', $result['steps'][0]['error']['code']);
            self::assertSame(0, BatchRun\depth(), 'the depth counter is released after a throw');
        }

        public function testNothingRunsWhenAnyStepIsRefused(): void
        {
            self::add('test/get-a', ['readonly' => true]);
            self::add('test/hidden', ['readonly' => true], public: false);
            self::add('test/resource', ['readonly' => true], mcp_type: 'resource');
            self::add('test/run-php', ['readonly' => false], category: 'code-execution');
            self::add('test/execute-php-thing', ['readonly' => false]);

            $refused = BatchRun\run(['confirm' => true, 'steps' => [
                ['ability' => 'test/get-a'],
                ['ability' => 'test/missing'],
                ['ability' => 'test/hidden'],
                ['ability' => 'test/resource'],
                ['ability' => 'test/run-php'],
                ['ability' => 'test/execute-php-thing'],
                ['ability' => 'gobuildwp/batch-read'],
                ['ability' => 'mcp-adapter/execute-ability'],
                ['ability' => 'wppilot/network-run-ability'],
                ['ability' => 'test/get-a', 'input' => 'not an object'],
            ]], false);

            self::assertInstanceOf(WP_Error::class, $refused);
            self::assertSame('kit_batch_refused', $refused->get_error_code());
            self::assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9], array_column($refused->get_error_data()['problems'], 'index'));
            self::assertStringStartsWith('Nothing ran.', $refused->get_error_message());
            self::assertSame([], State::$ran);
        }

        public function testBatchReadRefusesAnyStepThatIsNotReadOnly(): void
        {
            self::add('test/get-a', ['readonly' => true]);
            self::add('test/update-thing', ['readonly' => false]);
            self::add('test/hinted', ['readOnlyHint' => true, 'destructiveHint' => true]);

            $refused = BatchRun\run(['steps' => [
                ['ability' => 'test/get-a'],
                ['ability' => 'test/update-thing'],
                ['ability' => 'test/hinted'],
            ]], true);

            self::assertInstanceOf(WP_Error::class, $refused);
            self::assertSame([1, 2], array_column($refused->get_error_data()['problems'], 'index'));
            self::assertSame([], State::$ran);
        }

        public function testABatchCannotRunInsideABatch(): void
        {
            $sneaky = self::add('test/get-sneaky', ['readonly' => true]);
            $sneaky->effect = static fn(): mixed => BatchRun\run(['steps' => [['ability' => 'test/get-sneaky']]], true);

            $result = BatchRun\run(['steps' => [['ability' => 'test/get-sneaky']]], true);

            self::assertSame('error', $result['steps'][0]['status']);
            self::assertSame('kit_batch_nested', $result['steps'][0]['error']['code']);
            self::assertSame(['test/get-sneaky'], State::$ran);
            self::assertSame(0, BatchRun\depth());
        }

        public function testStepCountAndShapeAreChecked(): void
        {
            self::add('test/get-a', ['readonly' => true]);

            $too_many = BatchRun\run(['steps' => array_fill(0, BatchRun\MAX_STEPS + 1, ['ability' => 'test/get-a'])], true);
            self::assertSame('kit_batch_too_many', $too_many->get_error_code());

            foreach ([[], ['steps' => []], ['steps' => ['a' => ['ability' => 'test/get-a']]], ['steps' => 'test/get-a']] as $input) {
                $invalid = BatchRun\run($input, true);
                self::assertInstanceOf(WP_Error::class, $invalid);
                self::assertSame('kit_batch_invalid', $invalid->get_error_code());
            }

            $full = BatchRun\run(['steps' => array_fill(0, BatchRun\MAX_STEPS, ['ability' => 'test/get-a'])], true);
            self::assertSame(BatchRun\MAX_STEPS, $full['completed']);
        }

        /**
         * @param array<string, mixed> $annotations
         */
        private static function add(string $name, array $annotations, bool $public = true, string $mcp_type = 'tool', string $category = 'wordpress'): StepAbility
        {
            $meta = ['annotations' => $annotations, 'mcp' => ['public' => $public, 'type' => $mcp_type]];
            $ability = new StepAbility($name, $meta, ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], $category);
            State::$abilities[$name] = $ability;
            return $ability;
        }

        private static function host(): Host
        {
            $ledger = new class implements Ledger {
                public function capture_for(string $ability_name, callable $capture): void
                {
                }

                public function record_items(string $ability_name, array $items, ?string $group = null): array
                {
                    throw new \LogicException('a batch records nothing itself');
                }

                public function register_strategy(string $type, callable $restore, ?callable $build = null): bool
                {
                    return true;
                }

                public function query(array $filters = []): array
                {
                    return [];
                }

                public function export_row(array $entry): array
                {
                    return $entry;
                }

                public function snapshot_budget(): int
                {
                    return 1_048_576;
                }

                public function download_url(): string
                {
                    return '';
                }
            };
            return new class ($ledger) implements Host {
                public function __construct(private Ledger $ledger)
                {
                }

                public function id(): string
                {
                    return 'test';
                }

                public function can_manage(): bool
                {
                    return true;
                }

                public function is_enabled(): bool
                {
                    return true;
                }

                public function safety_profile(): string
                {
                    return 'developer';
                }

                public function ledger(): Ledger
                {
                    return $this->ledger;
                }

                public function jobs(): Jobs
                {
                    throw new \LogicException('not used');
                }

                public function extension(string $point): mixed
                {
                    // No ability runner: Runtime\run_ability() takes its standalone path.
                    return null;
                }

                public function admin_parent_slug(): string
                {
                    return 'tools.php';
                }

                public function confirm_guard(string $ability_name, array $input): bool|WP_Error
                {
                    State::$guarded[] = ['ability' => $ability_name, 'input' => $input];
                    if (in_array($ability_name, State::$needs_confirm, true) && ($input['confirm'] ?? null) !== true) {
                        return new WP_Error('kit_confirmation_required', 'Confirm first.');
                    }
                    return true;
                }
            };
        }
    }
}
