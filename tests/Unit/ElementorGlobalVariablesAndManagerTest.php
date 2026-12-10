<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Elementor\Modules\Variables\Storage\Entities {
    if (!class_exists(Variable::class)) {
        final class Variable
        {
            public ?string $deletedAt = null;

            public function __construct(
                private string $id,
                private string $type,
                private string $label,
                private string $value,
                private int $order = 1,
            ) {}

            /** @param array<string, mixed> $data */
            public static function create_new(array $data): self
            {
                return new self(
                    (string) $data['id'],
                    (string) $data['type'],
                    (string) $data['label'],
                    (string) $data['value'],
                    (int) ($data['order'] ?? 1),
                );
            }

            public function id(): string
            {
                return $this->id;
            }

            public function type(): string
            {
                return $this->type;
            }

            public function label(): string
            {
                return $this->label;
            }

            public function value(): string
            {
                return $this->value;
            }

            public function is_deleted(): bool
            {
                return $this->deletedAt !== null;
            }

            public function soft_delete(): void
            {
                $this->deletedAt = gmdate('c');
            }

            /** @param array<string, mixed> $overrides */
            public function restore(array $overrides = []): void
            {
                $this->deletedAt = null;
                if (isset($overrides['label'])) {
                    $this->label = (string) $overrides['label'];
                }
                if (isset($overrides['value'])) {
                    $this->value = (string) $overrides['value'];
                }
            }

            /** @param array<string, mixed> $changes */
            public function apply_changes(array $changes): void
            {
                if (isset($changes['label'])) {
                    $this->label = (string) $changes['label'];
                }
                if (isset($changes['value'])) {
                    $this->value = (string) $changes['value'];
                }
                if (isset($changes['type'])) {
                    $this->type = (string) $changes['type'];
                }
                if (array_key_exists('deleted_at', $changes)) {
                    $this->deletedAt = $changes['deleted_at'];
                }
            }
        }
    }
}

namespace WPPilot\Tests\Unit {

    use Elementor\Modules\Variables\Storage\Entities\Variable;
    use PHPUnit\Framework\TestCase;
    use WP_Error;
    use WPPilot\Elementor as EL;
    use WPPilot_Test_State;

    require_once dirname(__DIR__, 2) . '/includes/elementor/wppilot-global-variables.php';
    require_once dirname(__DIR__, 2) . '/includes/elementor/wppilot-element-manager.php';

    // The requires above register their abilities once, when PHPUnit loads this file. Snapshot
    // the registry now, as bootstrap.php does for WPPILOT_TEST_BOOT_ABILITIES: an earlier test's
    // WPPilot_Test_State::reset() empties the live registry before this class runs.
    if (!\defined('WPPILOT_TEST_ELEMENTOR_GLOBALS_ABILITIES')) {
        \define('WPPILOT_TEST_ELEMENTOR_GLOBALS_ABILITIES', WPPilot_Test_State::$registered_abilities);
    }

    final class FakeVariablesCollection
    {
        /** @var array<string, Variable> */
        private array $items = [];
        private int $seq = 0;

        public function assert_limit_not_reached(): void {}

        public function assert_label_is_unique(string $label): void
        {
            foreach ($this->items as $var) {
                if (!$var->is_deleted() && $var->label() === $label) {
                    throw new \RuntimeException("Duplicate label: {$label}");
                }
            }
        }

        public function next_id(): string
        {
            $this->seq++;
            return 'var-' . $this->seq;
        }

        public function get_next_order(): int
        {
            return count($this->items) + 1;
        }

        public function add_variable(Variable $variable): void
        {
            $this->items[$variable->id()] = $variable;
        }

        public function find_or_fail(string $id): Variable
        {
            if (!isset($this->items[$id])) {
                throw new \RuntimeException('Not found');
            }
            return $this->items[$id];
        }

        /** @return array{data: array<string, array<string, mixed>>} */
        public function serialize(bool $includeDeleted = false): array
        {
            $data = [];
            foreach ($this->items as $id => $var) {
                if (!$includeDeleted && $var->is_deleted()) {
                    continue;
                }
                $data[$id] = [
                    'type' => $var->type(),
                    'label' => $var->label(),
                    'value' => $var->value(),
                    'deleted_at' => $var->deletedAt,
                ];
            }
            return ['data' => $data];
        }
    }

    final class FakeVariablesRepository
    {
        private FakeVariablesCollection $collection;
        public int $saves = 0;

        public function __construct()
        {
            $this->collection = new FakeVariablesCollection();
        }

        public function load(): FakeVariablesCollection
        {
            return $this->collection;
        }

        public function save(FakeVariablesCollection $collection): int
        {
            $this->collection = $collection;
            $this->saves++;
            return $this->saves;
        }
    }

    final class ElementorGlobalVariablesAndManagerTest extends TestCase
    {
        /** @var array<string, mixed> */
        private array $savedOptions = [];

        protected function setUp(): void
        {
            $this->savedOptions = WPPilot_Test_State::$options;
            WPPilot_Test_State::$options = [];
        }

        protected function tearDown(): void
        {
            WPPilot_Test_State::$options = $this->savedOptions;
        }

        public function test_all_six_global_variable_abilities_registered_and_guard_missing_elementor(): void
        {
            $expected = [
                'wppilot/elementor-list-global-variables',
                'wppilot/elementor-create-global-variable',
                'wppilot/elementor-update-global-variable',
                'wppilot/elementor-delete-global-variable',
                'wppilot/elementor-restore-global-variable',
                'wppilot/elementor-batch-global-variables',
            ];
            foreach ($expected as $name) {
                self::assertContains($name, \WPPILOT_TEST_ELEMENTOR_GLOBALS_ABILITIES, "Expected {$name} to register.");
            }

            // Graceful WP_Error when Elementor / Elementor 4 Variables service is absent.
            $listErr = EL\elementor_list_global_variables();
            self::assertInstanceOf(WP_Error::class, $listErr);
            self::assertContains($listErr->get_error_code(), ['elementor_not_active', 'elementor_variables_unavailable']);

            $createErr = EL\elementor_create_global_variable(['label' => 'Primary', 'type' => 'color', 'value' => '#ff0000']);
            self::assertInstanceOf(WP_Error::class, $createErr);
        }

        public function test_global_variables_crud_restore_and_batch(): void
        {
            $repo = new FakeVariablesRepository();

            $created = EL\elementor_create_global_variable(['label' => 'Primary', 'type' => 'color', 'value' => '#ff0000'], $repo);
            self::assertSame('var-1', $created['variable']['id']);
            self::assertSame('color', $created['variable']['type']);

            $updated = EL\elementor_update_global_variable(['variable_id' => 'var-1', 'value' => '#00ff00'], $repo);
            self::assertSame('#00ff00', $updated['variable']['value']);

            $deleted = EL\elementor_delete_global_variable(['variable_id' => 'var-1'], $repo);
            self::assertTrue($deleted['deleted']);

            $activeList = EL\elementor_list_global_variables(['include_deleted' => false], $repo);
            self::assertSame(0, $activeList['count']);

            $restored = EL\elementor_restore_global_variable(['variable_id' => 'var-1'], $repo);
            self::assertFalse($restored['variable']['deleted']);

            $batch = EL\elementor_batch_global_variables([
                'operations' => [
                    ['action' => 'create', 'label' => 'FluidHeading', 'type' => 'size', 'value' => 'clamp(1.5rem, 3vw, 3rem)'],
                    ['action' => 'update', 'variable_id' => 'var-1', 'label' => 'BrandPrimary'],
                ],
            ], $repo);
            self::assertSame(2, $batch['succeeded']);
            self::assertSame(0, $batch['failed']);

            $list = EL\elementor_list_global_variables([], $repo);
            self::assertSame(2, $list['count']);
        }

        public function test_element_manager_flags_and_blocks_disabled_widgets(): void
        {
            WPPilot_Test_State::$options['elementor_disabled_elements'] = ['video', 'eael-post-grid'];

            $guard = EL\el_element_manager_guard_widget('video');
            self::assertInstanceOf(WP_Error::class, $guard);
            self::assertSame('elementor_widget_disabled', $guard->get_error_code());
            self::assertStringContainsString('Element Manager', $guard->get_error_message());

            self::assertNull(EL\el_element_manager_guard_widget('heading'));

            $flagged = EL\el_element_manager_flag_widgets(['heading', 'video']);
            self::assertFalse($flagged[0]['disabled_in_element_manager']);
            self::assertTrue($flagged[1]['disabled_in_element_manager']);

            $treeErr = EL\el_element_manager_assert_tree_enabled([
                [
                    'elType' => 'container',
                    'elements' => [
                        ['elType' => 'widget', 'widgetType' => 'eael-post-grid'],
                    ],
                ],
            ]);
            self::assertInstanceOf(WP_Error::class, $treeErr);
            self::assertSame('elementor_widget_disabled', $treeErr->get_error_code());
        }
    }
}
