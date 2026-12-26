# Taxmod Development («Entwicklung»)

Development for the [Taxonomy Modeller](https://github.com/sfambach/wp-taxonomy-modeler), shown inside the logistics
navigation of [Taxmod Stock](https://github.com/sfambach/wp_tax_stock) under **Entwicklung › Projekte**.

- A **project** collects everything about one thing: its type, its subject (a revision, a bought device, a parts list or none),
  the steps of its type, its texts and pictures.
- A **test plan** sits at the subject: at the revision, or inherited from the hardware category. The test itself runs in the
  logistics (manufacturing, goods receipt, repair).
- The **post** is generated once, at the end, from the project's template: base + project type + topic. Data stay live,
  copied text is never overwritten silently.
- The template engine (`src/Core/Template`) knows nothing of the logistics, so it can later become a WordPress plugin of its own.

Concept: `entwicklung/konzept-entwicklungsmodul.md` and `entwicklung/bauplan.md` in the project files.

## Requirements

- Taxonomy Modeller 1.9.0 or later.
- The model act B1 (project types, workflow steps, building blocks, section texts). The module reads every node, field and value by role name from the modeller's role table (D-1394); `roles-live.json` offers the ids of fambach.net to it once per release. Until all of them are there, the page lists the missing roles.

## Layout

- `src/Core`: domain, no WordPress.
- `src/WordPress`: the boundary: rights, pages, filters.
- `tests/Core`: PHPUnit, no WordPress.

## Authors

- **Stefan Fambach** (SteFam) – idea and concept, review and testing – https://www.fambach.net
- **Claude** (Anthropic AI) – implementation, via Claude Code

## AI disclosure

This project is built with AI assistance. Stefan Fambach had the idea, wrote the concept and reviews and tests every change; the implementation (code and documentation) is written largely by Claude (Anthropic) via Claude Code.

## License

Copyright © 2026 Stefan Fambach. Licensed under the [PolyForm Noncommercial License 1.0.0](https://polyformproject.org/licenses/noncommercial/1.0.0) — see `LICENSE.md`.
