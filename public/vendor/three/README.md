# three.js (bundled)

[three.js](https://threejs.org/) r187 (npm package `three` 0.187.0, MIT, see `LICENSE`). It draws the
3D models of sets (#42, [ADR 0006](../../../docs/adr/0006-3d-viewer.md)) and is served from here, never
from a CDN, so the 3D view works offline.

Files:

- `three.module.js`, `three.core.js` from `build/`, unchanged;
- `LDrawLoader.js` (`examples/jsm/loaders/`), `OrbitControls.js` (`examples/jsm/controls/`) and
  `LDrawConditionalLineMaterial.js` (`examples/jsm/materials/`). The only change: their
  `from 'three';` import reads `from './three.module.js';`, because the page has no import map
  (its Content-Security-Policy allows no inline script).

Update: see "Updating three.js" in `docs/DEVELOPMENT.md`.
