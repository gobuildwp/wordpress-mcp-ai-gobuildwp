# batch-run kit

Runs an ordered list of other abilities in one call and returns a result per step.

| Ability | Kind | What it does |
|---|---|---|
| `gobuildwp/batch-read` | read-only | Up to 20 read-only steps. Refuses any step that is not read-only. |
| `gobuildwp/batch-run` | destructive | Up to 20 read or write steps. Needs `confirm: true` (or the host's human approval). |

Input: `steps` (list of `{ability, input}`), `continue_on_error` (default false) and, for
batch-run, `confirm`.

## How a step runs

Each step goes through `Runtime\run_ability()`, the same path a direct call takes: inside the host
that is its gate under the `nested` transport (pause, safety profile and token scope, Abilities
Hub switch, confirmation contract, preview and design gates), then `WP_Ability::execute()`, which
runs the step's permission callback, input validation and change-log record. The batch records
nothing itself. Approving the batch is not approving a step: a destructive step needs
`confirm: true` in its own input.

Nothing is passed between steps: no references, templates or code. An ability is a fixed name,
its input a fixed object.

## Why two abilities, and why batch-run is destructive

A risk class is fixed at registration. batch-run carries writes, so it is declared at the highest
class it can carry (destructive; critical steps are refused). Confirmation, approval holds, the
Read-only profile, Read Mode, the MCP `destructiveHint` and Chat's approval card therefore treat
the batch as they would its worst step. batch-read only carries reads, so it stays read-only and
keeps working under Read Mode.

## Refusals

Checked for every step before any runs, so a refused batch changes nothing (`kit_batch_refused`,
`data.problems` lists each step):

- unknown ability, not public over MCP, or an MCP resource or prompt;
- critical risk: code-execution, code-snippets, dynamic-shortcodes, filesystem, admin-access,
  database and wp-cli categories, and the critical name fragments (`execute-php`, `write-file`,
  `install-plugin`, `create-user` and the rest in `src/batch.php`);
- a runner: `*batch-run*`, `*batch-read*`, `*run-ability*`, `*execute-ability*`, `mcp-adapter/*`;
- batch-read only: any step that is not read-only.

A batch started while another batch is running in the same request is refused
(`kit_batch_nested`). More than 20 steps is `kit_batch_too_many`.

The risk classification restates the host's, because a kit cannot call host functions; a test on
the host's side holds the two together.
