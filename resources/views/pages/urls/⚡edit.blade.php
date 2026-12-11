<?php

use App\Livewire\Forms\UrlForm;
use App\Models\Url;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Title('Edit URL')]
class extends Component
{
    public Url $url;

    public UrlForm $form;

    public function mount(Url $url): void
    {
        if (! Gate::allows('edit-url', $url)) {
            abort(403, 'Unauthorized access.');
        }

        $this->url = $url;

        $this->form->setUrl($url);
    }

    public function update(): void
    {
        $this->form->update();
        $this->url->refresh();

        Flux::toast(
            heading: 'Changes saved.',
            text: 'The changes to this URL have been saved.',
            variant: 'success',
        );
    }
};
?>

@php
    $shortUrl = rtrim((string) config('app.url'), '/') . '/' . $url->id;
    $qrCodeUrl = Storage::disk('public')->url('qr_codes/' . $url->id . '.svg');
@endphp

<div class="space-y-6">
    <div class="space-y-2">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item href="{{ route('urls.index') }}">Links Dashboard</flux:breadcrumbs.item>
            <flux:breadcrumbs.item class="font-mono">/{{ $url->id }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="space-y-1">
                <flux:heading size="xl" level="1" class="tracking-tight">
                    Edit <span class="font-mono text-[#008A32] dark:text-[#22d363]">/{{ $url->id }}</span>
                </flux:heading>
                <flux:subheading>
                    Update the destination URL or UTM campaign parameters without changing your short link.
                </flux:subheading>
            </div>

            <flux:button href="{{ route('urls.index') }}" variant="subtle" icon="arrow-left">
                Back to Dashboard
            </flux:button>
        </div>
    </div>

    <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12">
        <form wire:submit.prevent="update" class="space-y-6 lg:col-span-7">
            <flux:card class="space-y-6 shadow-xs">
                <div class="space-y-0.5">
                    <flux:heading size="lg">Destination URL</flux:heading>
                    <flux:text class="text-sm">Changes take effect immediately for anyone visiting this short link.</flux:text>
                </div>

                <flux:field>
                    <flux:label>Destination URL</flux:label>
                    <flux:input wire:model="form.base_url" icon="globe-alt" placeholder="https://www.marshall.edu" required />
                    <flux:error name="form.base_url" />
                    <flux:description>This destination URL is publicly accessible when visitors follow the short link.</flux:description>
                </flux:field>

                <div class="rounded-lg border border-zinc-200/80 bg-zinc-50 px-3.5 py-2.5 dark:border-white/10 dark:bg-zinc-900/60">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Current Resolved URL</div>
                    <flux:link href="{{ $form->long_url }}" target="_blank" class="mt-1 block break-all font-mono text-xs">
                        {{ $form->long_url }}
                    </flux:link>
                </div>
            </flux:card>

            <flux:card class="space-y-6 shadow-xs">
                <div class="space-y-0.5">
                    <flux:heading size="lg">Google Campaign URL Data (UTM)</flux:heading>
                    <flux:text class="text-sm">Optional alphanumeric parameters appended for Google Analytics tracking.</flux:text>
                </div>

                <flux:field>
                    <flux:label>Campaign Name <span class="ms-1.5 font-mono text-xs font-normal text-zinc-400">utm_campaign</span></flux:label>
                    <flux:input wire:model="form.utm_campaign" placeholder="spring2026" />
                    <flux:error name="form.utm_campaign" />
                </flux:field>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Campaign Source <span class="ms-1.5 font-mono text-xs font-normal text-zinc-400">utm_source</span></flux:label>
                        <flux:input wire:model="form.utm_source" placeholder="salesforce" />
                        <flux:error name="form.utm_source" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Campaign Medium <span class="ms-1.5 font-mono text-xs font-normal text-zinc-400">utm_medium</span></flux:label>
                        <flux:input wire:model="form.utm_medium" placeholder="email" />
                        <flux:error name="form.utm_medium" />
                    </flux:field>
                </div>
            </flux:card>

            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" icon="check">
                    Update URL
                </flux:button>
            </div>
        </form>

        <aside class="space-y-6 lg:col-span-5 lg:sticky lg:top-20">
            <flux:card class="space-y-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <flux:heading size="lg">Short Link &amp; QR Code</flux:heading>
                    <flux:badge size="sm" color="green" class="font-mono tabular-nums">
                        {{ number_format($url->redirect_count) }} {{ Str::plural('redirect', $url->redirect_count) }}
                    </flux:badge>
                </div>

                <flux:input label="Shortened URL" value="{{ $shortUrl }}" readonly copyable class:input="font-mono text-sm" />

                <div class="flex flex-col items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-5 dark:border-white/10 dark:bg-zinc-900/50">
                    <div class="rounded-xl border border-zinc-200 bg-white p-3 shadow-xs dark:border-zinc-700">
                        <img src="{{ $qrCodeUrl }}" alt="QR code for {{ $shortUrl }}" class="size-44 object-contain" />
                    </div>

                    <flux:button
                        variant="filled"
                        size="sm"
                        icon="arrow-down-tray"
                        href="{{ $qrCodeUrl }}"
                        download="gomarshall-{{ $url->id }}.svg"
                    >
                        Download SVG QR Code
                    </flux:button>
                </div>

                <div class="grid grid-cols-2 gap-3 border-t border-zinc-200/80 pt-4 text-xs dark:border-white/10">
                    <div>
                        <div class="text-zinc-500 dark:text-zinc-400">Created</div>
                        <div class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                            {{ Carbon::parse($url->created_at)->format('M j, Y') }}
                        </div>
                    </div>
                    <div>
                        <div class="text-zinc-500 dark:text-zinc-400">Last Used</div>
                        <div class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                            {{ $url->last_redirected_at ? Carbon::parse($url->last_redirected_at)->diffForHumans() : 'Never' }}
                        </div>
                    </div>
                </div>
            </flux:card>
        </aside>
    </div>
</div>
