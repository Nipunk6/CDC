<?php

namespace Tests\Feature\Upgrades;

use Tests\TestCase;

/**
 * Upgrade 3.8: shared values live in one place per app. These checks fail when a copy creeps back in, or when the
 * frontend's upload limits (lib/constants.js) stop matching what the server enforces (config/cdc.php).
 */
class SharedConstantsTest extends TestCase
{
    /** @return array<string, string> path relative to $root => contents */
    private function sources(string $root, string $pattern): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = $file->getPathname();
            if (preg_match($pattern, $path) && ! str_contains($path, '/node_modules/') && ! str_contains($path, '/.next/')) {
                $files[substr($path, strlen($root) + 1)] = file_get_contents($path);
            }
        }

        return $files;
    }

    /** @return list<string> files (except $allowed) whose contents match $regex */
    private function offenders(array $files, string $regex, array $allowed): array
    {
        return array_values(array_filter(array_keys($files), fn ($path) => ! in_array($path, $allowed, true) && preg_match($regex, $files[$path])));
    }

    public function test_frontend_upload_limits_match_the_server(): void
    {
        $js = file_get_contents(base_path('../frontend/lib/constants.js'));
        preg_match_all('/^\s+(\w+): upload\(\[([^\]]*)\], (\d+)\),$/m', $js, $rows, PREG_SET_ORDER);

        $frontend = [];
        foreach ($rows as [, $type, $extensions, $mb]) {
            $frontend[$type] = ['extensions' => array_map(fn ($e) => trim($e, ' "'), explode(',', $extensions)), 'max_kb' => (int) $mb * 1024];
        }
        $server = array_map(fn ($t) => ['extensions' => $t['extensions'], 'max_kb' => $t['max_kb']], config('cdc.uploads.types'));

        $this->assertSame($server, $frontend);
    }

    public function test_backend_values_are_not_copied_outside_their_home(): void
    {
        $app = $this->sources(app_path(), '/\.php$/');

        $this->assertSame([], $this->offenders($app, "/'Asia\\/Kolkata'/", ['Support/Ist.php']), 'Use App\Support\Ist::TZ.');
        $this->assertSame([], $this->offenders($app, "/config\\('app\\.frontend_url'\\)/", ['Support/FrontendUrl.php']), 'Use App\Support\FrontendUrl::base().');
        $this->assertSame([], $this->offenders($app, "/'mimes:[a-z,]+'|'file', 'max:\d+'/", []), 'Upload limits come from FileUploadService::rules().');
        $this->assertSame([], $this->offenders($app, "/'in:(jnf,inf|fulltime,internship|active,suspended|approved,rejected|pending,approved,rejected)'/", []), 'Use the lists in App\Support\Cdc.');
    }

    public function test_frontend_values_are_not_copied_outside_lib_constants(): void
    {
        $frontend = base_path('../frontend');
        $files = [];
        foreach (['app', 'components', 'lib'] as $dir) {
            foreach ($this->sources("{$frontend}/{$dir}", '/\.(js|jsx)$/') as $path => $code) {
                $files["{$dir}/{$path}"] = $code;
            }
        }
        $files['auth.js'] = file_get_contents("{$frontend}/auth.js");

        $this->assertSame([], $this->offenders($files, '/NEXT_PUBLIC_API_URL/', ['lib/constants.js']), 'Use API_BASE / API_ORIGIN from lib/constants.js.');
        $this->assertSame([], $this->offenders($files, '/"Asia\/Kolkata"/', ['lib/constants.js']), 'Use IST from lib/constants.js.');
        $this->assertSame([], $this->offenders($files, '/\d \* 1024 \* 1024/', ['lib/constants.js']), 'Use UPLOADS from lib/constants.js.');
    }
}
