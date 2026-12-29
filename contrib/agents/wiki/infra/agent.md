# The agent

An unattended agent, `cojedzie-agent[bot]`, delivers what the owner plans: it implements issues, addresses reviews of
its PRs, fixes them when CI fails and follows comments that mention it. It runs `anthropics/claude-code-action` in
`.github/workflows/agent.yml` on a self-hosted runner, under the owner's Claude subscription, and acts on GitHub as the
`cojedzie-agent` app. The owner still checks every PR on localhost and merges; the agent never merges or deploys.

## Triggers

| Event | Does | Prompt |
|---|---|---|
| `ready-for-agent` added to an issue | implements it, or asks when it is underdefined | `contrib/agents/prompts/implement.md` |
| a review (changes requested or commented) on the bot's PR | addresses the whole review | `contrib/agents/prompts/review.md` |
| a comment containing `@cojedzie-agent` on an issue or PR | follows it | `contrib/agents/prompts/mention.md` |
| the CI workflow failing on the head of the bot's open PR | fixes it, or says why it isn't the PR's | `contrib/agents/prompts/ci.md` |

Only people with write access start a run: the action refuses everyone else, and every bot, so the agent's own
comments never start one. The one exception is CI: the bot's own pushes start the CI runs on its PRs, so a failed one
lets the bot through, and only on those runs (ADR 0047). A failure on a commit that is no longer the PR's head is
skipped. On the bot's PRs a review comment is always part of a review, so only the review trigger
runs there. Issue events and CI failures run the workflow from `master`; events on a PR run it from the PR's merge
ref, which can lag behind `master` until the PR is updated. A change to the workflow can only be tried after merging.

The action takes a PR whose author it can't confirm has write access for untrusted and denies every command that runs
code from its checkout. It never confirms a bot, so the workflow turns this off on the agent's own PRs; on anyone
else's it stays on.

A run claims its issue or PR with `agent-working` and the workflow removes the label at the end, whatever happened.
An underdefined issue gets a comment saying what is missing and `needs-info`, and at most a draft PR sketching the
question. A failed run comments its link and adds `ready-for-human`. CI fixes stop after three in a row on a PR: the
next failure gets a comment and `ready-for-human` instead of a run. Any other run on the PR, or a failure on someone
else's push, starts the count again; the count is kept on the runner next to the sessions.

## A run

A short `route` job on a GitHub-hosted runner picks the prompt, the branch and the session; the agent's job then runs
on the `[self-hosted, agent]` runner, at most 180 minutes and 300 turns.

An issue and the PRs that close it share one Claude session: the implementing run starts it, and every later run on
the issue or those PRs (a review, a CI failure, a mention) resumes it, so a review is addressed by the session that
wrote the code and, when it comes soon after the last run, from the prompt cache. A PR that closes no issue has a session of its own.
Runs of one session wait for each other and are never cancelled, but GitHub keeps only one waiting run per session: a
third event replaces the second while the first still runs.

1. A token of the agent's app (`vars.AGENT_CLIENT_ID`, `secrets.AGENT_APP_PRIVATE_KEY`); commits are authored by
   `vars.AGENT_BOT_NAME` (`vars.AGENT_BOT_ID`), Claude runs on `secrets.CLAUDE_CODE_OAUTH_TOKEN`.
2. A check that a CI run is still needed (the failure is about the PR's head, and the count of fixes allows one).
3. A checkout of `master` for an issue, of the PR's branch for a PR, with full history.
4. Dependencies as in a worktree (`task composer -- install`, `task npm -- ci`, the root `npm ci` for the commit hooks)
   and `gh stack`.
5. The model, from the issue's Effort field (a PR takes its issue's):

   | Effort | Model |
   |---|---|
   | High | Opus, high effort |
   | Medium, or none | Opus, medium effort |
   | Low | Sonnet, high effort |

6. The session: its id is kept on the runner in `~/.local/state/agent-sessions/<issue>`, its transcript in
   `~/.claude/projects/`. A session whose transcript is gone starts over.
7. The agent, in the action's auto mode: a safety review decides any command the allow list in the workflow doesn't
   cover, so it can run what a task needs (Docker, Playwright, tests) without the workflow listing it (ADR 0047).
8. The session's id is saved, also after a failure, so the next run picks up where this one stopped.
9. Cleanup: the compose project `cojedzie-agent` is taken down with its volumes and `api/var/log` emptied.

The app has no Workflows permission, so the agent can't change `.github/workflows/`: changes there are made in an
interactive session.

## The runner

A dedicated VPS set up by the Ansible playbook in `cojedzie/agent-runner` (private), registered on this repository
with the label `agent`; only this workflow uses it. It is the isolation boundary: nothing of the owner's is on it, so
a run reaches only what the job is given. The runner's user is in the `docker` group and has Docker, Task, git, `gh`,
Node and the AWS CLI. `agent-media-upload <file> <name>` puts a screenshot in the PR media bucket's public prefix and
prints its URL (`AGENTS.md`, "Delivering a change").
