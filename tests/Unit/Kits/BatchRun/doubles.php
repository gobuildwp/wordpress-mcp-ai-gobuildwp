<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

// Shared by the batch-run tests, so either one runs on its own.

namespace WPPilot\Tests\Unit\Kits\BatchRun {
    final class State
    {
        /** @var array<string, array<string, mixed>> */
        public static array $registered = [];

        /** @var array<string, \WP_Ability> */
        public static array $abilities = [];

        /** @var list<array{ability: string, input: array<string, mixed>}> */
        public static array $guarded = [];

        /** Abilities the host's confirmation contract holds without confirm: true. */
        /** @var list<string> */
        public static array $needs_confirm = [];

        /** @var list<string> */
        public static array $ran = [];
    }

    /** An ability that records each run and returns what $effect makes of the input. */
    final class StepAbility extends \WP_Ability
    {
        /** @var (callable(mixed): mixed)|null */
        public $effect = null;

        public function execute(mixed $input = null): mixed
        {
            State::$ran[] = $this->get_name();
            return $this->effect !== null ? ($this->effect)($input) : ['echo' => $input];
        }
    }
}

namespace GoBuildWP\Kits\BatchRun {
    use WPPilot\Tests\Unit\Kits\BatchRun\State;

    if (!function_exists(__NAMESPACE__ . '\\wp_register_ability')) {
        /** @param array<string, mixed> $args */
        function wp_register_ability(string $name, array $args): mixed
        {
            State::$registered[$name] = $args;
            return \wp_register_ability($name, $args);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\wp_get_ability')) {
        function wp_get_ability(string $name): ?\WP_Ability
        {
            return State::$abilities[$name] ?? null;
        }
    }
}
