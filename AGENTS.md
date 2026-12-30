# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

Co Jedzie (cojedzie.pl) — realtime public transport departures. Monorepo with a Symfony API (`api/`) and a
Vue 3 frontend (`front/`), developed entirely through docker compose.

## Agent files live in `contrib/agents/`

Everything related to agentic workflows is stored in `contrib/agents/`, not in vendor-specific locations
(`.claude/`, `docs/superpowers/`, ...):

- `contrib/agents/wiki/` — project knowledge base (see below).
- `contrib/agents/skills/` — skills in the Agent Skills format (`<name>/SKILL.md`). `.claude/skills` is a
  symlink to this directory. `commit` creates commits without AI attribution; `adr-compliance` checks a branch
  or commit range against the ADRs; `test-cleanup` removes tests that only served implementation.
- `contrib/agents/specs/` and `contrib/agents/plans/` — design specs and implementation plans. This overrides
  the superpowers plugin defaults (`docs/superpowers/specs/`, `docs/superpowers/plans/`); keep its file naming.
  They are **temporary**, see below.
- `contrib/agents/skills-config/` — per-repo configuration read by the plugin engineering skills (see
  [Agent skills](#agent-skills)).
- Any other agent artifact (notes, prompts, reports) goes into a fitting subdirectory of `contrib/agents/`.

Architecture Decision Records are **not** agent-specific and live in `contrib/adr/` (format and template in
`contrib/adr/README.md`). Read the accepted ADRs relevant to your task before designing or changing code.
Only the top level of `contrib/adr/` is current. `contrib/adr/archive/` holds deprecated and superseded ADRs,
so skip it unless a current ADR refers to one.

## Specs and plans are temporary

Specs and plans are valid only while their task is in progress. They must not reach `master`.

- Commit spec/plan files in **their own commits**, separate from code, so they're easy to drop later.
- When the task is complete (before merging, e.g. as part of superpowers' finishing-a-development-branch):
  1. **Distill** them: move details that stay useful into the relevant wiki page(s), and record important
     decisions (chosen approach, rejected alternatives and why) as ADRs in `contrib/adr/`. Commit these
     like any other change.
  2. **Check compliance**: run the `adr-compliance` skill on the branch.
  3. **Clean up tests**: run the `test-cleanup` skill, so only tests worth keeping reach `master`.
  4. **Clean up the history**: rebase the branch so that every commit is one logical change, described by what
     changed and why, not by when the work happened. Fold review fixes, follow-ups and tidy-ups into the commits
     they belong to, and drop the spec/plan commits (and any later edits to those files), so the docs never
     appear in the merged history. Rewriting history and force-pushing need the user's confirmation.
- Nothing may be lost: if a spec contains something worth keeping that fits neither the wiki nor an ADR, ask
  the user where it belongs instead of dropping it.

## Wiki

Before working on a task, read the page(s) matching its topic. Pages are split into `api/`, `frontend/` and `infra/`.

| Task touches | Read |
|---|---|
| The agent's workflow, its triggers, prompts and runner | `contrib/agents/wiki/infra/agent.md` |
| API controllers, providers, request flow (overview) | `contrib/agents/wiki/api/architecture.md` |
| Query parameters, requirements, bindings, filter handlers, embeds | `contrib/agents/wiki/api/filtering.md` |
| DTOs, entities, ids, metadata, converters, serialization groups | `contrib/agents/wiki/api/dto-and-entities.md` |
| Collections, kadet/functional, php-ds | `contrib/agents/wiki/api/collections.md` |
| `app:update`, importers, entities, migrations | `contrib/agents/wiki/api/data-import.md` |
| Departure history, recorder, ClickHouse | `contrib/agents/wiki/api/departure-history.md` |
| Federated nodes, hub, endpoint versions | `contrib/agents/wiki/api/federation.md` |
| API tests, Behat scenarios, fake test provider | `contrib/agents/wiki/api/testing.md` |
| Vue app, app shell and navigation, timetable pages, Express server, store, API client, node load balancing, styles (Tailwind, scoped CSS, design tokens), Storybook | `contrib/agents/wiki/frontend/architecture.md` |

`contrib/agents/wiki/README.md` is the index. When you learn something non-obvious during a session, update the
relevant page (or add one and register it in both tables).

## Agent skills

### Issue tracker

GitHub Issues of `cojedzie/cojedzie` (public), via `gh`; a feature's tickets are sub-issues of a parent issue. Specs
stay in `contrib/agents/specs/`. See `contrib/agents/skills-config/issue-tracker.md`.

### Triage labels

The default five roles (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`), as GitHub
labels, plus `ready-for-ux` for issues waiting for UX/UI design (their body carries a UX/UI brief). After a spec, its
issue gets a summary, a few user stories and, when needed, the UX/UI brief. See
`contrib/agents/skills-config/triage-labels.md` and `contrib/agents/skills-config/issue-tracker.md`.

### Domain docs

Single-context: `contrib/GLOSSARY.md` and the ADRs in `contrib/adr/`. See `contrib/agents/skills-config/domain.md`.

## Delivering a change

The owner plans the work (issues, specs) and reviews it; agents deliver what is in between. A change is delivered
when its PR is open against `master`, its checks pass and its issue links it. Merging is the owner's, after they
check the branch on localhost.

- **Finish with a PR**: run the tests and `task lint` for what the change touches and the finishing steps above,
  then push and open the PR (in the superpowers flow, take the PR option without asking).
- **A PR is written for its reviewer**: the owner reads the code in the diff, but not the intent behind it. The
  description says what the change is for and explains every important decision: what it trades off, and why it was
  made this way rather than the obvious alternative. Write it as prose that reads naturally, not as a set of bullet
  points or a tour of the files changed.
- **Show what changes on screen**: a PR that changes what users see carries screenshots, or a short recording, of the
  change. On the agent runner, take them with Playwright's image (its version and the package's must match), which
  reaches the dev stack over the host's network, then upload each one with `agent-media-upload <file> <branch>/<name>`
  and embed the URL it prints. Uploads are public and stay up, so capture only the app with test data, never anything
  private.

  ```bash
  docker run --rm --network host --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/work -w /work \
    mcr.microsoft.com/playwright:v1.66.1-noble \
    npx -y playwright@1.66.1 screenshot --full-page http://cojedzie.localhost/<page> <file>.png
  ```
- **Small PRs, stacked**: a change over ~1000 lines (`git diff --stat origin/master...HEAD`) becomes a stack of PRs of
  500–800 lines, one aspect each, cut at commit boundaries, managed with `gh stack` (always `--remote origin`: the
  repo has two remotes). The bottom PR targets `master`; a PR's base is never another feature branch outside a stack.
  Fetch and rebase the stack onto `origin/master` before every push.
- **One concern per commit**: a shared component's fix, a docs page and the feature are three commits. Review fixes
  and touch-ups to code a lower commit added are folded into that commit (fixup and autosquash), so the history never
  records the review. In a stack, each commit carries the wiki text that matches its own code.
- **Rewritten history** is pushed with `--force-with-lease` or `gh stack push`. A review asking for changes on a PR
  is the owner's confirmation to rewrite that PR's stack.
- **Authorship**: commits an unattended agent makes (in CI or on the agent runner) are authored by the agent's bot;
  commits made in an interactive session with the owner, including on a bot's branch checked out locally, are the
  owner's, under their git identity. Either way a commit message carries no `Co-Authored-By` trailer or other AI
  attribution, whatever a tool adds by default; check `git log origin/master..` before pushing. A PR body may end
  with the Claude Code line.
- **Public repository**: an issue or PR stands on its own. Copy findings, tables and a description of what
  screenshots show into it, and link only public pages (never claude.ai artifacts). A comment an agent writes on an
  issue or PR starts with `> *This was generated by AI.*`.
- **Worktrees**: an agent in a git worktree installs its own `api/vendor` and `front/node_modules` (`task composer --
  install`, `task npm -- ci`) and symlinks the root `node_modules` for the commit hooks. The owner's dev stack runs
  from the main checkout, so `docker compose up` stays there. Once the PR is pushed, remove the worktree and the
  volumes and networks its compose runs created; the disk is small.
- **Design for now**: an interface covers what is needed today; reuse an existing one whose contract fits, and give
  future directions one line at most. A repository the owner points to as a reference inspires the design; check
  whether it is dated, and leave it unnamed in committed docs.

## Commands

All tooling runs inside containers via [Task](https://taskfile.dev) (`Taskfile.yml`); pass extra args after `--`.

```bash
docker compose up                 # nginx on :80 → http://cojedzie.localhost (the whole dev stack, see below);
                                  # Storybook at http://storybook.cojedzie.localhost; the first run installs
                                  # dependencies and imports data
task setup                        # composer install + npm install + migrate/import, without starting the stack
task test                         # test:api, then test:behat (both force SQLite var/db/test.db)
task test:api                     # phpunit (all API tests)
task test:api -- --filter JsonStreamingParserTest   # single test class/method
task test:api -- tests/ZtmGdansk  # single directory
task test:behat                   # Behat API contract scenarios (fresh SQLite test DB)
task test:behat -- features/departures              # single area
task test:clickhouse              # phpunit group clickhouse, against the clickhouse service
task test:front                   # frontend tests (vitest)
task test:front -- test/container.test.ts           # single frontend test
task lint                         # ECS, Rector, PHPStan (api) + Prettier, ESLint, vue-tsc (front), as CI does
task reformat                     # ECS --fix (api) + prettier --write (front)
task console -- <cmd>             # bin/console
task composer -- <cmd> / task npm -- <cmd>
task api:update                   # import provider data
task api:migrations:generate      # diff migrations for sqlite, mysql AND postgres (starts mysql and postgres itself)
task benchmark:api                # phpbench
```

- The dev stack is the single `docker-compose.yml`, built from the `dev` targets of the Dockerfiles. Default
  services: `nginx`, `api`, `worker` (3 replicas, so import jobs run in parallel), `schedule`, `frontend`,
  `storybook`, `mercure`, `mysql`, `clickhouse`, `redis` (persistent state the workers share, e.g. the Sentry
  check-ins of running imports). The one-shot `api-setup` (`composer install`, migrate, import) and `front-setup`
  (`npm install`, `build:server`) run first. The first `up` imports provider data, which takes about 10 minutes.
  MySQL is the dev database.
- Profiles: `--profile postgres`, `--profile elastic` (Elasticsearch/Kibana) and `--profile federated` (a second
  node with its own SQLite database `api/var/db/federated.db`). The node must be registered on the hub first:
  `task console -- federation:register <email> http://federated:8080`, then pass the printed id and secret as
  `FEDERATION_SERVER_ID` and `FEDERATION_SERVER_SECRET`. It restarts up to 5 times (`restart: on-failure:5`) to ride out a race with nginx; unregistered credentials never succeed.
- `COJEDZIE_DEV_SERVER=rr` runs the API on RoadRunner instead of php-fpm (same image); nginx then loads
  `nginx/rr.conf` instead of `nginx/fpm.conf`. nginx resolves upstreams lazily, so a stopped service doesn't take it
  down.
- `COJEDZIE_UID` (default 1000) is the uid the PHP and node services run as, so files in the bind mounts belong to
  you. Set it when your uid differs.
- `api/.env.local` is optional; when present it is loaded by the api services.
- Database work uses the compose services (`mysql` is MariaDB 10.7, `postgres` is Postgres 14 with a superuser for
  scratch databases), not containers started with `docker run`.
- Production runs MySQL, so the `migrations/mysql` set has real data behind it: a migration must apply to a filled
  production database (guard objects that may exist, clean orphaned rows before adding a foreign key). SQLite is the
  local default and what CI tests.
- `task console` and `task api:update` run with `--no-deps`, so MySQL must be running (`docker compose up -d mysql`
  or the whole stack).
- Storybook runs with `--no-version-updates`: its version check crashes on Node 24.
- `COJEDZIE_API_MODE` (`debug` default, `performance`) controls the API container runtime mode.
- Environment variables that control the app are namespaced (ADR 0011): `COJEDZIE_…`, or a subsystem's own prefix
  (`FEDERATION_…`, `SENTRY_…`, a provider's like `ZTM_GDANSK_…`). Standard names of Symfony, recipes and other
  tools (`APP_ENV`, `MERCURE_…`, `CORS_ALLOW_ORIGIN`) stay as they are; the database is `COJEDZIE_DATABASE_URL`.

## Conventions

- **Commits**: Conventional Commits enforced by commitlint (`.husky/commit-msg`). Subject and body in
  *sentence case*, header ≤ 80 chars. Allowed scopes: `front`, `api`, `streaming-parser` (or none). Extra
  types beyond conventional: `security`, `release`. Use the `commit` skill.
- **Pre-commit hook** checks staged PHP files with ECS (excluding `api/config`) and staged JS/TS in `front/`
  with prettier — both via docker compose, so containers must be buildable.
- Source files carry the AGPL-3.0 license header (copy from a neighbouring file).
- PHP code style: ECS (`api/ecs.php`); Rector config in `api/rector.php`. Overridden methods use `#[\Override]`.
- Releases: run the `Release` workflow (`.github/workflows/release.yml`) with a version, see ADR 0024; on a release
  branch the version may be left empty to release the next patch of its line. It tags a
  tested commit of `master` or of a `release/YYYY.N` hotfix branch (cut from the tag it fixes, releasing only
  patches of its line; the fix also goes to `master`), builds and publishes all images (`docker-bake.hcl`, see the
  Docker section of the API architecture page), creates the GitHub Release with notes from
  `contrib/release-notes.sh`, and deploys to `production` after approval unless a newer release exists. No version
  is committed. `.github/workflows/patch-release.yml` releases the supported line (`contrib/supported-line.sh`)
  every Thursday when its release branch has tested, unreleased commits, and at once after CI passes on it when a
  newly merged PR is labelled `release-now`, which Dependabot updates fixing a high or critical alert get on their
  own (ADR 0041).
- CI (`.github/workflows/ci.yml`) runs the tests (jobs `test` for the API and `test-front`) and builds the `next`
  images with `docker-bake.hcl` on every push, pushing them only from `master`. `test`, `test-front` and `build`
  are the required checks. Jobs must pass without secrets outside `master`: Dependabot's runs don't get them. When
  a runner image upgrade breaks CI, fix it on the new image; pinning the older one only postpones the breakage.
- Issues go through triage whoever files them: the web forms (`.github/ISSUE_TEMPLATE/`) set their type (`Bug`,
  `Feature`; there are no category labels) and label them, and `.github/workflows/issues.yml` adds `needs-triage` to
  issues opened without a triage label, labels components from the title prefix and areas from the form, and drops
  the triage labels on close. `.github/workflows/labeler.yml` labels PRs by changed paths. Label scheme:
  `component:*`, `area:*`, `location:*` (see `contrib/agents/skills-config/issue-tracker.md`).
- Dependabot (`.github/dependabot.yml`) proposes updates weekly or monthly; `.github/workflows/dependabot.yml`
  auto-merges minor and patch ones once the checks pass, majors wait for a review (ADR 0023).
- PRs merged into `master` with the `backport` label, added before or after the merge (Dependabot's auto-merged
  updates get it on their own), are cherry-picked by `.github/workflows/backport.yml` into an auto-merging PR against
  the release branch of the newest release line, cut from its tag when missing; a conflict becomes a draft PR to
  finish by hand (ADR 0040).
- `.github/workflows/deploy.yml` deploys images pinned by digest to any environment, reading the digests from the
  run that built them: `next` after each successful CI run on `master`, `production` when called by Release. Run
  it manually to redeploy.
