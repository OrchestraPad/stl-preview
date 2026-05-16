import * as THREE from 'three';
import { STLLoader } from 'three/addons/loaders/STLLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const config = window.wcStlPreviewData || {};

let scene, camera, renderer, controls, mesh;
let currentStlUrl = '';
let currentHexColor = '#d9d9d9';

function initViewer() {
    const container = document.querySelector('.wc-stl-preview-container');
    const canvasContainer = document.getElementById('wc-stl-preview-canvas');
    if (!container || !canvasContainer) return;

    // Remove any existing product images (WooCommerce specific logic)
    const productGallery = document.querySelector('.woocommerce-product-gallery');
    if (productGallery) {
        productGallery.style.display = 'none';
    }
    container.style.display = 'block';

    const width = container.clientWidth;
    const height = container.clientHeight || (width * 0.75);

    scene = new THREE.Scene();
    scene.background = new THREE.Color(0xf7f7f7);

    camera = new THREE.PerspectiveCamera(35, width / height, 0.1, 1000);
    camera.position.set(0, -150, 100);

    renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setSize(width, height);
    renderer.setPixelRatio(window.devicePixelRatio);
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    canvasContainer.appendChild(renderer.domElement);

    controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.05;

    // Lighting (Premium Product Style)
    // Weniger Ambient-Licht für mehr Kontrast
    const ambientLight = new THREE.AmbientLight(0xffffff, 0.4);
    scene.add(ambientLight);

    // Hauptlicht von schräg oben vorne
    const dirLight1 = new THREE.DirectionalLight(0xffffff, 1.0);
    dirLight1.position.set(50, 100, 150);
    dirLight1.castShadow = true;
    dirLight1.shadow.mapSize.width = 2048;
    dirLight1.shadow.mapSize.height = 2048;
    dirLight1.shadow.bias = -0.001;
    scene.add(dirLight1);

    // Fill-Light von der anderen Seite (kühler, schwächer)
    const dirLight2 = new THREE.DirectionalLight(0xeef5ff, 0.5);
    dirLight2.position.set(-100, -50, 50);
    scene.add(dirLight2);

    // Rim-Light (Spitzlicht von hinten) für deutliche Kanten
    const rimLight = new THREE.DirectionalLight(0xffffff, 0.6);
    rimLight.position.set(0, 100, -200);
    scene.add(rimLight);

    // Grid / Floor
    const plane = new THREE.Mesh(
        new THREE.PlaneGeometry(1000, 1000),
        new THREE.ShadowMaterial({ opacity: 0.15 })
    );
    plane.receiveShadow = true;
    scene.add(plane);

    window.addEventListener('resize', onWindowResize, false);
    
    animate();
    attachListeners();
}

function attachListeners() {
    if (!config.nameSelector) return;

    const nameInputs = document.querySelectorAll(config.nameSelector);
    nameInputs.forEach(input => {
        input.addEventListener('input', debounce(handleNameChange, 500));
        if (input.value) handleNameChange({ target: input });
    });

    if (config.colorSelector) {
        const colorInputs = document.querySelectorAll(config.colorSelector);
        colorInputs.forEach(input => {
            input.addEventListener('change', handleColorChange);
            input.addEventListener('input', handleColorChange);
            input.addEventListener('click', handleColorChange); // Fallback für manche Swatches
        });
        
        // WooCommerce spezifisch: Wenn Swatch-Plugins das Feld per JavaScript aktualisieren
        if (window.jQuery) {
            window.jQuery(document).on('found_variation', '.variations_form', function() {
                const input = document.querySelector(config.colorSelector);
                if (input && input.value) {
                    handleColorChange({ target: input });
                }
            });
        }

        // Initial check: Finde den ausgewählten Radio-Button oder ein Textfeld/Select mit Wert
        const initialColor = Array.from(colorInputs).find(input => 
            (input.type === 'radio' && input.checked) || 
            (input.type !== 'radio' && input.type !== 'checkbox' && input.value)
        );
        if (initialColor) handleColorChange({ target: initialColor });
    }
}

function handleNameChange(e) {
    const val = e.target.value.trim();
    if (!val) return;

    const stlName = val + '.stl';
    const url = config.stlFolderUrl + stlName;

    if (url !== currentStlUrl) {
        currentStlUrl = url;
        loadSTL(url);
    }
}

function handleColorChange(e) {
    let val = e.target.value.trim().toLowerCase();
    
    if (config.colorMapping && config.colorMapping[val]) {
        val = config.colorMapping[val];
    }
    
    if (/^#[0-9a-f]{6}$/i.test(val) || /^#[0-9a-f]{3}$/i.test(val)) {
        currentHexColor = val;
        if (mesh && mesh.material) {
            mesh.material.color.set(currentHexColor);
        }
    }
}

function loadSTL(url) {
    showLoader(true);
    showError('');

    const loader = new STLLoader();
    loader.load(
        url,
        function (geometry) {
            if (mesh) {
                scene.remove(mesh);
                mesh.geometry.dispose();
                mesh.material.dispose();
                // Wenn wir EdgesGeometry hinzugefügt haben, müssen wir auch deren Geometrie/Material freigeben
                mesh.children.forEach(child => {
                    if (child.isLineSegments) {
                        child.geometry.dispose();
                        child.material.dispose();
                    }
                });
            }

            // Perform auto alignment
            canonicalizeOrientation(geometry);

            // Material mit leichten Glanz für Plastik-Look
            const material = new THREE.MeshStandardMaterial({
                color: currentHexColor,
                roughness: 0.35,
                metalness: 0.1
            });

            mesh = new THREE.Mesh(geometry, material);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            
            // OPTISCHES UPGRADE: Deutliche Kanten
            // Zeichnet subtile dunkle Linien auf scharfe Kanten (größer 25 Grad)
            const edgesGeometry = new THREE.EdgesGeometry(geometry, 25);
            const edgesMaterial = new THREE.LineBasicMaterial({ 
                color: 0x000000, 
                transparent: true, 
                opacity: 0.15 
            });
            const edgesLines = new THREE.LineSegments(edgesGeometry, edgesMaterial);
            mesh.add(edgesLines);
            
            scene.add(mesh);
            
            // Adjust camera to fit
            geometry.computeBoundingSphere();
            const center = geometry.boundingSphere.center;
            const radius = geometry.boundingSphere.radius;
            
            controls.target.copy(center);
            camera.position.set(center.x, center.y - radius * 2, center.z + radius * 1.5);
            controls.update();

            showLoader(false);
        },
        undefined,
        function (error) {
            showLoader(false);
            showError(`Modell "${url.split('/').pop()}" nicht gefunden.`);
            if (mesh) {
                scene.remove(mesh);
                mesh = null;
            }
        }
    );
}

// Math routines for Auto-Alignment (PCA + Skewness)
function canonicalizeOrientation(geometry) {
    geometry.computeBoundingBox();
    const size = new THREE.Vector3();
    geometry.boundingBox.getSize(size);

    // 1. Finde die Ausdehnung der Achsen
    const extents = [
        { axis: 'x', len: size.x },
        { axis: 'y', len: size.y },
        { axis: 'z', len: size.z }
    ];
    extents.sort((a, b) => b.len - a.len); // Absteigend

    // extents[0] = längste Seite (Breite, sollte X sein)
    // extents[1] = mittlere Seite (Höhe, sollte Y sein)
    // extents[2] = kürzeste Seite (Dicke, sollte Z sein)

    const widthAxis = extents[0].axis;
    const heightAxis = extents[1].axis;
    const depthAxis = extents[2].axis;

    // Rotiere in 90-Grad Schritten, um die längste Seite auf X und die kürzeste auf Z zu legen
    if (widthAxis === 'y') {
        geometry.rotateZ(-Math.PI / 2); // Y wird X
    } else if (widthAxis === 'z') {
        geometry.rotateY(Math.PI / 2); // Z wird X
    }

    // Nach der ersten Rotation müssen wir die Bounding Box neu berechnen
    geometry.computeBoundingBox();
    geometry.boundingBox.getSize(size);
    
    // Prüfe, wo jetzt die kürzeste Seite ist (Dicke)
    if (size.y < size.z) {
        geometry.rotateX(Math.PI / 2); // Y wird Z
    }

    // Jetzt ist X die Breite, Y die Höhe, Z die Dicke.
    geometry.computeBoundingBox();
    const center = new THREE.Vector3();
    geometry.boundingBox.getCenter(center);
    geometry.translate(-center.x, -center.y, -center.z);

    // 2. Finde heraus, wo Vorne und Hinten ist (Z-Achse)
    // Wir nutzen wieder die extrem zuverlässige "Schiefe" (Skewness) der Masseverteilung.
    // Die detailreiche Vorderseite hat tausende Vertices (Kurven, Kanten), 
    // während die flache Rückseite nur sehr wenige Vertices hat.
    const pos = geometry.attributes.position;
    const count = pos.count;
    let skewZ = 0;
    
    for(let i=0; i<count; i++) {
        let z = pos.getZ(i);
        skewZ += z*z*z;
    }

    // Wenn skewZ > 0, liegt die stark tessellierte (detaillierte) Vorderseite bei +Z.
    // Nach unserer rotateX(90) Drehung am Ende wird +Z zu +Y (von der Kamera weg).
    // Also müssen wir es um 180 Grad drehen, wenn skewZ > 0 ist!
    if (skewZ > 0) {
        geometry.rotateY(Math.PI);
    }

    // 3. Finde heraus, ob das Modell auf dem Kopf steht (Y-Achse)
    // Wir entfernen die Skewness-Prüfung für die Y-Achse! 
    // Namen wie "Alma", "ally" oder "villa" sind natürlich bodenlastig.
    // Wenn wir sie aufgrund von skewY < 0 drehen, stellen wir sie künstlich auf den Kopf.
    // Da wir zuvor nur 90-Grad-Drehungen anhand der Bounding-Box gemacht haben, 
    // bleibt die originale "Oben"-Ausrichtung des Designers erhalten.
    
    // 4. Drehe das Modell hoch, damit es in die Kamera schaut
    // Die Kamera ist bei Y=-150, Z=100 und schaut auf den Ursprung.
    // Wir wollen, dass die Vorderseite (+Z) in Richtung der Kamera (-Y) schaut.
    geometry.rotateX(Math.PI / 2);

    // 5. Auf den Boden stellen
    geometry.computeBoundingBox();
    const newMin = geometry.boundingBox.min;
    geometry.translate(0, 0, -newMin.z);
    
    geometry.computeVertexNormals();
}

function showLoader(show) {
    const l = document.querySelector('.wc-stl-preview-loader');
    if(l) l.style.display = show ? 'flex' : 'none';
}

function showError(msg) {
    const e = document.querySelector('.wc-stl-preview-error');
    if(e) {
        e.style.display = msg ? 'block' : 'none';
        e.textContent = msg;
    }
}

function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => { clearTimeout(timeout); func(...args); };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

function onWindowResize() {
    const container = document.querySelector('.wc-stl-preview-container');
    if (!container || !camera || !renderer) return;
    const width = container.clientWidth;
    const height = container.clientHeight || (width * 0.75);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
    renderer.setSize(width, height);
}

function animate() {
    requestAnimationFrame(animate);
    if (controls) controls.update();
    if (renderer && scene && camera) renderer.render(scene, camera);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initViewer);
} else {
    initViewer();
}
