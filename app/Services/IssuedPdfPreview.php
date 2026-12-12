<?php

namespace App\Services;

use App\Models\IssuedDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

class IssuedPdfPreview
{
    /** @return list<string> Base64-encoded PNG pages, in document order. */
    public function render(string $pdf): array
    {
        return $this->renderPages($pdf);
    }

    /** The public response contains only original pixels that match the public-only header. */
    public function renderRedacted(IssuedDocument $document): ?string
    {
        $type = $document->serviceRequest->service_type;
        if (! extension_loaded('gd')
            || ! DocumentIssuer::usesSanLuisTemplate($type)
            || ! preg_match('/\APERMIT-[0-9]{8}-[A-Z0-9]{8}\z/', $document->document_number)
            || blank($document->file_path)
            || blank($document->file_hash)) {
            return null;
        }

        $pdf = Storage::disk($document->disk)->get($document->file_path);
        if ($pdf === null || ! hash_equals($document->file_hash, hash('sha256', $pdf))) {
            return null;
        }

        File::ensureDirectoryExists(config('dompdf.options.temp_dir'));
        $referencePdf = Pdf::loadView('permits.san-luis', [
            'type' => $type,
            'document' => (object) ['document_number' => $document->document_number],
            'publicHeaderOnly' => true,
        ])->output();

        $reference = imagecreatefromstring(base64_decode($this->renderPages($referencePdf, firstPage: true)[0]));
        $headerHeight = $reference ? $this->publicHeaderHeight($reference) : null;
        if ($headerHeight === null) {
            return null;
        }

        $original = imagecreatefromstring(base64_decode($this->renderPages($pdf, firstPage: true)[0]));
        if (! $original
            || imagesx($reference) !== imagesx($original)
            || imagesy($reference) !== imagesy($original)) {
            return null;
        }

        $width = imagesx($original);
        $bounds = ['x' => 0, 'y' => 0, 'width' => $width, 'height' => $headerHeight];
        $publicHeader = imagecrop($reference, $bounds);
        $issuedHeader = imagecrop($original, $bounds);
        if (! $publicHeader || ! $issuedHeader || $this->encodePng($publicHeader) !== $this->encodePng($issuedHeader)) {
            return null;
        }

        $height = imagesy($original);
        $redacted = imagecreatetruecolor($width, $height);
        imagefilledrectangle($redacted, 0, 0, $width - 1, $height - 1, 0xF1F5F9);
        imagecopy($redacted, $issuedHeader, 0, 0, 0, 0, $width, $headerHeight);

        return $this->encodePng($redacted);
    }

    private function publicHeaderHeight(GdImage $reference): ?int
    {
        // The marker is placed below the header, leaving room to exclude its antialiased edge.
        for ($row = 3; $row < intdiv(imagesy($reference), 3); $row++) {
            if (imagecolorat($reference, 0, $row) === 0xFF00FF) {
                return $row - 2;
            }
        }

        return null;
    }

    private function encodePng(GdImage $image): string
    {
        ob_start();

        try {
            if (! imagepng($image)) {
                throw new RuntimeException('The PDF preview image could not be encoded.');
            }

            return base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }

    /** @return list<string> Base64-encoded PNG pages, in document order. */
    private function renderPages(string $pdf, bool $firstPage = false): array
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'permit-preview-'.bin2hex(random_bytes(16));
        File::makeDirectory($directory, 0700);

        try {
            $process = new Process([
                config('permit-verification.pdftoppm'),
                '-png',
                '-scale-to',
                '1600',
                ...($firstPage ? ['-f', '1', '-l', '1'] : []),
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
