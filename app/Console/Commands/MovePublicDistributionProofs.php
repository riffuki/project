<?php

namespace App\Console\Commands;

use App\Models\DistributionLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MovePublicDistributionProofs extends Command
{
    protected $signature = 'security:move-public-proof-photos';

    protected $description = 'Memindahkan foto bukti distribusi lama dari disk publik ke penyimpanan privat.';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('private');
        $moved = 0;
        $failed = 0;

        DistributionLog::query()
            ->whereNotNull('proof_photo_path')
            ->orderBy('id')
            ->chunkById(100, function ($logs) use ($public, $private, &$moved, &$failed) {
                foreach ($logs as $log) {
                    $path = (string) $log->proof_photo_path;

                    if (preg_match('#\Adistribution-proofs/[A-Za-z0-9_-]{8,80}\.(?:jpe?g|png|webp)\z#i', $path) !== 1) {
                        continue;
                    }

                    try {
                        if ($private->exists($path)) {
                            // Jika salinan privat sudah tersedia, hapus duplikat publik.
                            if ($public->exists($path)) {
                                $public->delete($path);
                            }
                            continue;
                        }

                        if (! $public->exists($path)) {
                            $this->warn("File tidak ditemukan: {$path}");
                            $failed++;
                            continue;
                        }

                        $stream = $public->readStream($path);
                        if (! is_resource($stream)) {
                            $this->warn("Tidak dapat membaca: {$path}");
                            $failed++;
                            continue;
                        }

                        try {
                            $stored = $private->put($path, $stream);
                        } finally {
                            fclose($stream);
                        }

                        if (! $stored || ! $private->exists($path)) {
                            $this->warn("Gagal menyalin ke privat: {$path}");
                            $failed++;
                            continue;
                        }

                        // Hapus salinan publik hanya setelah salinan privat terverifikasi.
                        $public->delete($path);
                        $moved++;
                    } catch (Throwable $exception) {
                        report($exception);
                        $this->warn("Gagal memindahkan {$path}: {$exception->getMessage()}");
                        $failed++;
                    }
                }
            });

        $this->info("Selesai. Dipindahkan: {$moved}; gagal/perlu pemeriksaan: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
