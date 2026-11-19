<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Pindahkan berkas sumber (PDF/XLSX) dari disk publik ke disk privat.
 *
 * Berkas di storage/app/public dapat diunduh siapa pun lewat /storage/... tanpa
 * otorisasi. Semua attachment sumber harus berada di disk `local`.
 */
class PrivatizeAttachments extends Command
{
    protected $signature = 'attachments:privatize {--dry-run : Hanya laporkan, tidak memindahkan}';

    protected $description = 'Pindahkan attachment dari disk publik ke disk privat (local)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $rows = Attachment::query()
            ->where(function ($q) {
                $q->where('is_private', false)->orWhereNull('is_private');
            })
            ->orderBy('id')
            ->get();

        $this->info(($dry ? '[DRY-RUN] ' : '') . 'Attachment kandidat: ' . $rows->count());

        $moved = 0;
        $missing = 0;
        $skipped = 0;

        foreach ($rows as $attachment) {
            $path = ltrim((string) $attachment->file_path, '/');

            if ($path === '' || str_contains($path, '..')) {
                $this->warn("  #{$attachment->id} path tidak valid: {$attachment->file_path}");
                $skipped++;
                continue;
            }

            $onPublic = Storage::disk('public')->exists($path);
            $onLocal  = Storage::disk('local')->exists($path);

            if (! $onPublic && ! $onLocal) {
                $this->warn("  #{$attachment->id} berkas tidak ditemukan: {$path}");
                $missing++;
                continue;
            }

            if ($onLocal && ! $onPublic) {
                if (! $dry) {
                    $attachment->forceFill(['is_private' => true])->save();
                }
                $skipped++;
                continue;
            }

            $bytes = Storage::disk('public')->size($path);
            $this->line("  #{$attachment->id} {$path} ({$bytes} B)");

            if (! $dry) {
                $stream = Storage::disk('public')->readStream($path);
                Storage::disk('local')->writeStream($path, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }

                if (! Storage::disk('local')->exists($path)) {
                    $this->error("  gagal menulis ke disk lokal: {$path}");
                    continue;
                }

                Storage::disk('public')->delete($path);
                $attachment->forceFill(['is_private' => true])->save();
            }

            $moved++;
        }

        $this->info("Dipindah: {$moved} | sudah privat: {$skipped} | hilang: {$missing}");

        if (! $dry) {
            $sisa = Attachment::query()->where('is_private', false)->orWhereNull('is_private')->count();
            $this->info("Sisa attachment non-privat: {$sisa}");
        }

        return self::SUCCESS;
    }
}
