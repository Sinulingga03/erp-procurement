<?php

namespace App\Services\Extraction;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class PdfTextExtractor
{
    private string $binary;

    private bool $useTableMode;

    public function __construct(?string $binary = null, bool $useTableMode = true)
    {
        $this->binary = $binary ?? $this->discoverBinary();
        $this->useTableMode = $useTableMode;
    }

    public function extract(string $filePath): string
    {
        if (! file_exists($filePath)) {
            throw new RuntimeException("File not found: {$filePath}");
        }

        // Try table mode first for better column alignment
        if ($this->useTableMode) {
            $result = $this->run(['-table', '-enc', 'UTF-8', $filePath, '-']);
            if (! $result->failed()) {
                return trim($result->output());
            }
        }

        // Fallback to layout mode
        $result = $this->run(['-layout', '-enc', 'UTF-8', $filePath, '-']);
        if ($result->failed()) {
            throw new RuntimeException("pdftotext failed (exit {$result->exitCode()}): {$result->errorOutput()}");
        }

        return trim($result->output());
    }

    private function run(array $args): ProcessResult
    {
        return Process::timeout(60)->run(array_merge([$this->binary], $args));
    }

    private function discoverBinary(): string
    {
        // 1. Config
        $config = config('procurement.pdftotext_binary');
        if ($config && file_exists($config)) {
            return $config;
        }

        // 2. Env var
        $env = getenv('PDFTOTEXT_BINARY');
        if ($env && file_exists($env)) {
            return $env;
        }

        // 3. Windows common locations
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $candidates = [
                // Git for Windows / MSYS2 / MinGW
                'C:\\mingw64\\bin\\pdftotext.exe',
                'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
                'C:\\Program Files (x86)\\Git\\mingw64\\bin\\pdftotext.exe',
                // Poppler for Windows common installs
                'C:\\Program Files\\poppler\\bin\\pdftotext.exe',
                'C:\\Program Files (x86)\\poppler\\bin\\pdftotext.exe',
                'C:\\poppler\\bin\\pdftotext.exe',
                // XAMPP (if bundled)
                'C:\\xampp\\poppler\\bin\\pdftotext.exe',
                'C:\\xampp\\apache\\bin\\pdftotext.exe',
            ];
            foreach ($candidates as $c) {
                if (file_exists($c)) {
                    return $c;
                }
            }
            // Hermes bundled Git for Windows (glob — versi berubah)
            foreach ((array) glob('C:\\Users\\*\\AppData\\Local\\hermes\\tools\\git-*\\mingw64\\bin\\pdftotext.exe') as $c) {
                if (file_exists($c)) {
                    return $c;
                }
            }
            // 4. Search PATH via `where`
            $output = shell_exec('where pdftotext 2>NUL');
            if ($output) {
                $first = trim(explode("\n", $output)[0]);
                if (file_exists($first)) {
                    return $first;
                }
            }
        }

        // 5. Unix-like default
        return '/usr/bin/pdftotext';
    }
}
