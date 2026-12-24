<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded picture into a small logo file.
 */
class LogoProcessor
{
    public const MAX_UPLOAD_KB = 10240;

    private const MAX_SAVED_BYTES = 200 * 1024;

    private const MAX_PIXELS = 64_000_000;

    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /** Longest side in pixels and WebP quality, tried in this order. */
    private const STEPS = [[1000, 88], [800, 80], [600, 75], [450, 65], [300, 50], [200, 30]];

    /**
     * Save the picture at 200 KB or less and return its path on the public disk.
     */
    public function process(UploadedFile $file): string
    {
        $image = $this->read($file->get());

        foreach (self::STEPS as [$side, $quality]) {
            $contents = $this->encode($image, $side, $quality);

            if (strlen($contents) <= self::MAX_SAVED_BYTES) {
                $path = 'logos/'.Str::uuid().'.webp';
                Storage::disk('public')->put($path, $contents);

                return $path;
            }
        }

        throw $this->refuse('settings.logo_unreadable');
    }

    private function read(string $contents): GdImage
    {
        $info = @getimagesizefromstring($contents);

        if ($info === false || ! in_array($info[2], self::TYPES, true)) {
            throw $this->refuse('settings.logo_unreadable');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw $this->refuse('settings.logo_too_large');
        }

        // A large phone photo needs about 4 bytes of memory per pixel once opened.
        if (ini_parse_quantity(ini_get('memory_limit')) !== -1) {
            ini_set('memory_limit', '512M');
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw $this->refuse('settings.logo_unreadable');
        }

        return $info[2] === IMAGETYPE_JPEG ? $this->turnUpright($image, $contents) : $image;
    }

    /**
     * Phones store a sideways photo with a note saying how to turn it.
     */
    private function turnUpright(GdImage $image, string $contents): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $orientation = @exif_read_data($stream)['Orientation'] ?? 1;
        fclose($stream);

        $angle = [3 => 180, 6 => 270, 8 => 90][$orientation] ?? 0;

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    private function encode(GdImage $image, int $side, int $quality): string
    {
        $scale = min(1, $side / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagewebp($small, null, $quality);

        return ob_get_clean();
    }

    private function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['logo' => __($message)]);
    }
}
