<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One entry of a drop table. `chance` is the table's own number: the base odds are 1 in (chance + 1),
 * and 0 means every kill (kind "always").
 */
class WikiDrop extends Model
{
    public const KINDS = ['always', 'main', 'extra'];

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'rare' => 'boolean',
    ];

    public function baseOdds(): string
    {
        return self::formatOdds($this->kind, (int) $this->chance);
    }

    public static function formatOdds(string $kind, int $chance): string
    {
        if ($kind === 'always' || $chance === 0) {
            return 'Always';
        }

        return '1/' . number_format($chance + 1);
    }
}
