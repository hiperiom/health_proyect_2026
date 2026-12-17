<?php

use App\Support\RichTextSanitizer;

it('preserves allowed clinical formatting tags without attributes', function () {
    $input = '<p class="text-danger" style="color:red">Paciente con <strong>fiebre alta</strong>, <em>tos seca</em> y <u>malestar general</u>.</p>'
        .'<h3>Antecedentes</h3><h4>Alergias</h4>'
        .'<ul><li>Penicilina</li></ul><ol><li>Ibuprofeno 400mg<br>cada 8 horas</li></ol>'
        .'<blockquote>Control en 48h</blockquote><hr>';

    $sanitized = RichTextSanitizer::sanitize($input);

    expect($sanitized)->toBe(
        '<p>Paciente con <strong>fiebre alta</strong>, <em>tos seca</em> y <u>malestar general</u>.</p>'
        .'<h3>Antecedentes</h3><h4>Alergias</h4>'
        .'<ul><li>Penicilina</li></ul><ol><li>Ibuprofeno 400mg<br>cada 8 horas</li></ol>'
        .'<blockquote>Control en 48h</blockquote><hr>'
    );
});

it('removes dangerous tags, event handlers, and javascript urls', function () {
    $input = '<p onclick="alert(1)">Texto <b onmouseover="steal()">seguro</b></p>'
        .'<script>alert("xss")</script>'
        .'<iframe src="https://evil.example"></iframe>'
        .'<svg onload="alert(2)"><path d="M0 0"></path></svg>'
        .'<style>body{display:none}</style>'
        .'<a href="javascript:alert(3)">Enlace malicioso</a>';

    $sanitized = RichTextSanitizer::sanitize($input);

    expect($sanitized)
        ->not->toContain('<script')
        ->not->toContain('<iframe')
        ->not->toContain('<svg')
        ->not->toContain('<style')
        ->not->toContain('onclick')
        ->not->toContain('onmouseover')
        ->not->toContain('javascript:')
        ->toBe('<p>Texto <b>seguro</b></p>Enlace malicioso');
});

it('remaps h1 and h2 headings to h3 and unwraps benign wrappers', function () {
    $input = '<h1>Motivo</h1><h2>Evaluación</h2><div><span>Detalle <i>clínico</i></span></div>';

    expect(RichTextSanitizer::sanitize($input))
        ->toBe('<h3>Motivo</h3><h3>Evaluación</h3>Detalle <i>clínico</i>');
});

it('collapses empty or whitespace-only markup to null', function () {
    expect(RichTextSanitizer::sanitize(null))->toBeNull()
        ->and(RichTextSanitizer::sanitize(''))->toBeNull()
        ->and(RichTextSanitizer::sanitize('   '))->toBeNull()
        ->and(RichTextSanitizer::sanitize('<p></p>'))->toBeNull()
        ->and(RichTextSanitizer::sanitize('<p><br></p>'))->toBeNull()
        ->and(RichTextSanitizer::sanitize('<p>&nbsp;  </p>'))->toBeNull();
});

it('preserves legacy plain text strings with clinical symbols', function () {
    expect(RichTextSanitizer::sanitize('Temp < 38.5 & > 36 °C'))
        ->toBe('Temp < 38.5 & > 36 °C');
});

it('extracts clean plain text for search and summaries', function () {
    $html = '<p><strong>Motivo:</strong> Dolor torácico &amp; disnea</p><ul><li>Reposo</li><li>ECG</li></ul>';

    expect(RichTextSanitizer::toPlainText($html))
        ->toBe('Motivo: Dolor torácico & disnea Reposo ECG')
        ->and(RichTextSanitizer::toPlainText('<p><br></p>'))->toBe('')
        ->and(RichTextSanitizer::toPlainText(null))->toBe('');
});
