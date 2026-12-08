<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Post;
use App\Models\Redirect;

class RedirectImporter
{
    /** Target paths that resolve dynamically (not stored as a captured Page). */
    private const DYNAMIC_TARGETS = ['blogs', 'ar/blogs'];

    /** First-column header labels we skip instead of treating as a redirect. */
    private const HEADERS = ['from', 'to', 'url', 'old', 'new', 'source', 'from_path', 'old url', 'old_url'];

    /**
     * Parse a two-column CSV (old_path, new_path) and create/refresh 301
     * redirects. Each row is "from,to": the old URL Google still has and the
     * current URL it should land on. Both may be full URLs or bare paths, in
     * any language; Arabic is decoded so it matches how the middleware looks
     * paths up. A redirect is written ONLY if its target actually resolves to a
     * live page — targets that would 404 are reported, never created.
     *
     * @return array{created:int,updated:int,skipped:int,broken:int}
     */
    public static function fromCsv(string $path, bool $overwrite = true): array
    {
        $created = $updated = $skipped = $broken = 0;
        $seen = [];

        $h = fopen($path, 'r');
        if ($h === false) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'broken' => 0];
        }

        while (($row = fgetcsv($h)) !== false) {
            // Skip a header row ("from,to", "URL,…", …).
            if (isset($row[0]) && in_array(strtolower(trim((string) $row[0])), self::HEADERS, true)) {
                continue;
            }

            $from = self::normalize($row[0] ?? '');
            $to   = self::normalize($row[1] ?? '');

            // Need both columns; a one-column row has no target to send to.
            if ($from === null || $to === null) {
                continue;
            }
            if ($from === '/' || $from === $to) {
                $skipped++;
                continue;
            }
            if (isset($seen[$from])) {
                continue;
            }
            $seen[$from] = true;

            // Never create a redirect to a destination that itself 404s.
            if (! self::targetResolves($to)) {
                $broken++;
                continue;
            }

            $existing = Redirect::where('from_path', $from)->first();
            if ($existing) {
                if ($overwrite && $existing->to_path !== $to) {
                    $existing->update([
                        'to_path'     => $to,
                        'status_code' => 301,
                        'is_active'   => true,
                        'source'      => 'csv-import',
                    ]);
                    $updated++;
                } else {
                    $skipped++;
                }
                continue;
            }

            Redirect::create([
                'from_path'   => $from,
                'to_path'     => $to,
                'status_code' => 301,
                'is_active'   => true,
                'source'      => 'csv-import',
            ]);
            $created++;
        }
        fclose($h);

        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'broken' => $broken];
    }

    /**
     * Turn a cell (full URL or bare path, possibly percent-encoded Arabic) into
     * the normalized, DECODED, leading-slash, no-trailing-slash path the
     * HandleRedirects middleware compares against. Returns null for an empty
     * cell or one that is plainly not a URL/path (a date, a stray number, …).
     */
    private static function normalize(string $cell): ?string
    {
        $cell = trim($cell);
        if ($cell === '') {
            return null;
        }
        if (stripos($cell, 'http') === 0) {
            $cell = parse_url($cell, PHP_URL_PATH) ?: '/';
        } elseif (! str_starts_with($cell, '/')) {
            // Not a URL and not an absolute path — ignore (dates, labels, …).
            return null;
        }

        return '/' . trim(rawurldecode($cell), '/');
    }

    /** Does this destination path actually resolve to a live page (not a 404)? */
    private static function targetResolves(string $to): bool
    {
        $t = trim($to, '/');

        if ($t === '') {
            return true; // home
        }
        if (in_array($t, self::DYNAMIC_TARGETS, true)) {
            return true;
        }
        if (Page::where('path', $t)->where('is_published', true)->exists()) {
            return true;
        }

        return Post::published()->where('path', $t)->exists();
    }
}
