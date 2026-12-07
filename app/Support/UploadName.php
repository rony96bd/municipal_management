<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Safe names for uploaded files.
 *
 * The `mimes` validation rule checks a file's content, but the name it is saved under used to keep the extension the
 * uploader chose. A real PNG named `logo.php56` (or `x.php.jpg`) passed validation and was stored with that name,
 * which a server that runs PHP by extension (cPanel/Apache) can execute. Every stored name now ends in an extension
 * from the field's own allowlist, and never contains a second extension.
 */
final class UploadName
{
    public const IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public const DOCUMENTS = ['pdf', 'doc', 'docx', 'csv', 'xls', 'xlsx'];

    /**
     * The extension to store the file under: the uploader's own when it is on the allowlist, else the one its
     * content shows. A file whose content matches nothing on the allowlist is refused.
     *
     * @param  list<string>  $allowed
     */
    public static function extension(UploadedFile $file, array $allowed): string
    {
        $allowed = array_map('strtolower', $allowed);

        $client = strtolower(trim($file->getClientOriginalExtension()));
        if ($client !== '' && in_array($client, $allowed, true)) {
            return $client;
        }

        $guessed = strtolower((string) $file->guessExtension());
        if ($guessed === 'jpeg' && ! in_array('jpeg', $allowed, true) && in_array('jpg', $allowed, true)) {
            $guessed = 'jpg';
        }
        if ($guessed !== '' && in_array($guessed, $allowed, true)) {
            return $guessed;
        }

        throw ValidationException::withMessages([
            'file' => 'This file type is not allowed.',
        ]);
    }

    /**
     * The uploader's file name, made safe to store: only letters (Bengali included), digits, spaces and - _ ( ),
     * no dots inside it, and an allowed extension.
     *
     * @param  list<string>  $allowed
     */
    public static function filename(UploadedFile $file, array $allowed): string
    {
        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $base = preg_replace('/[^\p{L}\p{M}\p{N} _()-]+/u', '_', $base) ?? '';
        $base = trim(preg_replace('/_{2,}/', '_', $base) ?? '', " _-");

        return mb_substr($base !== '' ? $base : 'file', 0, 120).'.'.self::extension($file, $allowed);
    }
}
