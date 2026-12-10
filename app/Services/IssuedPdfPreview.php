<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class IssuedPdfPreview
{
    /** @return list<string> Base64-encoded PNG pages, in document order. */
    public function render(string $pdf): array
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'permit-preview-'.bin2hex(random_bytes(16));
        File::makeDirectory($directory, 0700);

        try {
            $process = new Process([
                config('permit-verification.pdftoppm'),
                '-png',
                '-scale-to',
                '1600',
                '-',
                $directory.DIRECTORY_SEPARATOR.'page',
            ], input: $pdf, timeout: 15);
            $process->mustRun();

            $pages = File::glob($directory.DIRECTORY_SEPARATOR.'page-*.png');
            if ($pages === []) {
                throw new RuntimeException('The issued PDF did not render any pages.');
            }
            natsort($pages);

            return array_values(array_map(fn (string $page): string => base64_encode(File::get($page)), $pages));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
