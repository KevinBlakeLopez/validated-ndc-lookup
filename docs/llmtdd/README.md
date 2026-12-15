# LLM test-driven development (LLMTDD)

Copied from `docs/llmtdd/README.md` in KevinBlakeLopez/Validated-Wagtail at
commit `82d9b264` (11 December 2026). That file is the editorial source.
Agents do not edit this copy. The owner updates it by copying from Wagtail
again. LT-18 was added from Wagtail on 15 December 2026, with the owner's OK;
LT-17 is not yet in this copy.

`docs/llmtdd/this-repo.md` in this repository names the test command, the
database, and which directories are V3. Where an example below names
PostgreSQL, pytest, a `PLAT` number, or a Wagtail path, `this-repo.md` wins.

**Status: provisional, 2026-11-30.** Until the owner accepts it, possibly as
an ADR:

- Follow it by default, for every change to code or tests.
- Depart from a rule only with a reason in the PR that cites it: "LT-6 not
  met: …".
- An accepted ADR in this repository wins over this plan.

Wagtail keeps two further pages that are not part of this copy. `moats.md` is
that CMS's register. `upstream.md` is Nuxt, Nitro, and Vue. `techniques.md`
and `verification.md` there show how to do each technique inside that CMS.
The rules below are the method. The Wagtail pages are examples of it.

## Why

LLMs make production code cheap to write. They make verification cheap too:
property-based tests, mutants, fault injection, reference implementations and
independent observers. This plan spends a large part of that saving on
stronger evidence that the code is right, not only on more features.

The failure it guards against most: **an agent can make an implementation and
its tests agree while both are wrong.** It writes the code, then tests that
restate the code; or it edits a failing test instead of the code. The suite
goes green and proves nothing. Most of the rules below keep the
specification, the tests and the code independent of one another.

## How agents use this plan

1. Before planning a change to code or tests, read this page, then
   `this-repo.md`.
2. In the first plan or proposal, state the change's verification level and
   why.
3. Follow the workflow for that level. Its gates are the owner's decisions:
   don't pass one without the owner's answer.
4. A prompt that hands work to another agent gives the level, the
   specification, the oracles, the techniques required and the rules that
   apply, by ID. An agent handed work without them reads this page first.
5. The PR carries the evidence block and cites rule IDs ("LT-2, LT-5").
6. A reviewer, person or agent, treats a missing red phase, a weakened
   assertion or an expected value copied from the implementation as a
   blocking finding.

## Verification levels

A change takes the level of its riskiest part. When unsure, take the higher
one.

| Level | Covers | Examples |
| --- | --- | --- |
| **V0** Trivial | No change in behaviour | Docs, comments, renames, formatting |
| **V1** Ordinary | Low-risk behaviour that publishes and stores nothing | Templates and CSS, admin wording, read-only scripts |
| **V2** Consequential | Business rules, data transformations, schema migrations, contracts between parts, and build or deploy settings that change what is served | API shapes, previews, uploads, a frontend's data mapping, deployment routes, a dependency upgrade |
| **V3** Moat | Permissions and sign-in; publishing and approval; audit and evidence records; data migrations, triggers, raw SQL, transaction handling, bulk writes and data moves; anything that could fail silently; regulated content | Approvals, credential expiry, sign-in, a database move, a bulk import |

This repo's surfaces are listed in `this-repo.md`.

## Techniques by level

✓ means required. A condition means required when it holds. – means not
required.

| Technique | V0 | V1 | V2 | V3 |
| --- | --- | --- | --- | --- |
| The tests the change touches pass (LT-18) | ✓ | ✓ | ✓ | ✓ |
| Written acceptance criteria | – | ✓ (short) | ✓ | ✓, accepted by the owner (G1) |
| Red phase recorded | – | ✓ | ✓ | ✓, in a commit of its own |
| Unit tests | – | ✓ | ✓ | ✓ |
| Integration tests on a real database | – | If it reads or writes the database | ✓ | ✓ |
| A regression test for each defect fixed | – | ✓ | ✓ | ✓ |
| Characterization tests before a refactor | – | If refactoring | ✓ | ✓ |
| Proof the tests catch defects (LT-6) | – | Fix-revert check | Hand mutants | Mutation run, or hand mutants for every criterion; survivors explained |
| Property-based tests | – | – | For each stated invariant | For each stated invariant |
| Fault injection | – | – | Each external call or I/O | As V2, plus database errors and interrupted runs |
| Concurrency tests | – | – | If state is shared | If state is shared |
| Contract tests | – | If it crosses a boundary | If it crosses a boundary | If it crosses a boundary |
| CLI smoke run on realistic data | – | – | Nontrivial services | ✓ |
| End-to-end tests | – | – | If a user flow changes | Each flow it touches |
| An oracle beyond the specification's table: differential, metamorphic, model or observer | – | – | – | At least one |
| Tests written apart from the code (LT-15) | – | – | Recommended | ✓ |

The CLI smoke run isn't needed for pure calculations, value objects or
trivial CRUD. Integration tests on a real database apply only when this repo
has a database (`this-repo.md`).

## The workflow

**W1. Classify.** The level, and which variant applies. A line in the plan.

**W2. Specify.** Acceptance criteria as Given/When/Then or a table of cases;
the invariants (what always holds); what's out of scope; and where each
criterion comes from. Ask about anything the sources don't settle (LT-4).

> **Gate G1** (V3, and any change to a requirement): the owner accepts the
> specification before tests are written.

**W3. Choose oracles.** For each criterion, how a test will know the right
answer without asking the implementation. Name the criteria that have no
independent oracle: they're the weakest evidence.

**W4. Write the failing tests.** At V3 a separate context writes them
(LT-15).

**W5. Check the red phase.** Run the new tests before writing any code. Each
must fail for the reason the specification gives: an assertion about
behaviour, not an import error, a missing fixture or a typo. Record the
command and the failures. At V3, commit the failing tests on their own. A
new test that passes at once is either characterizing behaviour that already
exists (say so) or vacuous (fix it).

**W6. Implement.** Write the least code that passes. Don't edit the tests; if
one looks wrong, stop and say why (LT-3). Behaviour lives in a module that
runs without a request or a browser (LT-12).

**W7. Verify.** The tests the change touches, widened as LT-18 says, then the level's proof that the tests catch
defects, then its other techniques. Record counts and surviving mutants.

**W8. Smoke run.** Run the real behaviour on realistic data. Reads may use a
local copy. Anything that writes uses the throwaway database named in
`this-repo.md`. Never write to a demo database, a client database, or
production.

**W9. Turn observations into tests.** Each defect or surprise from W8 becomes
a regression test, red first (LT-8), or a written "not a defect, because …".

**W10. Adapters.** Views, HTTP, the admin, and scheduled jobs. Contract tests
where one part hands data to another. Then end-to-end tests for each user
flow that changed.

**W11. Evidence and review.** The PR's evidence block.

> **Gate G2** (V3): the owner reviews the diff and the evidence before the PR
> merges.

### Variants

- **Bug fix.** Reproduce it first, as a failing test at the lowest level that
  shows it. Fix it. Then undo the fix, watch the test fail, and restore it.
- **Refactor or replacement.** Characterization tests first: they pass on the
  old code, and pass unchanged on the new. They state what is, not what's
  right.
- **Spike or lab.** Throwaway code that answers a question skips W4 to W10.
  Say that it is a spike. None of its code is kept without going through the
  workflow.

Tests added to code that already exists are characterization tests. They pin
current behaviour, including bugs, and they cannot satisfy "red first." Check
the behaviour against a spec first, then pin the agreed behaviour, and prove
the tests with mutants.

## The rules

| ID | Rule |
| --- | --- |
| LT-1 | Specification first |
| LT-2 | Red before green |
| LT-3 | Assertion integrity |
| LT-4 | Specification integrity |
| LT-5 | Oracle independence |
| LT-6 | Prove the tests catch defects |
| LT-7 | Evidence discipline |
| LT-8 | Regression preservation |
| LT-9 | Human oversight at the gates |
| LT-10 | Scope discipline |
| LT-11 | Real infrastructure in integration tests |
| LT-12 | Service first, thin adapters |
| LT-13 | Moats outlive implementations |
| LT-14 | Deterministic tests |
| LT-15 | Tests written apart from the code at V3 |
| LT-16 | Upstream work meets upstream's rules and ours |
| LT-18 | Run what the change touches; offer the whole suite |

### LT-1: Specification first

No production code before its acceptance criteria are written down, in the
plan, the PR or the tests' docstrings, each traceable to where it came from.

### LT-2: Red before green

Every new test is seen failing, for the expected reason, before the code that
passes it exists. Collection, import and fixture errors don't count as red.

### LT-3: Assertion integrity

Never make a test pass by weakening it. That includes deleting it, skipping
it, marking it xfail, loosening a tolerance, widening an expected exception,
asserting less, and changing a fixture so the failing case disappears. A test
changed after its red phase gets a reason in the PR.

### LT-4: Specification integrity

Never invent, drop or reinterpret a requirement silently. When the sources
are silent or ambiguous, ask. When the work shows a requirement is wrong,
propose the change.

### LT-5: Oracle independence

Expected values come from the specification, a hand-worked example, an
invariant or an independent reference. They never come from running the code
under test and pasting its output. A person approves snapshot and golden
files line by line, when they're created and whenever they change.

### LT-6: Prove the tests catch defects

The tests that matter are shown to fail when the code is wrong, at the
level's strength.

- **Fix-revert check** (defect fixes from V1 up): undo the fix; the new test
  must fail; restore the fix.
- **Hand mutants** (V2): for each acceptance criterion, change the code so
  that criterion breaks, run the tests, record whether one fails, and revert.
  Useful mutants: flip a comparison; drop a condition or a filter; return
  early; swap two arguments; move a time boundary by one second or one day;
  catch and ignore an error.
- **Mutation run** (V3, once a tool is adopted): the tool mutates the changed
  files. Record the score and explain each survivor. Until a tool is adopted,
  V3 uses hand mutants for every criterion and every boundary.

Record a table with the file, the mutation, and the test that caught it or
"survived". Explain each survivor. Leave no mutant in the code.

### LT-7: Evidence discipline

Label every claim about behaviour:

| Label | Means |
| --- | --- |
| **Observed** | Ran it and saw it. Give the command and the output |
| **Reproduced** | A defect shown by a test or script anyone can rerun |
| **Read** | What source code or docs say, not run |
| **Inferred** | A conclusion reasoned from reading or from other observations, not run |
| **Unknown** | Not established |

A claim about runtime behaviour or severity needs Observed or Reproduced.
Without either, write "Read: …, not run."

### LT-8: Regression preservation

Every defect found becomes a test that fails without the fix and stays in the
suite.

### LT-9: Human oversight at the gates

The owner decides requirements, V3 specifications (G1), architectural
choices, waivers, and correctness claims with consequences. The owner also
reviews V3 diffs before they merge (G2). Agents propose these; they don't
decide them.

### LT-10: Scope discipline

Change only what the task needs. No unrelated refactors, renames or
formatting sweeps, and no new dependency without the owner's OK.

### LT-11: Real infrastructure in integration tests

Integration tests run on the real database engine this product uses, named in
`this-repo.md`, and on real files in temporary folders. Mock only what we
don't run: third-party services, the clock and randomness. Never mock the
code under test, or the database in an integration test. Wagtail's own copy
of this rule names PostgreSQL and SQLite because those are its engines.

### LT-12: Service first, thin adapters

Behaviour lives in a module that runs without a request, the admin or a
browser, and it's tested there first. Views, commands and frontends adapt it
and hold no business rules.

### LT-13: Moats outlive implementations

A moat's tests check behaviour through public surfaces and observable state,
not private functions or call order. A rewrite then passes them unedited.
Changing or removing an expectation needs the owner's OK.

### LT-14: Deterministic tests

A test gives the same result on every run. Fix the clock, seed randomness
and print the seed on failure, control ordering and the network, and wait
for conditions rather than sleeping. A flaky test is a defect to fix, not a
run to repeat.

### LT-15: Tests written apart from the code at V3

At V3, a separate agent context writes the tests from the specification
without seeing the implementation, and the implementer doesn't edit them
(LT-3). It's recommended at V2. When one context must do both, it writes and
commits the tests before writing any implementation, and says so in the PR.

The four roles, each in its own context:

1. **Specification.** The owner, or the planning agent once the owner has
   accepted it (G1).
2. **Test author.** Gets the specification, the public interfaces it may use,
   and this plan. It doesn't get the implementation plan.
3. **Implementer.** Gets the specification and the red tests. It may not edit
   the tests.
4. **Reviewer.** Checks the tests against the specification, and reads the
   mutation table.

### LT-16: Upstream work meets upstream's rules and ours

A contribution to another project follows that project's contribution guide,
test conventions and policy on AI tools, and is held to V3 here. The owner
writes all public text and submits the contribution. Agents never post
upstream.

### LT-18: Run what the change touches; offer the whole suite

**Rule:** while working, run the tests the change touches, not the whole
suite. Run a wider set when the change reaches further. Run the whole suite
only when the owner chooses it, or where `this-repo.md` makes it a gate, and
offer it before a PR when it makes sense for that PR. `this-repo.md` gives
the commands.

1. **The touched set.** The new and changed tests; the test files for each
   changed module; and the tests that import or exercise those modules
   (search the test folder for the module's name).
2. **While fixing.** After a failure, rerun only what failed until it passes,
   then the touched set once. A run that passed needn't run again if no file
   or installed dependency has changed since.
3. **Widen to the area** (the app, package or suite the change is in) when
   the change touches:
   - a shared test helper, fixture, `conftest.py`, bootstrap or test
     configuration for that area;
   - a module much of the area imports: models, a schema or shared types, a
     core utility, settings;
   - a contract between two parts (run both sides' tests);
   - a rename or move across several files.
4. **Recommend the whole suite**, and say which of these applies, when the
   change touches:
   - dependencies, a lockfile, or a runtime or tool version;
   - test infrastructure for the whole repository: the runner's
     configuration, global setup, the shared test helpers;
   - build, lint, type-check or CI configuration;
   - the database schema, migrations or database setup;
   - a V3 surface;
   - code so widely used that the touched set can't be named with
     confidence;
   - the branch after merging `main` with conflicts, or far behind it.
5. **Before the PR.** Near the end of the work, before opening a PR or
   marking it ready, offer the whole suite as an option: what it covers,
   roughly how long it takes, and whether CI runs it anyway. Recommend it
   when step 4 applies, or when no CI runs it and it hasn't run in this
   thread. Don't offer it for a V0 change. Don't run it without the owner's
   yes, unless `this-repo.md` makes it a gate.
6. **Periodic runs.** When the whole suite hasn't run on `main` for a week
   and no scheduled CI runs it, say so once in the thread and offer it.
7. **Evidence.** The evidence block's **Green** line names what ran:
   "Touched set: `<command>`, 42 passed in 6 s" or "Whole suite: …". Where
   the whole suite didn't run, say so, and where it will (CI, a scheduled
   run, not yet).

**Check:** the evidence names the set that ran and why it covers the change.
A change that step 4 covers either ran the whole suite or says the owner
declined it.

## Kinds of oracle

A test's expected answer comes from one of these, not from the code under
test.

| Oracle | Independent because |
| --- | --- |
| Specification table | Written from the requirement before the code |
| Hand-worked example | Worked by hand, with the working shown |
| Invariant | Holds for every input, so it needs no expected value |
| Round trip | An operation and its inverse |
| Reference implementation | A different implementation that should agree |
| Observer | Reads state by a different path from the one that wrote it |
| Approved golden output | A person approved it once, line by line |
| Metamorphic relation | Relates two runs instead of predicting one |

A V3 change needs at least one oracle beyond the specification's table.

## The evidence block

Every PR that changes code carries this, filled in for its level. At V0 the
level line is enough.

```markdown
## Evidence (LLMTDD)

- **Level:** V2, because … 
- **Specification:** a link, or the criteria here. Assumptions for the owner: none.
- **Oracles:** each criterion, and how a test knows its answer without the code.
- **Red:** the command, the commit, and the failing assertions.
- **Green:** what ran (LT-18), the touched set or the whole suite, the commit, the counts and the duration.
- **Defects caught:** hand mutants, each one caught or survived. Or: fix-revert.
- **Other techniques:** property-based, fault injection, smoke run, as the level requires.
- **Tests changed after red:** none. Or: which test, and why.
- **Claims:** Observed: … Read: … Unknown: …
- **Rules:** which of LT-1 to LT-16 are met, and where one is only partly met.
```
