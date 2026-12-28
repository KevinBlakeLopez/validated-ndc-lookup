# Agent notes

## Product codes (NDCs) become 12 digits on March 7, 2033

The FDA's final rule (91 FR 10749) makes NDCs 6-4-2 from that day and
converts today's codes by adding leading zeros. Labels may show either format
through March 6, 2036. Every tool here that reads, checks, pads or searches NDCs
must take both formats before March 7, 2033. Before changing how NDCs are
read, see `tests/SharedNdcCodesTest.php`: its list is a copy, shared with our
other tools, so change the original first.

## LLMTDD

Before planning a change to code or tests, read [docs/llmtdd/README.md](docs/llmtdd/README.md) in this repository, then [docs/llmtdd/this-repo.md](docs/llmtdd/this-repo.md). State the verification level, V0–V3, in the first plan, and follow that level's workflow. Where the method's examples and this-repo.md disagree about tools or databases, this-repo.md wins. A spike skips the test workflow; say that it is a spike. Depart from a rule only with a reason in the PR that cites the rule id. Do not edit `docs/llmtdd` except `this-repo.md`.

Product notes are in `README.md`.

## Hard edges

[docs/hard-edges.md](docs/hard-edges.md) lists every layer the repository
builds on and links its hard-edges page. Read the pages for the layers a
change touches and cite their IDs in the PR.
