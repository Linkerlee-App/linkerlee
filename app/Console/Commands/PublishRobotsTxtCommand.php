<?php

namespace App\Console\Commands;

use App\Services\Seo\RobotsTxt;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/**
 * Regenerates public/robots.txt from config/seo.php. Run it after editing the policy;
 * RobotsTxtTest fails if the committed file has drifted from the config.
 *
 * The file stays committed rather than being written by a deploy hook, which is a
 * deliberate departure from how the same problem was solved on pretulmeu.ro. Behind the
 * Forge and Valet nginx templates `location = /robots.txt` carries no try_files: when
 * the file is absent the missing-file 404 trips `error_page 404 /index.php`, Laravel
 * renders a route body and nginx keeps the 404 — which Google reads as "no rules",
 * silently dropping every Disallow line and the Sitemap pointer. Gitignoring the file
 * would leave this site one forgotten deploy hook away from exactly that, so the file
 * is checked in, nginx serves it directly, and there is no hook to forget.
 */
class PublishRobotsTxtCommand extends Command
{
    protected $signature = 'seo:publish-robots {--path= : Where to write the file (defaults to public/robots.txt)}';

    protected $description = 'Regenerate public/robots.txt from config/seo.php';

    public function handle(Filesystem $files): int
    {
        $path = $this->option('path') ?: public_path('robots.txt');
        $robots = RobotsTxt::fromConfig();
        $body = $robots->build()."\n";

        if ($files->put($path, $body) !== strlen($body)) {
            $this->error("Could not write {$path}");

            return self::FAILURE;
        }

        $this->info("Wrote {$path}: policy for {$robots->host()}");
        $this->line('Commit the result — nginx serves this file directly.');

        return self::SUCCESS;
    }
}
