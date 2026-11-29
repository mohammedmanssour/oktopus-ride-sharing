## Where the current design lives

Learn the current design from these sources:

1. `GLOSSARY.md`: the meaning of each domain term.
2. `docs/adr/`: hard decisions and the reasons for them.
3. `ROADMAP.md`: the rules of each step.
4. `.ai/rules/`: code conventions.
5. The tests: what the code does now.

A GitHub issue is a work order, frozen on the day it was written; later decisions do not edit it. Read an issue only for the work you start now.

When you implement an issue:

- Cover every item in its "Build", "Rules" and "Done when" sections with a test, so the rule outlives the issue.
- Before its step closes, compare the step's "Rules" in `ROADMAP.md` with the final decisions, and propose an edit where they differ.

