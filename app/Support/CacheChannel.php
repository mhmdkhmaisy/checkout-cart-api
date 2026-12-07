<?php

namespace App\Support;

/**
 * Which game cache a request works on: "live" (the current game, unchanged since before remaster existed) or
 * "remaster" (Aragon Reforged's client). Each has its own file and patch tables, patch zip names in public/patches/,
 * version manifests, upload scratch folder and cache keys, so the two never see each other.
 *
 * The channel comes from the route: the remaster route groups (/admin/cache/remaster/..., /api/cache/remaster/...)
 * carry the action attribute "cache_channel" => "remaster"; everything else is live. Console commands and jobs are
 * live unless they call CacheChannel::use() (cache:generate-manifest --channel=remaster).
 */
final class CacheChannel
{
    public const LIVE = 'live';
    public const REMASTER = 'remaster';

    private static ?string $forced = null;

    private function __construct(public readonly string $name)
    {
    }

    public static function current(): self
    {
        if (self::$forced !== null) {
            return new self(self::$forced);
        }
        $route = app()->bound('request') ? request()->route() : null;
        $name = is_object($route) ? $route->getAction('cache_channel') : null;

        return new self($name === self::REMASTER ? self::REMASTER : self::LIVE);
    }

    /** Use this channel until reset (console commands). Pass null to go back to the route's channel. */
    public static function use(?string $name): void
    {
        self::$forced = $name === null ? null : ($name === self::REMASTER ? self::REMASTER : self::LIVE);
    }

    public function isRemaster(): bool
    {
        return $this->name === self::REMASTER;
    }

    public function label(): string
    {
        return $this->isRemaster() ? 'Remaster' : 'Live';
    }

    public function fileTable(): string
    {
        return $this->isRemaster() ? 'remaster_cache_files' : 'cache_files';
    }

    public function patchTable(): string
    {
        return $this->isRemaster() ? 'remaster_cache_patches' : 'cache_patches';
    }

    /** Prefix of every patch zip name in public/patches/ ("" for live: base_, delta_, combined_ as always). */
    public function zipPrefix(): string
    {
        return $this->isRemaster() ? 'remaster_' : '';
    }

    /** A zip path under public/: "patches/<prefix><name>". */
    public function zipPath(string $name): string
    {
        return 'patches/' . $this->zipPrefix() . $name;
    }

    /** Version manifests (storage/app): every file and hash of each version. */
    public function manifestDir(): string
    {
        return $this->isRemaster() ? 'cache/manifests_remaster' : 'cache/manifests';
    }

    /** The public patch list, relative to public/. */
    public function publicManifest(): string
    {
        return $this->isRemaster() ? 'patches/remaster-manifest.json' : 'patches/manifest.json';
    }

    /** Scratch folder (storage/app) that holds an upload's files until its patch is built. */
    public function tempUploads(): string
    {
        return $this->isRemaster() ? 'temp_uploads_remaster' : 'temp_uploads';
    }

    /** Laravel cache keys of /latest and check-updates. */
    public function cacheKey(string $key): string
    {
        return ($this->isRemaster() ? 'remaster_' : '') . $key;
    }

    /** Admin URL prefix of this channel's cache pages (used by the page's JavaScript). */
    public function adminBase(): string
    {
        return $this->isRemaster() ? '/admin/cache/remaster' : '/admin/cache';
    }

    /** Route name prefix of this channel's admin cache routes. */
    public function routePrefix(): string
    {
        return $this->isRemaster() ? 'admin.cache.remaster.' : 'admin.cache.';
    }
}
