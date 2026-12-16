<?php

namespace App\Services;

use App\Models\FileUpload;
use App\Support\UploadType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Upgrade 2.6: the one place every uploaded file is saved. Each type (config/cdc.php `uploads.types`) has a fixed
 * folder, allowed extensions checked against the file's real content, and a size limit. Files get a safe name
 * (uuid + allowed extension); the person's file name is only kept as text. Every upload also keeps a private copy
 * of the original and a row in file_uploads (the Upload Log, upgrade 2.7), so replacing or deleting the working copy
 * never loses what was uploaded.
 */
class FileUploadService
{
    /**
     * Save an upload where its type belongs and log it.
     *
     * @param  string  $folder  sub-folder under the type's folder (e.g. a notice id), never from user input
     * @param  string|null  $purpose  what it was for, shown in the Upload Log (defaults to the type's label)
     * @param  string  $prefix  safe text put before the uuid in the file name (a resume's "{slot}_")
     * @return FileUpload with `stored_disk` / `stored_path` = the working copy (null for spreadsheet imports)
     *
     * @throws ValidationException when the file's type or size is not allowed for this upload type
     */
    public function store(UploadedFile $file, string $type, ?Model $for = null, string $folder = '', ?string $purpose = null, string $prefix = ''): FileUpload
    {
        $config = $this->config($type);
        $extension = $this->validate($file, $config);
        $name = $prefix.Str::uuid().'.'.$extension;

        $storedPath = null;
        if ($config['disk'] !== null) {
            $dir = trim($config['dir'].'/'.trim($folder, '/'), '/');
            $storedPath = $file->storeAs($dir, $name, $config['disk']);
        }

        $originalDisk = (string) config('cdc.uploads.original_disk');
        $originalPath = $file->storeAs(config('cdc.uploads.original_dir').'/'.now()->format('Y/m'), $name, $originalDisk);

        return FileUpload::create([
            'user_id' => auth()->id(),
            'type' => $type,
            'purpose' => Str::limit($purpose ?? $config['label'], 200, ''),
            'original_name' => Str::limit($file->getClientOriginalName() ?: $name, 200, ''),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize() ?: 0,
            'original_disk' => $originalDisk,
            'original_path' => $originalPath,
            'stored_disk' => $storedPath === null ? null : $config['disk'],
            'stored_path' => $storedPath,
            'uploadable_type' => $for?->getMorphClass(),
            'uploadable_id' => $for?->getKey(),
        ]);
    }

    /**
     * Laravel validation rules for an upload type, from the same config store() checks (upgrade 3.8: one place for
     * every upload limit). Callers add `required` / `nullable` and any extra rule.
     *
     * @return list<string>
     */
    public static function rules(string $type): array
    {
        $config = config("cdc.uploads.types.{$type}") ?? throw new InvalidArgumentException("Unknown upload type [{$type}].");

        return ['file', 'mimes:'.implode(',', $config['extensions']), 'max:'.$config['max_kb']];
    }

    /** Size limit of an upload type in KB. */
    public static function maxKb(string $type): int
    {
        return (int) config("cdc.uploads.types.{$type}.max_kb");
    }

    /** A spreadsheet import: only the original is kept (and logged); the caller reads the uploaded file itself. */
    public function keep(UploadedFile $file, ?Model $for, string $purpose): FileUpload
    {
        return $this->store($file, 'spreadsheet_import', $for, '', $purpose);
    }

    /** Public URL of a working copy on the public disk (company logos, form files, policy documents). */
    public static function url(FileUpload $upload): ?string
    {
        return $upload->stored_disk === 'public' && $upload->stored_path ? Storage::disk('public')->url($upload->stored_path) : null;
    }

    /** @return array{label: string, disk: ?string, dir: ?string, extensions: list<string>, max_kb: int} */
    private function config(string $type): array
    {
        $config = config("cdc.uploads.types.{$type}");
        if (! is_array($config)) {
            throw new InvalidArgumentException("Unknown upload type [{$type}].");
        }

        return $config;
    }

    /** @return string the file's extension, lower case, once type and size are allowed */
    private function validate(UploadedFile $file, array $config): string
    {
        $allowed = $config['extensions'];
        if (! $file->isValid() || ($file->getSize() ?: 0) > $config['max_kb'] * 1024) {
            throw ValidationException::withMessages(['file' => sprintf('The file must be %s or smaller.', $this->size($config['max_kb']))]);
        }
        if (! UploadType::matches($file, $allowed)) {
            throw ValidationException::withMessages(['file' => sprintf('The file must be one of: %s.', strtoupper(implode(', ', array_unique($allowed))))]);
        }

        return strtolower($file->getClientOriginalExtension());
    }

    private function size(int $kb): string
    {
        return $kb % 1024 === 0 ? ($kb / 1024).' MB' : $kb.' KB';
    }
}
