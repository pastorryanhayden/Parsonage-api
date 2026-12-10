<?php

namespace App\Services\Journal;

use App\Models\JournalEntry;
use App\Models\JournalPhoto;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves journal photos as JPEGs: one no wider or taller than 2048 pixels and a
 * 480-pixel thumbnail. Re-encoding turns them the right way up and drops the
 * camera's metadata, including where the photo was taken.
 */
class PhotoStore
{
    public const FULL_EDGE = 2048;

    public const THUMB_EDGE = 480;

    /** Bigger than this won't fit in memory to resize (a 48 MP photo is 48). */
    public const MAX_MEGAPIXELS = 50;

    public function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.journal_disk', 'local'));
    }

    public function add(JournalEntry $entry, UploadedFile $file, int $sort): JournalPhoto
    {
        $image = $this->open($file);

        $base = 'journal/'.$entry->household_id.'/'.Str::uuid();
        $full = $this->scaled($image, self::FULL_EDGE);
        $thumb = $this->scaled($image, self::THUMB_EDGE);

        $this->disk()->put($base.'.jpg', $this->jpeg($full, 85));
        $this->disk()->put($base.'-thumb.jpg', $this->jpeg($thumb, 80));

        return $entry->photos()->create([
            'household_id' => $entry->household_id,
            'path' => $base.'.jpg',
            'thumb_path' => $base.'-thumb.jpg',
            'width' => imagesx($full),
            'height' => imagesy($full),
            'sort' => $sort,
        ]);
    }

    public function delete(JournalPhoto $photo): void
    {
        $this->disk()->delete([$photo->path, $photo->thumb_path]);
        $photo->delete();
    }

    private function open(UploadedFile $file): GdImage
    {
        $size = @getimagesize($file->getRealPath());
        if (! $size || $size[0] * $size[1] > self::MAX_MEGAPIXELS * 1_000_000) {
            throw ValidationException::withMessages(['photos' => 'That photo is too large to use. Try a smaller copy.']);
        }

        // A 12 MP photo needs about 50 MB to resize; give big ones room.
        if ($this->bytes(ini_get('memory_limit')) < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['photos' => 'One of the photos couldn’t be read. JPEG, PNG and WebP work.']);
        }

        return $this->upright($image, $file);
    }

    /** Phones save photos sideways and record which way is up. */
    private function upright(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data') || ($size = getimagesize($file->getRealPath())) === false || $size[2] !== IMAGETYPE_JPEG) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);

        $turned = match ($orientation) {
            2 => $this->flipped($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0),
            4 => $this->flipped($image, IMG_FLIP_VERTICAL),
            5 => $this->flipped(imagerotate($image, -90, 0), IMG_FLIP_HORIZONTAL),
            6 => imagerotate($image, -90, 0),
            7 => $this->flipped(imagerotate($image, 90, 0), IMG_FLIP_HORIZONTAL),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $turned instanceof GdImage ? $turned : $image;
    }

    private function flipped(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    /** A copy no bigger than $edge on its long side, on white (for PNGs with transparency). */
    private function scaled(GdImage $image, int $edge): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min(1, $edge / max($width, $height));
        $w = max(1, (int) round($width * $ratio));
        $h = max(1, (int) round($height * $ratio));

        $copy = imagecreatetruecolor($w, $h);
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        return $copy;
    }

    private function jpeg(GdImage $image, int $quality): string
    {
        ob_start();
        imageinterlace($image, true);
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    private function bytes(string|false $limit): int
    {
        if ($limit === false || $limit === '' || $limit === '-1') {
            return PHP_INT_MAX;
        }

        $value = (int) $limit;

        return match (strtolower(substr($limit, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
