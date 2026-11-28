---
name: batch-run
description: Run several abilities in one call, in order, with per-step results. Activate when a task needs many small reads (several posts, settings and lists at once) or a short fixed sequence of writes, and making one call per step would be slow.
---

# Running abilities in a batch

Two abilities take the same input: `steps`, a list of `{ "ability": "<name>", "input": { ... } }`,
at most 20, run in order.

- `gobuildwp/batch-read` carries read-only abilities only and needs no confirmation.
- `gobuildwp/batch-run` also carries writes. It is destructive itself, so it needs the user's
  approval and `confirm: true`.

`input` is exactly what that ability takes when called directly. The ability name is the MCP tool
name with its first `_` turned into `/` and the rest of its `_` into `-`.

## Steps

1. Prefer `gobuildwp/batch-read` whenever every step only reads.
2. For writes, tell the user every step, then call `gobuildwp/batch-run` with `confirm: true`.
   A destructive step (delete, remove, reset, restore, plugin or theme updates) also needs
   `confirm: true` inside its own `input`. Approving the batch does not approve its steps.
3. Read `steps` in the result: each has `index`, `ability`, `status` (`ok`, `error` or
   `skipped`) and its `result` or `error`. Report failures with their message.
4. To undo, use each write step's own `change_ids`.

## What a batch refuses

Before anything runs, the whole batch is refused (`kit_batch_refused`, with `problems` naming
each step) if a step names:

- an unknown ability, or one not available over MCP;
- an ability that runs code, touches files or the database, manages users or installs plugins
  or themes; call those on their own;
- a batch ability, an MCP adapter tool or any other ability that runs abilities;
- in `gobuildwp/batch-read`, anything that is not read-only.

## Rules

- The first failing step stops the rest (they come back `skipped`); pass
  `continue_on_error: true` only when the steps do not depend on each other.
- Steps cannot read each other's results. When a later step needs an ID an earlier one returns,
  run the first batch, read the result, then send the next.
- The site's safety rules apply to every step: Read Mode and the Read-only profile refuse write
  steps, and a step that needs approval in wp-admin returns that error.
