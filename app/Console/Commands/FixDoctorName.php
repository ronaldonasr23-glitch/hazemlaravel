<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;

class FixDoctorName extends Command
{
    protected $signature = 'fix:doctor-name {--from=الفيزاري} {--to=الفزاري}';

    protected $description = 'Correct a misspelling of the doctor name across imported article posts (content, excerpt, title).';

    public function handle(): int
    {
        $from = (string) $this->option('from');
        $to   = (string) $this->option('to');

        if ($from === '' || $from === $to) {
            $this->error('Nothing to do: --from is empty or equals --to.');
            return self::FAILURE;
        }

        $fixed = 0;

        Post::query()
            ->where(fn ($q) => $q
                ->where('content', 'like', "%{$from}%")
                ->orWhere('excerpt', 'like', "%{$from}%")
                ->orWhere('title', 'like', "%{$from}%"))
            ->chunkById(100, function ($posts) use ($from, $to, &$fixed) {
                foreach ($posts as $p) {
                    $p->content = str_replace($from, $to, (string) $p->content);
                    $p->excerpt = str_replace($from, $to, (string) $p->excerpt);
                    $p->title   = str_replace($from, $to, (string) $p->title);
                    $p->save();
                    $fixed++;
                }
            });

        $this->info("Replaced \"{$from}\" with \"{$to}\" in {$fixed} post(s).");

        return self::SUCCESS;
    }
}
