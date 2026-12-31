<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecretEnvFilesAreNotTrackedTest extends TestCase
{
    public function test_secret_env_files_are_not_tracked(): void
    {
        $tracked = $this->trackedFiles();

        $this->assertNotContains('.env', $tracked);
        $this->assertNotContains('.env.backup-before-settlement-gen-20261014', $tracked);
        $this->assertContains('.env.example', $tracked);

        foreach ($tracked as $path) {
            $this->assertFalse(
                str_starts_with($path, '.env.') && $path !== '.env.example',
                'Tracked secret env file: '.$path
            );
        }
    }

    /**
     * @return list<string>
     */
    private function trackedFiles(): array
    {
        $output = [];
        $exit = 0;
        exec('git -C '.escapeshellarg(base_path()).' ls-files', $output, $exit);

        $this->assertSame(0, $exit, 'git ls-files failed');

        return array_values(array_filter($output));
    }
}
