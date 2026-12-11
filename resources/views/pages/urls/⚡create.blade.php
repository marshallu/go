<?php

use App\Livewire\Forms\UrlForm;
use App\Models\Url;
use App\Rules\IsAllowedDomain;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Title('Shorten URL')]
class extends Component
{
    public UrlForm $form;

    public function mount(): void
    {
        $this->form->newUrl();
    }

    public function store(): void
    {
        $this->form->store();

        Flux::toast(
            heading: 'Shortened URL created.',
            text: 'The shortened URL and QR code are ready.',
            variant: 'success',
        );
    }

    public function applyUtmPreset(string $field, string $value): void
    {
        if (! in_array($field, ['utm_source', 'utm_medium'], true)) {
            return;
        }

        $this->form->{$field} = $value;
    }

    #[Computed]
    public function shortBaseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    #[Computed]
    public function shortHost(): string
    {
        return (string) preg_replace('#^https?://#', '', $this->shortBaseUrl);
    }

    #[Computed]
    public function domainStatus(): string
    {
        $baseUrl = trim((string) $this->form->base_url);

        if ($baseUrl === '') {
            return 'empty';
        }

        return IsAllowedDomain::isAllowedUrl($baseUrl) ? 'allowed' : 'invalid';
    }

    #[Computed]
    public function activeUtmCount(): int
    {
        return collect([
            $this->form->utm_campaign,
            $this->form->utm_source,
            $this->form->utm_medium,
        ])->filter(fn ($value) => filled($value))->count();
    }

    #[Computed]
    public function previewFullUrl(): string
    {
        $baseUrl = trim((string) $this->form->base_url);

        if ($baseUrl === '') {
            return 'https://www.marshall.edu/admissions';
        }

        $queryParams = [];

        if (filled($this->form->utm_source)) {
            $queryParams[] = 'utm_source='.$this->form->utm_source;
        }

        if (filled($this->form->utm_medium)) {
            $queryParams[] = 'utm_medium='.$this->form->utm_medium;
        }

        if (filled($this->form->utm_campaign)) {
            $queryParams[] = 'utm_campaign='.$this->form->utm_campaign;
        }

        if ($queryParams === []) {
            return $baseUrl;
        }

        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl.$separator.implode('&', $queryParams);
    }

    /**
     * @return Collection<int, Url>
     */
    #[Computed]
    public function recentUrls(): Collection
    {
        return Url::query()
            ->where('user_id', auth()->id())
            ->latest()
            ->limit(3)
            ->get();
    }
};
?>

<div class="space-y-8">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <flux:heading size="xl" level="1" class="tracking-tight">Shorten a Marshall URL</flux:heading>
            <flux:subheading class="max-w-2xl">
                Create a branded short link and print-ready Marshall QR code with optional Google Analytics tracking.
            </flux:subheading>
        </div>

        <flux:button href="{{ route('urls.index') }}" variant="subtle" icon:trailing="arrow-right">
            @can('super-admin')
                View all URLs
            @else
                View your URLs
            @endcan
        </flux:button>
    </div>

    @if ($errors->any())
        <flux:callout variant="danger" icon="x-circle">
            <flux:callout.heading>Please fix the highlighted fields</flux:callout.heading>
            <flux:callout.text>
                <ul class="mt-1 list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12">
        <form wire:submit.prevent="store" class="space-y-6 lg:col-span-7">
            <flux:card class="space-y-6 shadow-xs">
                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-0.5">
                        <flux:heading size="lg">Destination &amp; Short Link</flux:heading>
                        <flux:text class="text-sm">Paste a Marshall-approved page URL and optionally pick a custom slug.</flux:text>
                    </div>

                    <flux:modal.trigger name="allowed-domains">
                        <flux:button type="button" size="xs" variant="ghost" icon="shield-check" class="shrink-0">
                            {{ count(App\Rules\IsAllowedDomain::ALLOWED_DOMAINS) }} domains
                        </flux:button>
                    </flux:modal.trigger>
                </div>

                <flux:field>
                    <div class="flex items-center justify-between gap-2">
                        <flux:label>Destination URL</flux:label>

                        @if ($this->domainStatus === 'allowed')
                            <flux:badge size="sm" color="green" icon="check-circle">Allowed domain</flux:badge>
                        @elseif ($this->domainStatus === 'invalid')
                            <flux:badge size="sm" color="amber" icon="exclamation-triangle">Not on allowlist</flux:badge>
                        @endif
                    </div>

                    <flux:input
                        wire:model.live.debounce.250ms="form.base_url"
                        type="url"
                        icon="globe-alt"
                        placeholder="https://www.marshall.edu/admissions"
                        clearable
                        required
                    />

                    <flux:error name="form.base_url" />

                    <flux:description>
                        Supports marshall.edu, herdzone.com, marshallhealth.org, formarshallu.org, Dynamic Forms, SharePoint, and YouTube.
                    </flux:description>
                </flux:field>

                <flux:separator variant="subtle" />

                <flux:field>
                    <div class="flex items-center justify-between gap-2">
                        <flux:label badge="Optional">Custom Alias</flux:label>
                        <span class="font-mono text-xs tabular-nums text-zinc-400 dark:text-zinc-500">
                            {{ strlen((string) $form->customAlias) }}/24
                        </span>
                    </div>

                    <flux:input.group>
                        <flux:input.group.prefix class="font-mono text-xs sm:text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $this->shortHost }}/
                        </flux:input.group.prefix>
                        <flux:input
                            wire:model.live.debounce.200ms="form.customAlias"
                            placeholder="admissions"
                            maxlength="24"
                            class:input="font-mono"
                        />
                    </flux:input.group>

                    <flux:error name="form.customAlias" />

                    <flux:description>
                        Leave blank for a random 6-character code. Aliases are permanent and cannot be renamed after creation.
                    </flux:description>
                </flux:field>
            </flux:card>

            <flux:card class="space-y-6 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="flex size-9 items-center justify-center rounded-lg bg-emerald-50 text-[#008A32] dark:bg-emerald-500/15 dark:text-[#22d363]">
                        <flux:icon.qr-code variant="outline" class="size-5" />
                    </div>
                    <div class="space-y-0.5">
                        <flux:heading size="lg">QR Code Styling</flux:heading>
                        <flux:text class="text-sm">Choose what the QR code encodes and its Marshall brand color.</flux:text>
                    </div>
                </div>

                <div class="space-y-5">
                    <flux:radio.group
                        wire:model.live="form.linksTo"
                        label="QR Code Target"
                        variant="cards"
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                    >
                        <flux:radio
                            value="short"
                            icon="link"
                            label="Shortened URL"
                            description="Tracks clicks and lets you update the destination later."
                        />
                        <flux:radio
                            value="full"
                            icon="arrow-top-right-on-square"
                            label="Full Destination URL"
                            description="Encodes the full URL directly without redirect tracking."
                        />
                    </flux:radio.group>
                    <flux:error name="form.linksTo" />

                    <flux:radio.group
                        wire:model.live="form.foreground_color"
                        label="Foreground Color"
                        variant="cards"
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                    >
                        <flux:radio value="green">
                            <div class="flex flex-1 items-center gap-3">
                                <span class="size-6 shrink-0 rounded-md bg-[#00B140] ring-2 ring-[#00B140]/20"></span>
                                <div>
                                    <div class="text-sm font-medium text-zinc-900 dark:text-white">Marshall Green</div>
                                    <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">#00B140</div>
                                </div>
                            </div>
                            <flux:radio.indicator />
                        </flux:radio>

                        <flux:radio value="black">
                            <div class="flex flex-1 items-center gap-3">
                                <span class="size-6 shrink-0 rounded-md bg-zinc-900 ring-2 ring-zinc-900/15 dark:bg-black dark:ring-white/20"></span>
                                <div>
                                    <div class="text-sm font-medium text-zinc-900 dark:text-white">Classic Black</div>
                                    <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">#000000</div>
                                </div>
                            </div>
                            <flux:radio.indicator />
                        </flux:radio>
                    </flux:radio.group>
                    <flux:error name="form.foreground_color" />
                </div>
            </flux:card>

            <flux:card class="shadow-xs">
                <flux:accordion transition>
                    <flux:accordion.item :expanded="$this->activeUtmCount > 0 || $errors->hasAny(['form.utm_campaign', 'form.utm_source', 'form.utm_medium'])">
                        <flux:accordion.heading>
                            <div class="flex items-center gap-2.5">
                                <flux:icon.tag variant="mini" class="text-zinc-400" />
                                <span class="font-semibold text-zinc-900 dark:text-white">Google Campaign URL Data (UTM)</span>
                                @if ($this->activeUtmCount > 0)
                                    <flux:badge size="sm" color="green">{{ $this->activeUtmCount }} active</flux:badge>
                                @else
                                    <flux:badge size="sm" color="zinc">Optional</flux:badge>
                                @endif
                            </div>
                        </flux:accordion.heading>

                        <flux:accordion.content>
                            <div class="space-y-5 pt-3">
                                <flux:text class="text-sm">
                                    Append alphanumeric Google Analytics UTM parameters to measure email, print, or social campaign performance.
                                </flux:text>

                                <flux:field>
                                    <flux:label>Campaign Name <span class="ms-1.5 font-mono text-xs font-normal text-zinc-400">utm_campaign</span></flux:label>
                                    <flux:input
                                        wire:model.live.debounce.250ms="form.utm_campaign"
                                        placeholder="spring2026"
                                        maxlength="50"
                                    />
                                    <flux:error name="form.utm_campaign" />
                                    <flux:description>
                                        Short alphanumeric identifier for the communication (e.g., <code class="font-mono text-xs">openhouse041826</code>).
                                    </flux:description>
                                </flux:field>

                                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <flux:field>
                                        <flux:label>Campaign Source <span class="ms-1.5 font-mono text-xs font-normal text-zinc-400">utm_source</span></flux:label>
                                        <flux:input
                                            wire:model.live.debounce.250ms="form.utm_source"
                                            placeholder="salesforce"
                                            maxlength="50"
                                        />
                                        <flux:error name="form.utm_source" />
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            @foreach (['salesforce', 'instagram', 'facebook', 'linkedin'] as $sourcePreset)
                                                <button
                                                    type="button"
                                                    wire:click="applyUtmPreset('utm_source', '{{ $sourcePreset }}')"
                                                    @class([
                                                        'rounded-md border px-2 py-0.5 font-mono text-[11px] transition-colors',
                                                        'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300' => $form->utm_source === $sourcePreset,
                                                        'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $form->utm_source !== $sourcePreset,
                                                    ])
                                                >
                                                    {{ $sourcePreset }}
                                                </button>
                                            @endforeach
                                        </div>
                                    </flux:field>

                                    <flux:field>
                                        <flux:label>Campaign Medium <span class="ms-1.5 font-mono text-xs font-normal text-zinc-400">utm_medium</span></flux:label>
                                        <flux:input
                                            wire:model.live.debounce.250ms="form.utm_medium"
                                            placeholder="email"
                                            maxlength="50"
                                        />
                                        <flux:error name="form.utm_medium" />
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            @foreach (['email', 'text', 'social', 'print'] as $mediumPreset)
                                                <button
                                                    type="button"
                                                    wire:click="applyUtmPreset('utm_medium', '{{ $mediumPreset }}')"
                                                    @class([
                                                        'rounded-md border px-2 py-0.5 font-mono text-[11px] transition-colors',
                                                        'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300' => $form->utm_medium === $mediumPreset,
                                                        'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $form->utm_medium !== $mediumPreset,
                                                    ])
                                                >
                                                    {{ $mediumPreset }}
                                                </button>
                                            @endforeach
                                        </div>
                                    </flux:field>
                                </div>
                            </div>
                        </flux:accordion.content>
                    </flux:accordion.item>
                </flux:accordion>
            </flux:card>

            <div class="flex flex-col-reverse items-stretch justify-between gap-3 pt-1 sm:flex-row sm:items-center">
                <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">
                    You will be redirected to the link summary page to copy your URL and download the SVG QR code.
                </flux:text>

                <flux:button variant="primary" type="submit" icon="sparkles" class="shrink-0 px-6">
                    Shorten URL
                </flux:button>
            </div>
        </form>

        <aside class="space-y-6 lg:col-span-5 lg:sticky lg:top-20">
            <flux:card class="overflow-hidden p-0! shadow-xs">
                <div class="flex items-center justify-between border-b border-zinc-200/80 bg-zinc-50/80 px-5 py-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                    <div class="flex items-center gap-2">
                        <span class="size-2 rounded-full bg-[#00B140]"></span>
                        <span class="text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">Live Preview</span>
                    </div>
                    <flux:badge size="sm" color="{{ $form->foreground_color === 'green' ? 'green' : 'zinc' }}">
                        {{ $form->foreground_color === 'green' ? 'Marshall Green' : 'Classic Black' }}
                    </flux:badge>
                </div>

                <div class="space-y-5 p-6">
                    <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/50 px-4 py-3 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                        <div class="flex items-center justify-between gap-2 text-[11px] font-medium text-emerald-800 dark:text-emerald-300">
                            <span>Shortened Link</span>
                            <span>{{ filled($form->customAlias) ? 'Custom alias' : 'Auto-generated' }}</span>
                        </div>
                        <div class="mt-1 truncate font-mono text-sm font-medium text-zinc-900 dark:text-white">
                            <span class="text-zinc-500 dark:text-zinc-400">{{ $this->shortBaseUrl }}/</span><span @class([
                                'text-[#008A32] dark:text-[#22d363]' => filled($form->customAlias),
                                'italic text-zinc-400 dark:text-zinc-500' => blank($form->customAlias),
                            ])>{{ filled($form->customAlias) ? $form->customAlias : 'a7x9k2' }}</span>
                        </div>
                    </div>

                    <div class="flex flex-col items-center">
                        @php
                            $qrFill = $form->foreground_color === 'green' ? '#00B140' : '#18181b';
                        @endphp
                        <div class="relative flex size-48 items-center justify-center rounded-2xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-700">
                            <svg viewBox="0 0 21 21" class="size-full transition-colors duration-200" shape-rendering="crispEdges" aria-hidden="true">
                                <g fill="{{ $qrFill }}">
                                    {{-- Top-left finder --}}
                                    <path d="M0 0h7v7H0V0zm1 1v5h5V1H1zm1 1h3v3H2V2z" fill-rule="evenodd" />
                                    {{-- Top-right finder --}}
                                    <path d="M14 0h7v7h-7V0zm1 1v5h5V1h-5zm1 1h3v3h-3V2z" fill-rule="evenodd" />
                                    {{-- Bottom-left finder --}}
                                    <path d="M0 14h7v7H0v-7zm1 1v5h5v-5H1zm1 1h3v3H2v-3z" fill-rule="evenodd" />
                                    {{-- Decorative QR modules leaving a clean center for the Marshall M --}}
                                    <rect x="8" y="0" width="1" height="1" />
                                    <rect x="10" y="0" width="2" height="1" />
                                    <rect x="9" y="1" width="1" height="2" />
                                    <rect x="12" y="1" width="1" height="1" />
                                    <rect x="8" y="2" width="1" height="1" />
                                    <rect x="11" y="2" width="2" height="1" />
                                    <rect x="8" y="4" width="2" height="1" />
                                    <rect x="11" y="4" width="1" height="1" />
                                    <rect x="9" y="5" width="3" height="1" />
                                    <rect x="0" y="8" width="2" height="1" />
                                    <rect x="3" y="8" width="2" height="1" />
                                    <rect x="1" y="9" width="2" height="1" />
                                    <rect x="4" y="9" width="2" height="1" />
                                    <rect x="0" y="10" width="1" height="2" />
                                    <rect x="2" y="10" width="2" height="1" />
                                    <rect x="5" y="10" width="1" height="2" />
                                    <rect x="1" y="12" width="3" height="1" />
                                    <rect x="15" y="8" width="2" height="1" />
                                    <rect x="18" y="8" width="3" height="1" />
                                    <rect x="16" y="9" width="2" height="1" />
                                    <rect x="19" y="9" width="1" height="2" />
                                    <rect x="15" y="10" width="2" height="2" />
                                    <rect x="18" y="11" width="3" height="1" />
                                    <rect x="16" y="12" width="2" height="1" />
                                    <rect x="20" y="12" width="1" height="1" />
                                    <rect x="8" y="15" width="2" height="1" />
                                    <rect x="11" y="15" width="2" height="1" />
                                    <rect x="14" y="15" width="2" height="2" />
                                    <rect x="18" y="14" width="2" height="1" />
                                    <rect x="17" y="15" width="1" height="2" />
                                    <rect x="19" y="16" width="2" height="1" />
                                    <rect x="9" y="16" width="2" height="2" />
                                    <rect x="12" y="17" width="2" height="1" />
                                    <rect x="8" y="18" width="1" height="3" />
                                    <rect x="10" y="19" width="2" height="2" />
                                    <rect x="13" y="18" width="2" height="2" />
                                    <rect x="16" y="18" width="2" height="1" />
                                    <rect x="19" y="18" width="2" height="2" />
                                    <rect x="15" y="20" width="3" height="1" />
                                </g>
                            </svg>

                            <div class="absolute flex size-14 items-center justify-center rounded-xl bg-white p-1.5 shadow-xs ring-1 ring-zinc-200/80">
                                <x-marshall-logo class="h-8 w-auto" />
                            </div>
                        </div>

                        <div class="mt-3 flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                            <span>Encodes:</span>
                            <span class="font-medium text-zinc-800 dark:text-zinc-200">
                                {{ $form->linksTo === 'short' ? 'Shortened URL' : 'Full Destination URL' }}
                            </span>
                            <span>&middot;</span>
                            <span>SVG Vector</span>
                        </div>
                    </div>

                    <div class="space-y-2 border-t border-zinc-200/80 pt-4 dark:border-white/10">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                            Resolved Destination
                        </div>
                        <p class="break-all rounded-lg bg-zinc-50 px-3 py-2 font-mono text-xs text-zinc-700 dark:bg-zinc-900/70 dark:text-zinc-300">
                            {{ $this->previewFullUrl }}
                        </p>

                        @if ($this->activeUtmCount > 0)
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @if (filled($form->utm_campaign))
                                    <flux:badge size="sm" color="green">campaign: {{ $form->utm_campaign }}</flux:badge>
                                @endif
                                @if (filled($form->utm_source))
                                    <flux:badge size="sm" color="zinc">source: {{ $form->utm_source }}</flux:badge>
                                @endif
                                @if (filled($form->utm_medium))
                                    <flux:badge size="sm" color="zinc">medium: {{ $form->utm_medium }}</flux:badge>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </flux:card>

            @if ($this->recentUrls->isNotEmpty())
                <flux:card class="space-y-3 shadow-xs">
                    <div class="flex items-center justify-between">
                        <flux:heading size="sm">Your Recent Links</flux:heading>
                        <flux:link href="{{ route('urls.index') }}" class="text-xs">View all</flux:link>
                    </div>

                    <div class="divide-y divide-zinc-200/70 dark:divide-white/10">
                        @foreach ($this->recentUrls as $recent)
                            @php
                                $recentShortUrl = $this->shortBaseUrl . '/' . $recent->id;
                            @endphp
                            <div wire:key="recent-{{ $recent->id }}" class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('urls.edit', $recent) }}" class="truncate font-mono text-xs font-semibold text-[#008A32] hover:underline dark:text-[#22d363]">
                                            /{{ $recent->id }}
                                        </a>
                                        <span class="text-[11px] tabular-nums text-zinc-400">
                                            {{ number_format($recent->redirect_count) }} {{ Str::plural('click', $recent->redirect_count) }}
                                        </span>
                                    </div>
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400" title="{{ $recent->long_url }}">
                                        {{ Str::limit(preg_replace('#^https?://#', '', $recent->long_url), 42) }}
                                    </p>
                                </div>

                                <div
                                    class="flex shrink-0 items-center gap-1"
                                    x-data="{ copied: false }"
                                >
                                    <flux:tooltip content="Copy short URL">
                                        <flux:button
                                            type="button"
                                            size="xs"
                                            variant="ghost"
                                            square
                                            aria-label="Copy {{ $recentShortUrl }}"
                                            x-on:click="navigator.clipboard?.writeText(@js($recentShortUrl)); copied = true; setTimeout(() => copied = false, 1800)"
                                        >
                                            <flux:icon.clipboard-document variant="micro" x-show="!copied" />
                                            <flux:icon.check variant="micro" class="text-[#008A32] dark:text-[#22d363]" x-show="copied" x-cloak />
                                        </flux:button>
                                    </flux:tooltip>
                                    <flux:tooltip content="Edit link">
                                        <flux:button size="xs" variant="ghost" square icon="pencil-square" href="{{ route('urls.edit', $recent) }}" aria-label="Edit {{ $recent->id }}" />
                                    </flux:tooltip>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </flux:card>
            @endif
        </aside>
    </div>

    <flux:modal name="allowed-domains" class="md:w-[32rem]">
        <div class="space-y-4">
            <div class="space-y-1">
                <flux:heading size="lg">Supported Marshall Domains</flux:heading>
                <flux:text class="text-sm">
                    GoMarshall only shortens URLs hosted on these approved Marshall University and partner domains.
                </flux:text>
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach (App\Rules\IsAllowedDomain::ALLOWED_DOMAINS as $domain)
                    <div class="flex items-center gap-2 rounded-lg border border-zinc-200/80 bg-zinc-50 px-3 py-2 font-mono text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-200">
                        <flux:icon.check-circle variant="micro" class="shrink-0 text-[#00B140]" />
                        <span class="truncate">{{ $domain }}</span>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-end pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Close</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
