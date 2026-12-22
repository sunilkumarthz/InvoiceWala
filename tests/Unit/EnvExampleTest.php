<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class EnvExampleTest extends TestCase
{
    /**
     * Folders whose PHP code may read env(): the same ones config:cache and the seeders use.
     *
     * @var list<string>
     */
    private const SCANNED_FOLDERS = ['config', 'app', 'bootstrap', 'database'];

    public function test_env_example_lists_every_key_the_app_reads(): void
    {
        $root = dirname(__DIR__, 2);
        $example = (string) file_get_contents($root.'/.env.example');

        $missing = array_values(array_filter(
            $this->keysReadByTheApp($root),
            fn (string $key): bool => preg_match('/^#?\s*'.preg_quote($key, '/').'=/m', $example) !== 1,
        ));

        $this->assertSame([], $missing, 'Add these keys to .env.example (commented when optional).');
    }

    /**
     * @return list<string>
     */
    private function keysReadByTheApp(string $root): array
    {
        $keys = [];

        foreach (self::SCANNED_FOLDERS as $folder) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                preg_match_all('/\benv\(\s*[\'"]([A-Z0-9_]+)[\'"]/', (string) file_get_contents($file->getPathname()), $matches);
                array_push($keys, ...$matches[1]);
            }
        }

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }
}
