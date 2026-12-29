# The agent

An unattended agent, `cojedzie-agent[bot]`, delivers what the owner plans: it implements issues, addresses reviews of
its PRs and follows comments that mention it. It runs `anthropics/claude-code-action` in `.github/workflows/agent.yml`
on a self-hosted runner, under the owner's Claude subscription, and acts on GitHub as the `cojedzie-agent` app. The
owner still checks every PR on localhost and merges; the agent never merges or deploys.

## Triggers

| Event | Does | Prompt |
|---|---|---|
| `ready-for-agent` added to an issue | implements it, or asks when it is underdefined | `contrib/agents/prompts/implement.md` |
| a review (changes requested or commented) on the bot's PR | addresses the whole review | `contrib/agents/prompts/review.md` |
| a comment containing `@cojedzie-agent` on an issue or PR | follows it | `contrib/agents/prompts/mention.md` |

Only people with write access start a run: the action refuses everyone else, and every bot, so the agent's own
comments never start one. On the bot's PRs a review comment is always part of a review, so only the review trigger
runs there. Events run the workflow from `master`, so a change to it can only be tried after merging.

A run claims its issue or PR with `agent-working` and the workflow removes the label at the end, whatever happened.
An underdefined issue gets a comment saying what is missing and `needs-info`, and at most a draft PR sketching the
question. A failed run comments its link and adds `ready-for-human`.

## A run

One job on the `[self-hosted, agent]` runner, at most 180 minutes and 300 turns. Runs on the same issue or PR wait
for each other and are never cancelled, but GitHub keeps only one waiting run per issue or PR: a third event replaces
the second while the first still runs.

1. A token of the agent's app (`vars.AGENT_CLIENT_ID`, `secrets.AGENT_APP_PRIVATE_KEY`); commits are authored by
   `vars.AGENT_BOT_NAME` (`vars.AGENT_BOT_ID`), Claude runs on `secrets.CLAUDE_CODE_OAUTH_TOKEN`.
2. A checkout of `master` for an issue, of the PR's branch for a PR, with full history.
3. Dependencies as in a worktree (`task composer -- install`, `task npm -- ci`, the root `npm ci` for the commit hooks)
   and `gh stack`.
4. The agent, in the action's auto mode: a safety review decides any command the allow list in the workflow doesn't
   cover, so it can run what a task needs (Docker, Playwright, tests) without the workflow listing it (ADR 0046).
5. Cleanup: the compose project `cojedzie-agent` is taken down with its volumes and `api/var/log` emptied.

The app has no Workflows permission, so the agent can't change `.github/workflows/`: changes there are made in an
interactive session.

## The runner

A dedicated VPS set up by the Ansible playbook in `cojedzie/agent-runner` (private), registered on this repository
with the label `agent`; only this workflow uses it. It is the isolation boundary: nothing of the owner's is on it, so
a run reaches only what the job is given. The runner's user is in the `docker` group and has Docker, Task, git, `gh`,
Node and the AWS CLI. `agent-media-upload <file> <name>` puts a screenshot in the PR media bucket's public prefix and
prints its URL (`AGENTS.md`, "Delivering a change").
