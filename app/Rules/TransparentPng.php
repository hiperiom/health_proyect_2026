<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class TransparentPng implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('El sello debe ser una imagen PNG válida con fondo transparente.');

            return;
        }

        $path = $value->getRealPath();
        if ($path === false || ! is_readable($path)) {
            $fail('No se pudo leer el archivo del sello.');

            return;
        }

        $info = @getimagesize($path);
        if ($info === false || $info[2] !== IMAGETYPE_PNG) {
            $fail('El sello debe ser exclusivamente una imagen en formato PNG.');

            return;
        }

        $image = @imagecreatefrompng($path);
        if ($image === false) {
            $fail('No se pudo procesar la imagen PNG del sello.');

            return;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width <= 0 || $height <= 0) {
            imagedestroy($image);
            $fail('La imagen PNG del sello tiene dimensiones inválidas.');

            return;
        }

        $hasTransparency = false;
        $stepX = max(1, (int) floor($width / 80));
        $stepY = max(1, (int) floor($height / 80));

        // Sample corners and borders first for fast detection of transparent backgrounds.
        $corners = [
            [0, 0],
            [$width - 1, 0],
            [0, $height - 1],
            [$width - 1, $height - 1],
        ];

        foreach ($corners as [$cx, $cy]) {
            $alpha = $this->pixelAlpha($image, $cx, $cy);
            if ($alpha > 0) {
                $hasTransparency = true;
                break;
            }
        }

        if (! $hasTransparency) {
            for ($y = 0; $y < $height && ! $hasTransparency; $y += $stepY) {
                for ($x = 0; $x < $width; $x += $stepX) {
                    if ($this->pixelAlpha($image, $x, $y) > 0) {
                        $hasTransparency = true;
                        break;
                    }
                }
            }
        }

        imagedestroy($image);

        if (! $hasTransparency) {
            $fail('El sello debe ser una imagen PNG con fondo transparente.');
        }
    }

    private function pixelAlpha(\GdImage $image, int $x, int $y): int
    {
        $colorIndex = imagecolorat($image, $x, $y);
        if ($colorIndex === false) {
            return 0;
        }

        $rgba = imagecolorsforindex($image, $colorIndex);

        return (int) ($rgba['alpha'] ?? 0);
    }
}
