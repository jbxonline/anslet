---
name: shipit
description: "Only on explicit /shipit or $shipit invocation, fix PhpStorm findings, check Anslet with Pint and Pest in Docker, split the work into Conventional Commits and push directly to main."
---

# Ship Anslet

Run only when the user invokes `/shipit` or `$shipit` to ship this repository. Discussing, copying or editing the skill does not invoke it. An invocation requests the full checks and a direct push.

## 1. Review the work and the remote

Work from the Anslet package root. Follow the [agent guide](../../../docs/agents/README.md) and [development instructions](../../../README.md#develop-the-package). Review `git status --short --branch --untracked-files=all`, `git diff --cached` and `git diff`. Include staged and unstaged edits, deletions, renames and relevant new files. Exclude secrets, local configuration, `vendor/`, the ignored package `composer.lock` and test caches. Preserve staged-only content in partially staged files. Resolve scope ambiguities before changing the index.

Check the starting state before making commits.

- If HEAD exists, record it and run `git fetch origin main`. Check for divergence, conflicts and unpublished commits. Stop if shipping would overwrite work or include unrelated history.
- For the first commit on local `main`, confirm that `git ls-remote origin` succeeds and returns no refs. Only in this case skip checks that require existing commits or a remote branch. Stop if the query fails or the remote already contains history.

If there is nothing to ship, report that and stop.

## 2. Check the package

Use the one-off `php` service in `compose.yaml`. Install development dependencies with `docker compose run --rm -T php composer install --no-interaction`. Pest boots Laravel through Orchestra Testbench with in-memory SQLite.

- Inspect every changed or new supported file, including tests and Blade views. Use PhpStorm MCP `lint_files` with the absolute repository root as `projectPath`, project-relative `files` and `min_severity: "warning"`.
- Check for missing results, `more`, `timedOut` and `notAnalyzedReason`. Retry incomplete batches in smaller groups or use `get_inspections` with `minSeverity: "WEAK_WARNING"`. Report unsupported files separately. Fix errors and warnings, including weak warnings, without suppressing inspections.
- Check the whole package with `docker compose run --rm -T php composer lint`. To apply Pint fixes, pass explicit in-scope paths, for example `docker compose run --rm -T php composer format -- src/Models/Section.php`. Review the diff and rerun lint.
- Run each changed or new Pest test file individually, for example `docker compose run --rm -T php composer test -- tests/Feature/DashboardTest.php`. Then run the full suite with `docker compose run --rm -T php composer test` without filters.

Wait for all checks. After fixes, inspect the edited files again and repeat Pint and the affected tests followed by the full suite. Stop before committing if required analysis is unavailable, checks fail or a finding cannot be resolved safely.

## 3. Make Conventional Commits

Review both diffs again. Split by independent purpose, keeping each commit usable with its tests, migrations and documentation. Order dependencies first. Stage explicit paths or hunks with `git add -p` where appropriate. Preserve staged work when regrouping. Review `git diff --cached` and `git diff --cached --check` before each commit.

Use a lowercase Conventional Commits type and an imperative summary, such as `feat: Add support sections` or `fix: Check administrator access on submission`.

## 4. Push directly to main

Check the working tree and confirm that the proposed push contains exactly the reviewed and tested changes.

- For an existing remote branch, run `git fetch origin main` again. Review `git log --oneline origin/main..HEAD` and the combined diff. Require `git merge-base --is-ancestor origin/main HEAD` to succeed.
- For the first push to an empty remote, review all local commits and the complete tree. Confirm again that `git ls-remote origin` succeeds with no refs.

If either applicable check fails, stop and preserve the local commits.

Run `git push origin HEAD:refs/heads/main` directly. Never force-push, bypass hooks or open a pull request. Compare `git ls-remote origin refs/heads/main` with `git rev-parse HEAD` before claiming success or retrying an uncertain push. Report PhpStorm, Pint and Pest results, commit hashes and subjects, push status and remaining changes.
