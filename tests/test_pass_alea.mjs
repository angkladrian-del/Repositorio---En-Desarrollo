/**
 * Pruebas unitarias verificables para Pass_Alea (05-PassAlea-SecurityTool/js/app.js)
 * Ejecutar con: node tests/test_pass_alea.mjs
 */
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { webcrypto } from 'node:crypto';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const appJsPath = path.resolve(__dirname, '../05-PassAlea-SecurityTool/js/app.js');
const code = fs.readFileSync(appJsPath, 'utf8');

function createDummyEl(extra = {}) {
    return {
        value: '16',
        min: '6',
        max: '32',
        checked: true,
        textContent: '',
        innerHTML: '',
        style: {},
        classList: {
            add() {},
            remove() {},
            toggle() {}
        },
        addEventListener() {},
        dispatchEvent() {},
        closest() { return createDummyEl(); },
        ...extra
    };
}

const elements = {
    lengthSlider: createDummyEl({ value: '16', min: '6', max: '32' }),
    lengthBadge: createDummyEl(),
    passText: createDummyEl(),
    passDisplay: createDummyEl(),
    btnGenerate: createDummyEl(),
    btnCopy: createDummyEl(),
    toast: createDummyEl(),
    strengthLabel: createDummyEl(),
    chkUpper: createDummyEl({ checked: true }),
    chkLower: createDummyEl({ checked: true }),
    chkNumbers: createDummyEl({ checked: true }),
    chkSymbols: createDummyEl({ checked: true })
};

const sandbox = {
    crypto: webcrypto,
    navigator: {},
    Event: class { constructor(t) { this.type = t; } },
    setTimeout,
    clearTimeout,
    document: {
        getElementById: (id) => elements[id] || createDummyEl(),
        querySelectorAll: () => [],
        addEventListener: () => {},
        createElement: () => createDummyEl(),
        body: { appendChild() {}, removeChild() {} }
    }
};

vm.runInNewContext(code, sandbox, { filename: 'app.js' });

// 1. Validar generación sin categorías seleccionadas
assert.equal(sandbox.generatePassword(16, false, false, false, false), '', 'Sin pools activos debe devolver cadena vacía');

// 2. Validar longitud exacta y regla anti-repetición adyacente en 50 muestras
for (let i = 0; i < 50; i++) {
    const pwd = sandbox.generatePassword(18, true, true, true, true);
    assert.equal(pwd.length, 18, 'La longitud generada debe ser exactamente 18');

    for (let j = 1; j < pwd.length; j++) {
        const prev = pwd[j - 1];
        const curr = pwd[j];
        assert.notEqual(
            sandbox.classify(prev),
            sandbox.classify(curr),
            `No deben repetirse categorías consecutivas (${prev}${curr}) en ${pwd}`
        );
        assert.notEqual(prev, curr, `No deben repetirse caracteres idénticos (${prev}${curr})`);
    }
}

// 3. Validar cálculo de fortaleza
assert.equal(sandbox.calcStrength(''), 0);
assert.equal(sandbox.calcStrength('Ab1!'), 0, 'Menor a 6 caracteres debe puntuar 0');
assert.equal(sandbox.calcStrength('abcdef'), 1);
assert.equal(sandbox.calcStrength('Aa1!Bb2@Cc3#Dd4$'), 4);

// 4. Validar escape HTML
assert.equal(sandbox.escHtml('<script>&'), '&lt;script&gt;&amp;');

console.log('PASS: 4 suites de prueba en Pass_Alea verificadas correctamente.');
