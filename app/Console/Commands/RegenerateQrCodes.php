<?php

namespace App\Console\Commands;

use App\Livewire\Forms\UrlForm;
use App\Models\Url;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class RegenerateQrCodes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'go:regenerate-qr-codes';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a green QR code pointing at the short URL for every URL whose QR code file is missing';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $disk = Storage::disk('public');
        $existingFiles = array_flip($disk->files('qr_codes'));
        $baseUrl = rtrim((string) config('app.url'), '/');
        $regeneratedCount = 0;

        Url::query()->select('id')->lazyById()->each(function (Url $url) use ($existingFiles, $baseUrl, &$regeneratedCount): void {
            if (isset($existingFiles['qr_codes/'.$url->id.'.svg'])) {
                return;
            }

            UrlForm::createQrCode($baseUrl.'/'.$url->id, $url->id, 'green');
            $regeneratedCount++;
        });

        $this->info("Total QR codes regenerated: $regeneratedCount");

        return self::SUCCESS;
    }
}
