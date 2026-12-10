// The 3D view of a set's LDraw model (#42): the server packs the model with every part it uses into
// one text (model-api.php?action=model), the bundled three.js (vendor/three, no CDN) draws it with
// its LDrawLoader. Turn it with a finger or the mouse, zoom with two fingers or the wheel; models
// with building steps can be built up step by step. Strings come from <script id="model-i18n">.
(function () {
    'use strict';
    const root = document.getElementById('model');
    if (!root) return;
    const I18N = JSON.parse(document.getElementById('model-i18n').textContent);
    const $ = (id) => document.getElementById(id);
    const message = $('model-message');
    const tr = (key, ...args) => {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    };
    const show = (text) => {
        message.textContent = text;
        message.hidden = false;
    };

    // advanced mode (#14): removing this model (#203: a set can have several)
    const remove = $('model-remove');
    if (remove) {
        remove.addEventListener('click', async () => {
            if (!window.confirm(I18N['model.confirm_remove'])) return;
            const status = $('model-status');
            try {
                const res = await fetch('model-api.php?action=remove', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
                    body: new URLSearchParams({ set_id: remove.dataset.setId, n: remove.dataset.n }).toString(),
                });
                const data = await res.json();
                if (data.ok) {
                    window.location.href = 'set.php?id=' + encodeURIComponent(remove.dataset.setId);
                    return;
                }
                status.textContent = tr('model.error', data.error);
            } catch (err) {
                status.textContent = tr('status.network_error', err.message);
            }
        });
    }

    function hasWebgl() {
        const canvas = document.createElement('canvas');
        return Boolean(canvas.getContext('webgl2') || canvas.getContext('webgl'));
    }

    async function start() {
        if (!hasWebgl()) {
            show(I18N['model.no_webgl']);
            return;
        }
        const res = await fetch(root.dataset.src);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const missing = Number(res.headers.get('X-Studstash-Missing') || '0');
        const text = await res.text();
        const [THREE, { LDrawLoader }, { LDrawConditionalLineMaterial }, { OrbitControls }] = await Promise.all([
            import('../vendor/three/three.module.js'),
            import('../vendor/three/LDrawLoader.js'),
            import('../vendor/three/LDrawConditionalLineMaterial.js'),
            import('../vendor/three/OrbitControls.js'),
        ]);
        const loader = new LDrawLoader();
        loader.setConditionalLineMaterial(LDrawConditionalLineMaterial);
        try {
            await loader.preloadMaterials(root.dataset.colours);
        } catch {
            // no colour table yet (no OMR model, no parts library): the parts get the default colour
            loader.addDefaultMaterials();
        }
        const group = await new Promise((resolve, reject) => loader.parse(text, resolve, reject));
        // LDraw's y axis points down
        group.rotation.x = Math.PI;

        const scene = new THREE.Scene();
        scene.background = new THREE.Color(getComputedStyle(root).backgroundColor);
        scene.add(new THREE.HemisphereLight(0xffffff, 0x606060, 2.5));
        const sun = new THREE.DirectionalLight(0xffffff, 1.5);
        sun.position.set(1, 2, 1.5);
        scene.add(sun);
        scene.add(group);
        // preserveDrawingBuffer: the tests compare the drawn pixels of two steps
        const renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.domElement.setAttribute('role', 'img');
        renderer.domElement.setAttribute('aria-label', root.dataset.label);
        root.appendChild(renderer.domElement);
        const camera = new THREE.PerspectiveCamera(40, 1, 1, 1e6);
        const controls = new OrbitControls(camera, renderer.domElement);
        const render = () => renderer.render(scene, camera);
        controls.addEventListener('change', render);

        const resize = () => {
            const width = root.clientWidth;
            const height = root.clientHeight;
            renderer.setSize(width, height);
            camera.aspect = width / height;
            camera.updateProjectionMatrix();
            render();
        };
        // the camera looks at the whole model from the front, a little from above and the side
        const box = new THREE.Box3().setFromObject(group);
        const size = box.getSize(new THREE.Vector3()).length() || 100;
        const center = box.getCenter(new THREE.Vector3());
        const fit = () => {
            controls.target.copy(center);
            camera.position.copy(center).add(new THREE.Vector3(0.55, 0.5, 0.9).normalize().multiplyScalar(size * 1.2));
            camera.near = size / 100;
            camera.far = size * 100;
            camera.updateProjectionMatrix();
            controls.update();
            render();
        };
        window.addEventListener('resize', resize);
        resize();
        fit();
        message.hidden = true;
        const reset = $('model-reset');
        reset.disabled = false;
        reset.addEventListener('click', fit);
        if (missing > 0) {
            const note = $('model-missing');
            note.textContent = tr('model.missing', missing);
            note.hidden = false;
        }

        // building steps (0 STEP in the model): every group knows the step it belongs to
        const steps = group.userData.numBuildingSteps || 1;
        if (steps < 2) return;
        let step = steps;
        const label = $('model-step');
        const prev = $('model-prev');
        const next = $('model-next');
        const showStep = (n) => {
            step = Math.max(1, Math.min(steps, n));
            group.traverse((c) => {
                if (c.isGroup) c.visible = c.userData.buildingStep < step;
            });
            label.textContent = tr('model.step_of', step, steps);
            prev.disabled = step === 1;
            next.disabled = step === steps;
            render();
        };
        prev.addEventListener('click', () => showStep(step - 1));
        next.addEventListener('click', () => showStep(step + 1));
        $('model-all').addEventListener('click', () => showStep(steps));
        $('model-steps').hidden = false;
        showStep(steps);
    }

    start().catch((err) => {
        show(I18N['model.failed']);
        console.warn('3D model:', err);
    });
})();
