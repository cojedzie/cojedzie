# 0047. The agent runs in auto mode on its own runner, and follows CI on its own PRs

- **Status:** Accepted
- **Supersedes:** [0046](archive/0046-the-agent-runs-in-auto-mode-on-its-own-runner.md)
- **Date:** 2026-12-29
- **Applies to:** `.github/workflows/agent.yml`, `contrib/agents/prompts/**`

## Context

The unattended agent (#334) implements issues, addresses reviews and follows comments with
`anthropics/claude-code-action`, acting as `cojedzie-agent[bot]`. Its tasks need much more than editing files: the
dev stack in Docker, the API and frontend test suites, Composer and npm, `gh` and `gh stack`, Playwright in a
container for screenshots, `agent-media-upload` for putting them in a PR. Which of these a task needs is only known
while it runs.

The action decides each tool call in one of two ways. In auto mode a safety review decides any call the allow list
doesn't cover, and the allow list only spares common calls that review. With `--permission-mode default`, the allow
list is strict and everything else is refused. Auto mode is the action's default, except when `allowed_bots` or
`allowed_non_write_users` is set: then other people's text reaches the run without a write-access check, and the
action falls back to the strict list unless the workflow asks for auto mode explicitly.

The agent's GitHub App has no Workflows permission, so the agent can't change `.github/workflows/`: only an
interactive session can change what the workflow allows. The job runs on a dedicated VPS, set up by
`cojedzie/agent-runner`, with nothing of the owner's on it, registered on this repository only and used by no other
workflow. Only people with write access can start a run.

ADR 0046 decided all of this, and kept every bot, the agent's own included, from starting a run. The agent should now
also fix its PRs when CI fails on them. CI runs on the agent's PRs start from the agent's own pushes, so their
failures reach the workflow with the agent's bot as the actor, and the action refuses a bot that isn't in
`allowed_bots`. A run that fixes CI pushes again, which runs CI again, so a fix that doesn't work would loop.

## Considered options

1. **A strict allow list** (`--permission-mode default`): what the agent may run is exactly what the workflow lists.
   Every command a task needs and nobody foresaw fails the run, and only an interactive session can add it, so runs
   fail on the routine variety of tasks.
2. **Auto mode on the dedicated runner, the agent's own bot allowed only for CI failures on its own PRs**: the agent
   runs what a task needs, each call the list doesn't cover checked by the safety review. The review is a judgement
   rather than a list, so the runner, not the list, has to be what limits the damage of a call it lets through. The
   text a CI run brings in is the logs of code the agent pushed, checked by CI from this repository's `master`.
3. **Skipping permissions** (`--dangerously-skip-permissions`): nothing refused and nothing reviewed; a prompt
   injected through an issue or a dependency would meet no check at all.
4. **CI fixes left to a human, or to a mention**: no bot is ever allowed, but every red PR waits for the owner to
   notice it and ask, which is the round trip the agent is there to save.

## Decision

We will use option 2:

- The agent's workflow runs the action in auto mode: it passes `--permission-mode auto`, never another mode, and
  never `--dangerously-skip-permissions`. Its `--allowedTools` list only names common commands (git, `gh`, Task,
  `docker compose`, `docker run`, `agent-media-upload`) so they skip the review.
- The isolation boundary is the runner, not the list: the job runs only on the `[self-hosted, agent]` runner, the
  runner serves only this workflow, and the job gets only the secrets it needs (the app's private key and the
  Claude token).
- The agent's own bot starts a run only through the CI trigger: a failed run of the CI workflow on a push to this
  repository whose commit is the head of an open PR the bot authored. Only those runs set `allowed_bots`, to the
  agent's bot alone. The bot's comments, reviews and labels never start a run.
- The agent runs code on its own PRs like anywhere else: the action can't confirm a bot's write access and would take
  them for untrusted PRs, denying every command that runs code from the checkout, so the workflow turns
  `restrict_untrusted_prs` off for the bot's own PRs. Anyone else's PR stays restricted.
- CI fixes on a PR stop after three in a row: the next failure is handed to a human. Any other run on the PR, or a
  failure on someone else's push, starts the count again.
- What has to happen even when the agent fails is done by the workflow, not asked of the agent: claiming the issue
  or PR with `agent-working` and releasing it, handing a failed run over with `ready-for-human`, cleaning up Docker,
  counting CI fixes and handing over at the limit.

## Consequences

- A task can use a tool nobody listed without changing the workflow; the list is a speed-up, not a fence.
- What the agent can reach is what the runner holds and the job's tokens allow: the app's permissions on this
  repository, the PR media bucket's upload key, the runner itself (its user is in the `docker` group, so it is
  root-equivalent there). Anything added to the runner or to the job's secrets widens that, so it has to stay
  limited to what the agent needs.
- A red PR of the agent's is fixed without the owner asking, and one it can't fix reaches the owner after at most
  three attempts, with the count kept on the runner.
- A CI run's logs reach the agent without a person vouching for them. They come from code the agent itself pushed and
  from this repository's CI, so what could be injected through them could already be injected through that code.
- `allowed_non_write_users`, and `allowed_bots` beyond the agent's own bot on CI runs, would let text from people
  without write access start runs: they stay empty.
- The safety review's calls count toward the Claude subscription's usage.

## Compliance

- `.github/workflows/agent.yml` passes `--permission-mode auto` and no other `--permission-mode`, no
  `--dangerously-skip-permissions`, and no `permissions.defaultMode` in `settings`.
- The agent's job has `runs-on: [self-hosted, agent]`, and no other workflow uses the `agent` label.
- The action's `allowed_non_write_users` is unset or empty. Its `allowed_bots` is empty except on `workflow_run`
  runs, where it is only `vars.AGENT_BOT_NAME`.
- The workflow's condition lets `vars.AGENT_BOT_NAME` through only for a failed `CI` run on a `push` from this
  repository, and the run then needs an open PR by that bot whose head is the failed commit.
- `restrict_untrusted_prs` is `false` only when the PR is authored by `vars.AGENT_BOT_NAME`, and left on otherwise.
- The agent's job reads no secrets but `AGENT_APP_PRIVATE_KEY` and `CLAUDE_CODE_OAUTH_TOKEN`.
- Claiming and releasing `agent-working`, the failure hand-over, the Docker cleanup and the count of CI fixes with
  its hand-over are steps of the workflow (the hand-over and cleanup under `failure()` and `always()`), not
  instructions in a prompt.
