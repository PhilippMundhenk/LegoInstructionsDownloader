# Architecture decision records

Short records of the decisions that shape Studstash. Each states the context, the decision and its
consequences; superseded records stay here with a note.

| # | Decision |
| --- | --- |
| [0001](0001-storage.md) | Plain text files in one data folder, one folder per set |
| [0002](0002-catalog-index.md) | Local catalog: Rebrickable dumps with bucketed plain-text index files |
| [0003](0003-bundled-pdfjs.md) | The instructions viewer uses a bundled pdf.js, copied into the repository |
| [0004](0004-pwa-caching.md) | PWA: network first, a saved copy only as fallback |
| [0005](0005-buildable.md) | What can be built: a precomputed build index, one pass per search, cached results |
| [0006](0006-3d-viewer.md) | 3D models: bundled three.js, LDraw OMR models and an on-demand parts library read from its zip (OMR parts superseded by 0009) |
| [0007](0007-photo-part-suggestions.md) | Part suggestions from a minifigure photo: Brickognize per region, opt-in, mapped to the catalog |
| [0008](0008-studbench-integration.md) | Studbench by URL: CORS on two endpoints for exact origins, a token for the import |
| [0009](0009-omr-by-hand.md) | Models of official sets: a link to the LDraw OMR and an import by hand, several per set (supersedes the OMR parts of 0006) |

Adding a record: copy the template into `NNNN-short-title.md` and add a row here.

```markdown
# NNNN. Title

Date: YYYY-MM-DD · Status: accepted | superseded by NNNN

## Context
## Decision
## Consequences
```
