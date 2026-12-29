# 0046. The agent runs in auto mode on its own runner

- **Status:** Superseded by [0047](../0047-the-agent-runs-in-auto-mode-and-follows-ci-on-its-own-prs.md)
- **Date:** 2026-12-29
- **Applies to:** `.github/workflows/agent.yml`, `contrib/agents/prompts/**`

## Context

The unattended agent (#334) implements issues, addresses reviews and follows comments with
`anthropics/claude-code-action`, acting as `cojedzie-agent[bot]`. Its tasks need much more than editing files: the
dev stack in Docker, the API and frontend test suites, Composer and npm, `gh` and `gh stack`, Playwright in a
container for screenshots, `agent-media-upload` for putting them in a PR. Which of these a task needs is only known
while it runs.

The action decides each tool call in one of two ways. In auto mode, its default, a safety review decides any call
the allow list doesn't cover, and the allow list only spares common calls that review. With
`--permission-mode default`, the allow list is strict and everything else is refused.

The agent's GitHub App has no Workflows permission, so the agent can't change `.github/workflows/`: only an
interactive session can change what the workflow allows. The job runs on a dedicated VPS, set up by
`cojedzie/agent-runner`, with nothing of the owner's on it, registered on this repository only and used by no other
workflow. Only people with write access can start a run.

## Considered options

1. **A strict allow list** (`--permission-mode default`): what the agent may run is exactly what the workflow lists.
   Every command a task needs and nobody foresaw fails the run, and only an interactive session can add it, so runs
   fail on the routine variety of tasks.
2. **Auto mode on the dedicated runner**: the agent runs what a task needs, each call the list doesn't cover
   checked by the safety review. The review is a judgement rather than a list, so the runner, not the list, has to
   be what limits the damage of a call it lets through.
3. **Skipping permissions** (`--dangerously-skip-permissions`): nothing refused and nothing reviewed; a prompt
   injected through an issue or a dependency would meet no check at all.

## Decision

We will use option 2:

- The agent's workflow runs the action in auto mode: it sets no `--permission-mode` other than `auto` and never
  `--dangerously-skip-permissions`. Its `--allowedTools` list only names common commands (git, `gh`, Task, `docker
  compose`, `docker run`, `agent-media-upload`) so they skip the review.
- The isolation boundary is the runner, not the list: the job runs only on the `[self-hosted, agent]` runner, the
  runner serves only this workflow, and the job gets only the secrets it needs (the app's private key and the
  Claude token).
- What has to happen even when the agent fails is done by the workflow, not asked of the agent: claiming the issue
  or PR with `agent-working` and releasing it, handing a failed run over with `ready-for-human`, cleaning up Docker.

## Consequences

- A task can use a tool nobody listed without changing the workflow; the list is a speed-up, not a fence.
- What the agent can reach is what the runner holds and the job's tokens allow: the app's permissions on this
  repository, the PR media bucket's upload key, the runner itself (its user is in the `docker` group, so it is
  root-equivalent there). Anything added to the runner or to the job's secrets widens that, so it has to stay
  limited to what the agent needs.
- `allowed_bots` and `allowed_non_write_users` turn auto mode off, and would let text from people without write
  access start runs: both stay empty.
- The safety review's calls count toward the Claude subscription's usage.

## Compliance

- `.github/workflows/agent.yml` passes no `--permission-mode` other than `auto`, no
  `--dangerously-skip-permissions`, and no `permissions.defaultMode` in `settings`.
- The agent's job has `runs-on: [self-hosted, agent]`, and no other workflow uses the `agent` label.
- The action's `allowed_bots` and `allowed_non_write_users` are unset or empty.
- The agent's job reads no secrets but `AGENT_APP_PRIVATE_KEY` and `CLAUDE_CODE_OAUTH_TOKEN`.
- Claiming and releasing `agent-working`, the failure hand-over and the Docker cleanup are steps of the workflow
  (the last two under `failure()` and `always()`), not instructions in a prompt.
