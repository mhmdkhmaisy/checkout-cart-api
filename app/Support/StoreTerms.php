<?php

namespace App\Support;

/**
 * Version of the store terms a buyer accepts at checkout: the first 12 characters of the SHA-1 of
 * resources/views/store/terms.blade.php with line endings normalised, so it changes whenever the text changes
 * and is the same on every machine. reforged/store/terms.blade.php carries the same text word for word.
 */
class StoreTerms
{
    private static ?string $version = null;

    public static function version(): string
    {
        if (self::$version === null) {
            $text = @file_get_contents(resource_path('views/store/terms.blade.php')) ?: '';
            self::$version = substr(sha1(str_replace("\r\n", "\n", $text)), 0, 12);
        }

        return self::$version;
    }
}
