<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Writes CHANGELOG.md (for GitHub) from the same config the in-app What's new page reads. */
class ChangelogExport extends Command
{
    protected $signature = 'changelog:export {--check : Fail if CHANGELOG.md is out of date instead of writing it}';

    protected $description = 'Regenerate CHANGELOG.md from config/changelog.php';

    private const LABELS = ['new' => 'New', 'better' => 'Improved', 'fixed' => 'Fixed'];

    public static function path(): string
    {
        return base_path('CHANGELOG.md');
    }

    public static function render(): string
    {
        $out = "# Changelog\n\n"
            ."What's changed for the family, newest first. This file is generated from `config/changelog.php` "
            ."(`php artisan changelog:export`) and is also shown in the app under **What's new**.\n";

        foreach (config('changelog') as $release) {
            $date = Carbon::parse($release['date'])->format('F j, Y');
            $out .= "\n## {$release['title']} — {$date}\n";
            if (! empty($release['summary'])) {
                $out .= "\n*{$release['summary']}*\n";
            }

            foreach (self::LABELS as $type => $label) {
                $items = array_values(array_filter($release['items'], fn (array $i) => $i[0] === $type));
                if ($items === []) {
                    continue;
                }
                $out .= "\n### {$label}\n\n";
                foreach ($items as $item) {
                    $out .= "- {$item[1]}\n";
                }
            }

            if (! empty($release['behind'])) {
                $out .= "\n### Behind the scenes\n\n";
                foreach ($release['behind'] as $line) {
                    $out .= "- {$line}\n";
                }
            }

            $prs = collect($release['prs'] ?? [])->sort()->map(fn (int $n) => "#{$n}")->implode(', ');
            if ($prs !== '') {
                $out .= "\n<sub>Pull requests: {$prs}</sub>\n";
            }
        }

        return $out;
    }

    public function handle(): int
    {
        $expected = self::render();

        if ($this->option('check')) {
            $current = is_file(self::path()) ? file_get_contents(self::path()) : '';
            if ($current !== $expected) {
                $this->error('CHANGELOG.md is out of date — run `php artisan changelog:export`.');

                return self::FAILURE;
            }
            $this->info('CHANGELOG.md is up to date.');

            return self::SUCCESS;
        }

        file_put_contents(self::path(), $expected);
        $this->info('Wrote CHANGELOG.md ('.count(config('changelog')).' releases).');

        return self::SUCCESS;
    }
}
