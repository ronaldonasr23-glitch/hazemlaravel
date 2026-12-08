<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Support\ArticleImporter;
use Illuminate\Console\Command;

class ReslugArticles extends Command
{
    protected $signature = 'articles:reslug {--days=3 : Only touch posts created within this many days}
                            {--dry : Show what would change without saving}';

    protected $description = 'Give recently-imported Arabic articles a natural Arabic slug/path (instead of a transliterated Latin one). Only touches Arabic-titled posts with a Latin slug created recently, so existing indexed posts are left alone.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dry  = (bool) $this->option('dry');

        $posts = Post::query()
            ->where('created_at', '>=', now()->subDays($days))
            ->get();

        $changed = 0;
        foreach ($posts as $post) {
            $titleArabic = (bool) preg_match('/[\x{0600}-\x{06FF}]/u', (string) $post->title);
            $slugArabic  = (bool) preg_match('/[\x{0600}-\x{06FF}]/u', (string) $post->slug);

            // Only fix Arabic articles whose slug is still Latin (transliterated).
            if (! $titleArabic || $slugArabic) {
                continue;
            }

            $new = ArticleImporter::makeSlug((string) $post->title, $post->id);
            if ($new === $post->slug) {
                continue;
            }

            $this->line("  {$post->slug}  ->  {$new}");
            if (! $dry) {
                $post->slug = $new;
                $post->path = $new;
                $post->save();
            }
            $changed++;
        }

        $this->info(($dry ? '[dry run] ' : '') . "Reslugged {$changed} Arabic article(s).");

        return self::SUCCESS;
    }
}
