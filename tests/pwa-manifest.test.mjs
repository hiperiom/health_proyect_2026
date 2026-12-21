import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';

function readPngDimensions(filePath) {
    const buffer = fs.readFileSync(filePath);
    const signature = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
    assert.ok(buffer.subarray(0, 8).equals(signature), `${filePath} must be a valid PNG`);

    return {
        width: buffer.readUInt32BE(16),
        height: buffer.readUInt32BE(20),
        bytes: buffer.length,
    };
}

test('manifest.webmanifest meets cross-device PWA installability requirements', () => {
    const manifestPath = path.resolve('public/manifest.webmanifest');
    const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));

    assert.equal(manifest.id, '/');
    assert.equal(manifest.start_url, '/');
    assert.equal(manifest.scope, '/');
    assert.equal(manifest.display, 'standalone');
    assert.equal(manifest.orientation, 'any');
    assert.equal(manifest.lang, 'es');
    assert.equal(manifest.dir, 'ltr');
    assert.ok(Array.isArray(manifest.display_override) && manifest.display_override.includes('standalone'));
    assert.ok(Array.isArray(manifest.categories) && manifest.categories.includes('medical'));
    assert.doesNotMatch(manifest.description, /asistencia laboral/i);

    assert.ok(Array.isArray(manifest.icons) && manifest.icons.length >= 5);

    const hasPng = (sizes, purpose) =>
        manifest.icons.some(
            (icon) => icon.type === 'image/png' && icon.sizes === sizes && icon.purpose === purpose,
        );

    assert.ok(hasPng('192x192', 'any'), 'Must declare 192x192 PNG icon with purpose any');
    assert.ok(hasPng('512x512', 'any'), 'Must declare 512x512 PNG icon with purpose any');
    assert.ok(hasPng('192x192', 'maskable'), 'Must declare 192x192 PNG icon with purpose maskable');
    assert.ok(hasPng('512x512', 'maskable'), 'Must declare 512x512 PNG icon with purpose maskable');

    for (const icon of manifest.icons) {
        const filePath = path.resolve('public', icon.src.replace(/^\//, ''));
        assert.ok(fs.existsSync(filePath), `Icon file missing: ${filePath}`);

        if (icon.type === 'image/png') {
            const [expectedW, expectedH] = icon.sizes.split('x').map(Number);
            const actual = readPngDimensions(filePath);
            assert.equal(actual.width, expectedW, `${icon.src} width mismatch`);
            assert.equal(actual.height, expectedH, `${icon.src} height mismatch`);
            assert.ok(actual.bytes > 0, `${icon.src} must not be empty`);
        }
    }
});

test('app.blade.php and .htaccess include cross-device PWA metadata and MIME/cache headers', () => {
    const blade = fs.readFileSync(path.resolve('resources/views/app.blade.php'), 'utf8');
    assert.match(blade, /viewport-fit=cover/);
    assert.match(blade, /name="theme-color"\s+media="\(prefers-color-scheme:\s*light\)"\s+content="#0d9488"/);
    assert.match(blade, /name="theme-color"\s+media="\(prefers-color-scheme:\s*dark\)"\s+content="#0b1220"/);
    assert.match(blade, /name="mobile-web-app-capable"\s+content="yes"/);
    assert.match(blade, /name="apple-mobile-web-app-capable"\s+content="yes"/);
    assert.match(blade, /name="apple-mobile-web-app-status-bar-style"\s+content="default"/);
    assert.match(blade, /name="apple-mobile-web-app-title"/);
    assert.match(blade, /rel="manifest"\s+href="\/pwa\/manifest\.webmanifest"\s+crossorigin="use-credentials"/);

    const sw = fs.readFileSync(path.resolve('public/sw.js'), 'utf8');
    assert.match(sw, /medicaraguaney-pwa-v3/);
    assert.match(sw, /request\.mode\s*===\s*'navigate'/);
    assert.match(sw, /Response\.error\(\)/);

    const htaccess = fs.readFileSync(path.resolve('public/.htaccess'), 'utf8');
    assert.match(htaccess, /AddType\s+application\/manifest\+json\s+\.webmanifest/);
    assert.match(htaccess, /<Files\s+"sw\.js">[\s\S]*?no-cache/);
});
