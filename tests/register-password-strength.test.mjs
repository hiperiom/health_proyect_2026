import assert from 'node:assert/strict';
import path from 'node:path';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-register-password'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { evaluatePasswordStrength } = await server.ssrLoadModule(
    '/resources/js/lib/passwordStrength.ts',
);
const { default: RegisterPage } = await server.ssrLoadModule(
    '/resources/js/pages/auth/Register.vue',
);

function getRequirement(result, key) {
    return result.requirements.find((item) => item.key === key);
}

test('evaluatePasswordStrength returns empty state for blank input', () => {
    const result = evaluatePasswordStrength('', '');

    assert.equal(result.score, 0);
    assert.equal(result.maxScore, 5);
    assert.equal(result.ratio, 0);
    assert.equal(result.level, 'empty');
    assert.equal(result.allStrengthMet, false);
    assert.equal(result.matchesConfirmation, false);
    assert.equal(result.isReady, false);
    assert.equal(result.requirements.length, 6);
    assert.ok(result.requirements.every((item) => item.met === false));
});

test('evaluatePasswordStrength checks each requirement individually', () => {
    const lowercaseOnly = evaluatePasswordStrength('abcdefg', '');
    assert.equal(getRequirement(lowercaseOnly, 'minLength').met, false);
    assert.equal(getRequirement(lowercaseOnly, 'uppercase').met, false);
    assert.equal(getRequirement(lowercaseOnly, 'lowercase').met, true);
    assert.equal(getRequirement(lowercaseOnly, 'number').met, false);
    assert.equal(getRequirement(lowercaseOnly, 'special').met, false);
    assert.equal(getRequirement(lowercaseOnly, 'matches').met, false);
    assert.equal(lowercaseOnly.score, 1);
    assert.equal(lowercaseOnly.level, 'weak');

    const withLengthAndUpper = evaluatePasswordStrength('ABCDEFGH', '');
    assert.equal(getRequirement(withLengthAndUpper, 'minLength').met, true);
    assert.equal(getRequirement(withLengthAndUpper, 'uppercase').met, true);
    assert.equal(getRequirement(withLengthAndUpper, 'lowercase').met, false);
    assert.equal(withLengthAndUpper.score, 2);
    assert.equal(withLengthAndUpper.level, 'weak');

    const medium = evaluatePasswordStrength('Clinica2', '');
    assert.equal(getRequirement(medium, 'number').met, true);
    assert.equal(getRequirement(medium, 'special').met, false);
    assert.equal(medium.score, 4);
    assert.equal(medium.level, 'medium');
    assert.equal(medium.allStrengthMet, false);
});

test('evaluatePasswordStrength recognizes Spanish accented letters and symbols', () => {
    const result = evaluatePasswordStrength('Ñandu#99', 'Ñandu#99');

    assert.equal(getRequirement(result, 'uppercase').met, true);
    assert.equal(getRequirement(result, 'lowercase').met, true);
    assert.equal(getRequirement(result, 'number').met, true);
    assert.equal(getRequirement(result, 'special').met, true);
    assert.equal(getRequirement(result, 'matches').met, true);
    assert.equal(result.score, 5);
    assert.equal(result.level, 'strong');
    assert.equal(result.isReady, true);

    const lowerEnie = evaluatePasswordStrength('1234567ñ', '1234567ñ');
    assert.equal(getRequirement(lowerEnie, 'lowercase').met, true);
    assert.equal(getRequirement(lowerEnie, 'uppercase').met, false);
});

test('evaluatePasswordStrength detects confirmation mismatch and full readiness', () => {
    const mismatch = evaluatePasswordStrength('Clinica#2026', 'Clinica#2027');
    assert.equal(mismatch.allStrengthMet, true);
    assert.equal(mismatch.matchesConfirmation, false);
    assert.equal(mismatch.isReady, false);
    assert.equal(mismatch.level, 'strong');
    assert.equal(getRequirement(mismatch, 'matches').met, false);

    const ready = evaluatePasswordStrength('Clinica#2026', 'Clinica#2026');
    assert.equal(ready.allStrengthMet, true);
    assert.equal(ready.matchesConfirmation, true);
    assert.equal(ready.isReady, true);
    assert.equal(ready.ratio, 1);
    assert.equal(getRequirement(ready, 'matches').met, true);
});

test('Register page SSR renders strength progress bar, placeholders, and all 6 checklist labels', async () => {
    const result = await createInertiaApp({
        page: {
            component: 'auth/Register',
            props: {
                name: 'MedicalApp',
                passwordRules: 'minlength: 8; required: lower; required: upper; required: digit; required: special;',
            },
            url: '/register',
            version: null,
        },
        resolve: () => RegisterPage,
        render: renderToString,
        setup: ({ App, props: pageProps, plugin }) =>
            createSSRApp({ render: () => h(App, pageProps) }).use(plugin),
    });

    const html = result.body;

    assert.match(html, /placeholder="Mínimo 8 caracteres"/);
    assert.match(html, /placeholder="Repite tu contraseña"/);
    assert.match(html, /role="progressbar"/);
    assert.match(html, /aria-label="Fortaleza de la contraseña"/);
    assert.match(html, /aria-describedby="register-password-requirements"/);
    assert.match(html, /Al menos 8 caracteres/);
    assert.match(html, /Una letra mayúscula/);
    assert.match(html, /Una letra minúscula/);
    assert.match(html, /Un número/);
    assert.match(html, /Un carácter especial \(!@#\$%\)/);
    assert.match(html, /Las contraseñas coinciden/);
});
