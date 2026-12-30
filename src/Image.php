<?php

declare(strict_types=1);

namespace FrogFind;

use RuntimeException;

final class Image
{
    /** @return array{string, \GdImage} */
    public static function resize(string $bytes, bool $inline = false): array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_AVIF, IMAGETYPE_BMP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 12_000_000) {
            throw new RuntimeException('Unsupported image or image too large');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException('Invalid image');
        }
        $scale = min(1, ($inline ? 160 : 300) / $info[0], ($inline ? 120 : 200) / $info[1]);
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $output = imagecreatetruecolor($width, $height);
        if ($output === false) {
            throw new RuntimeException('Unable to resize image');
        }
        $transparent = $info[2] !== IMAGETYPE_JPEG;
        if ($transparent) {
            imagealphablending($output, false);
            imagesavealpha($output, true);
        }
        imagecopyresampled($output, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        return [$transparent ? 'png' : 'jpeg', $output];
    }
}
