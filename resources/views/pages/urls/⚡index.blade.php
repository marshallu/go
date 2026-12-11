<?php

use App\Models\Url;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

new
#[Title('Links Dashboard')]
class extends Component
{
    use WithoutUrlPagination, WithPagination;

    public string $search = '';

    public mixed $userSearch = '';

    public string $filter = 'all';

    public string $sortBy = 'created_at';

    public string $sortDirection = 'desc';

    public ?string $qrPreviewId = null;

    public ?string $deletingId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'userSearch', 'filter'], true)) {
            $this->resetPage();
        }
    }

    public function setFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'active', 'utm', 'unused'], true)) {
            return;
        }

        $this->filter = $filter;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->userSearch = '';
        $this->filter = 'all';
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        if (! in_array($column, ['id', 'created_at', 'last_redirected_at', 'redirect_count'], true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    public function openQrModal(string $id): void
    {
        $url = Url::query()->findOrFail($id);

        if (! Gate::allows('edit-url', $url)) {
            abort(403, 'Unauthorized access.');
        }

        $this->qrPreviewId = $url->id;
        Flux::modal('qr-preview')->show();
    }

    public function confirmDelete(string $id): void
    {
        $url = Url::query()->findOrFail($id);

        if (! Gate::allows('edit-url', $url)) {
            abort(403, 'Unauthorized access.');
        }

        $this->deletingId = $url->id;
        Flux::modal('confirm-delete')->show();
    }

    public function deleteConfirmed(): void
    {
        if (! $this->deletingId) {
            return;
        }

        $id = $this->deletingId;
        $this->deleteUrl($id);
        $this->deletingId = null;

        Flux::modal('confirm-delete')->close();
        Flux::toast(
            heading: 'Short URL deleted.',
            text: "The link /{$id} has been permanently removed.",
            variant: 'success',
        );
    }

    public function deleteUrl(string $id): void
    {
        $url = Url::findOrFail($id);

        if (! Gate::allows('edit-url', $url)) {
            abort(403, 'Unauthorized access.');
        }

        $url->delete();
    }

    /**
     * @return Builder<Url>
     */
    protected function scopedQuery(): Builder
    {
        return Url::query()
            ->when(! Gate::allows('super-admin'), fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->when(Gate::allows('super-admin') && filled($this->userSearch), fn (Builder $query) => $query->where('user_id', $this->userSearch));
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
    public function hasActiveFilters(): bool
    {
        return filled($this->search)
            || (Gate::allows('super-admin') && filled($this->userSearch))
            || $this->filter !== 'all';
    }

    /**
     * @return array{total_links: int, total_redirects: int, active_recent: int, tracked_utm: int}
     */
    #[Computed]
    public function stats(): array
    {
        $cutoff = now()->subDays(30)->toDateTimeString();

        $row = $this->scopedQuery()
            ->selectRaw('COUNT(*) as total_links')
            ->selectRaw('COALESCE(SUM(redirect_count), 0) as total_redirects')
            ->selectRaw('SUM(CASE WHEN last_redirected_at >= ? THEN 1 ELSE 0 END) as active_recent', [$cutoff])
            ->selectRaw("SUM(CASE WHEN (utm_campaign IS NOT NULL AND utm_campaign != '') OR (utm_source IS NOT NULL AND utm_source != '') OR (utm_medium IS NOT NULL AND utm_medium != '') THEN 1 ELSE 0 END) as tracked_utm")
            ->first();

        return [
            'total_links' => (int) ($row->total_links ?? 0),
            'total_redirects' => (int) ($row->total_redirects ?? 0),
            'active_recent' => (int) ($row->active_recent ?? 0),
            'tracked_utm' => (int) ($row->tracked_utm ?? 0),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Url>
     */
    #[Computed]
    public function urls(): LengthAwarePaginator
    {
        return $this->scopedQuery()
            ->with('user')
            ->when(filled($this->search), function (Builder $query) {
                $term = '%'.$this->search.'%';
                $query->where(function (Builder $sub) use ($term) {
                    $sub->where('id', 'like', $term)
                        ->orWhere('long_url', 'like', $term)
                        ->orWhere('base_url', 'like', $term)
                        ->orWhere('utm_campaign', 'like', $term);
                });
            })
            ->when($this->filter === 'active', fn (Builder $query) => $query->where('last_redirected_at', '>=', now()->subDays(30)))
            ->when($this->filter === 'utm', function (Builder $query) {
                $query->where(function (Builder $sub) {
                    $sub->where(fn (Builder $q) => $q->whereNotNull('utm_campaign')->where('utm_campaign', '!=', ''))
                        ->orWhere(fn (Builder $q) => $q->whereNotNull('utm_source')->where('utm_source', '!=', ''))
                        ->orWhere(fn (Builder $q) => $q->whereNotNull('utm_medium')->where('utm_medium', '!=', ''));
                });
            })
            ->when($this->filter === 'unused', fn (Builder $query) => $query->where('redirect_count', 0))
            ->tap(fn (Builder $query) => $this->sortBy ? $query->orderBy($this->sortBy, $this->sortDirection) : $query)
            ->paginate(25);
    }

    #[Computed]
    public function qrPreviewUrl(): ?Url
    {
        if (! $this->qrPreviewId) {
            return null;
        }

        return Url::query()->find($this->qrPreviewId);
    }

    #[Computed]
    public function deletingUrl(): ?Url
    {
        if (! $this->deletingId) {
            return null;
        }

        return Url::query()->find($this->deletingId);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        if (! Gate::allows('super-admin')) {
            return collect();
        }

        return Cache::remember(
            User::DASHBOARD_USERS_CACHE_KEY,
            now()->addMinutes(10),
            fn () => User::query()
                ->select(['id', 'name', 'email'])
                ->orderBy('name', 'asc')
                ->orderBy('email', 'asc')
                ->get()
        );
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <flux:heading size="xl" level="1" class="tracking-tight">
                @can('super-admin')
                    Links Dashboard
                @else
                    Your Shortened Links
                @endcan
            </flux:heading>
            <flux:subheading>
                @can('super-admin')
                    Search, monitor, and manage every shortened Marshall URL and QR code across campus.
                @else
                    Track redirects, copy short links, and download Marshall QR codes for your URLs.
                @endcan
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" href="{{ route('urls.create') }}">
            New Short URL
        </flux:button>
    </div>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <flux:card size="sm" class="shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div class="space-y-1">
                    <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total Links</div>
                    <div class="text-2xl font-bold tracking-tight tabular-nums text-zinc-900 dark:text-white">
                        {{ number_format($this->stats['total_links']) }}
                    </div>
                </div>
                <div class="flex size-9 items-center justify-center rounded-lg bg-emerald-50 text-[#008A32] dark:bg-emerald-500/15 dark:text-[#22d363]">
                    <flux:icon.link variant="mini" />
                </div>
            </div>
        </flux:card>

        <flux:card size="sm" class="shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div class="space-y-1">
                    <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total Redirects</div>
                    <div class="text-2xl font-bold tracking-tight tabular-nums text-zinc-900 dark:text-white">
                        {{ number_format($this->stats['total_redirects']) }}
                    </div>
                </div>
                <div class="flex size-9 items-center justify-center rounded-lg bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300">
                    <flux:icon.cursor-arrow-rays variant="mini" />
                </div>
            </div>
        </flux:card>

        <flux:card size="sm" class="shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div class="space-y-1">
                    <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Active (30 Days)</div>
                    <div class="text-2xl font-bold tracking-tight tabular-nums text-zinc-900 dark:text-white">
                        {{ number_format($this->stats['active_recent']) }}
                    </div>
                </div>
                <div class="flex size-9 items-center justify-center rounded-lg bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300">
                    <flux:icon.arrow-trending-up variant="mini" />
                </div>
            </div>
        </flux:card>

        <flux:card size="sm" class="shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div class="space-y-1">
                    <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">UTM Tracked</div>
                    <div class="text-2xl font-bold tracking-tight tabular-nums text-zinc-900 dark:text-white">
                        {{ number_format($this->stats['tracked_utm']) }}
                    </div>
                </div>
                <div class="flex size-9 items-center justify-center rounded-lg bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300">
                    <flux:icon.tag variant="mini" />
                </div>
            </div>
        </flux:card>
    </div>

    <flux:card class="overflow-hidden p-0! shadow-xs">
        <div class="flex flex-col gap-4 border-b border-zinc-200/80 p-4 sm:p-5 dark:border-white/10">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-1 flex-col gap-3 sm:flex-row sm:items-center">
                    <div class="flex-1 sm:max-w-md">
                        <flux:input
                            wire:model.live.debounce.250ms="search"
                            icon="magnifying-glass"
                            placeholder="Search alias, destination URL, or UTM campaign..."
                            clearable
                        />
                    </div>

                    @can('super-admin')
                        <div class="sm:w-64">
                            <flux:select
                                wire:model.live="userSearch"
                                variant="listbox"
                                searchable
                                placeholder="All creators"
                            >
                                <flux:select.option value="">All Users</flux:select.option>
                                @foreach ($this->users as $user)
                                    <flux:select.option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                    @endcan
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800/90" role="group" aria-label="Filter links">
                        @foreach ([
                            'all' => 'All',
                            'active' => 'Active',
                            'utm' => 'With UTM',
                            'unused' => 'Unused',
                        ] as $key => $label)
                            <button
                                type="button"
                                wire:click="setFilter('{{ $key }}')"
                                @class([
                                    'rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                    'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' => $filter === $key,
                                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $filter !== $key,
                                ])
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    @if ($this->hasActiveFilters)
                        <flux:button type="button" wire:click="resetFilters" size="sm" variant="ghost" icon="x-mark">
                            Reset
                        </flux:button>
                    @endif
                </div>
            </div>
        </div>

        <div class="px-4 pb-4 sm:px-5" wire:loading.class="opacity-60 transition-opacity">
            <flux:table :paginate="$this->urls" class="w-full table-fixed" pagination:class="pt-4">
                <flux:table.columns>
                    <flux:table.column
                        sortable
                        :sorted="$sortBy === 'id'"
                        :direction="$sortDirection"
                        wire:click="sort('id')"
                        class="sm:w-40 xl:w-44 px-2!"
                    >
                        Short Link
                    </flux:table.column>
                    <flux:table.column class="hidden sm:table-cell px-2!">Destination</flux:table.column>
                    <flux:table.column class="hidden md:table-cell md:w-40 xl:w-48 px-2!">Created By</flux:table.column>
                    <flux:table.column
                        sortable
                        :sorted="$sortBy === 'redirect_count'"
                        :direction="$sortDirection"
                        wire:click="sort('redirect_count')"
                        align="end"
                        class="hidden sm:table-cell sm:w-24 px-2!"
                    >
                        Redirects
                    </flux:table.column>
                    <flux:table.column
                        sortable
                        :sorted="$sortBy === 'created_at'"
                        :direction="$sortDirection"
                        wire:click="sort('created_at')"
                        class="hidden lg:table-cell lg:w-26 xl:w-28 px-2!"
                    >
                        Created
                    </flux:table.column>
                    <flux:table.column
                        sortable
                        :sorted="$sortBy === 'last_redirected_at'"
                        :direction="$sortDirection"
                        wire:click="sort('last_redirected_at')"
                        class="hidden lg:table-cell lg:w-28 xl:w-32 px-2!"
                    >
                        Last Used
                    </flux:table.column>
                    <flux:table.column align="end" class="w-[100px] sm:w-[108px] px-2!">Actions</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->urls as $url)
                        @php
                            $fullShortUrl = $this->shortBaseUrl . '/' . $url->id;
                            $host = parse_url($url->long_url, PHP_URL_HOST) ?: '';
                            $path = (string) (parse_url($url->long_url, PHP_URL_PATH) ?: '/');
                            $hasUtm = filled($url->utm_campaign) || filled($url->utm_source) || filled($url->utm_medium);
                            $creatorName = $url->user->name ?? null;
                            $creatorEmail = $url->user->email ?? '';
                        @endphp
                        <flux:table.row :key="$url->id">
                            <flux:table.cell class="px-2! overflow-hidden">
                                <div class="flex min-w-0 flex-col gap-0.5">
                                    <div class="flex min-w-0 items-center gap-1.5" x-data="{ copied: false }">
                                        <flux:tooltip content="{{ $fullShortUrl }}" class="min-w-0 max-w-full">
                                            <a
                                                href="{{ route('urls.edit', $url) }}"
                                                class="block max-w-full truncate font-mono text-sm font-semibold text-zinc-900 hover:text-[#008A32] dark:text-white dark:hover:text-[#22d363]"
                                            >
                                                <span class="font-normal text-zinc-400 dark:text-zinc-500">/</span>{{ $url->id }}
                                            </a>
                                        </flux:tooltip>

                                        <flux:tooltip content="Copy short URL">
                                            <flux:button
                                                type="button"
                                                size="xs"
                                                variant="ghost"
                                                square
                                                class="shrink-0"
                                                aria-label="Copy {{ $fullShortUrl }}"
                                                x-on:click="navigator.clipboard?.writeText(@js($fullShortUrl)); copied = true; setTimeout(() => copied = false, 1800)"
                                            >
                                                <flux:icon.clipboard-document variant="micro" x-show="!copied" />
                                                <flux:icon.check variant="micro" class="text-[#008A32] dark:text-[#22d363]" x-show="copied" x-cloak />
                                            </flux:button>
                                        </flux:tooltip>
                                    </div>

                                    <div class="flex items-center gap-1.5 text-xs text-zinc-500 sm:hidden dark:text-zinc-400">
                                        <span class="truncate">{{ $host }}{{ $path }}</span>
                                        <span class="shrink-0 font-mono tabular-nums text-zinc-400">&middot; {{ number_format($url->redirect_count) }}</span>
                                    </div>
                                </div>
                            </flux:table.cell>

                            <flux:table.cell class="hidden sm:table-cell px-2! overflow-hidden">
                                <div class="flex min-w-0 flex-col gap-1 overflow-hidden">
                                    <flux:tooltip content="{{ $url->long_url }}" class="block min-w-0 max-w-full">
                                        <a
                                            href="{{ $url->long_url }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="block max-w-full truncate text-sm text-zinc-700 hover:text-zinc-900 hover:underline dark:text-zinc-300 dark:hover:text-white"
                                        >
                                            <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $host }}</span><span class="text-zinc-500 dark:text-zinc-400">{{ $path }}</span>
                                        </a>
                                    </flux:tooltip>

                                    @if ($hasUtm)
                                        <div class="flex flex-wrap items-center gap-1 whitespace-normal">
                                            @if (filled($url->utm_campaign))
                                                <flux:badge size="sm" color="green" icon="tag" class="max-w-full truncate">{{ $url->utm_campaign }}</flux:badge>
                                            @endif
                                            @if (filled($url->utm_source))
                                                <flux:badge size="sm" color="zinc" class="max-w-full truncate">{{ $url->utm_source }}</flux:badge>
                                            @endif
                                            @if (filled($url->utm_medium))
                                                <flux:badge size="sm" color="zinc" class="max-w-full truncate">{{ $url->utm_medium }}</flux:badge>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </flux:table.cell>

                            <flux:table.cell class="hidden md:table-cell px-2! overflow-hidden">
                                @if ($creatorEmail || $creatorName)
                                    <div class="flex min-w-0 flex-col leading-tight">
                                        @if ($creatorName)
                                            <span class="truncate text-sm font-medium text-zinc-800 dark:text-zinc-200" title="{{ $creatorName }}">{{ $creatorName }}</span>
                                        @endif
                                        <span class="truncate text-xs text-zinc-500 dark:text-zinc-400" title="{{ $creatorEmail }}">{{ $creatorEmail }}</span>
                                    </div>
                                @else
                                    <span class="text-xs text-zinc-400">—</span>
                                @endif
                            </flux:table.cell>

                            <flux:table.cell align="end" class="hidden sm:table-cell px-2!">
                                <span @class([
                                    'inline-flex items-center rounded-full px-2.5 py-0.5 font-mono text-xs font-semibold tabular-nums',
                                    'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' => $url->redirect_count > 0,
                                    'bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400' => $url->redirect_count === 0,
                                ])>
                                    {{ number_format($url->redirect_count) }}
                                </span>
                            </flux:table.cell>

                            <flux:table.cell class="hidden lg:table-cell px-2! text-xs xl:text-sm text-zinc-600 dark:text-zinc-400">
                                {{ Carbon::parse($url->created_at)->format('M j, Y') }}
                            </flux:table.cell>

                            <flux:table.cell class="hidden lg:table-cell px-2! overflow-hidden text-xs xl:text-sm text-zinc-600 dark:text-zinc-400">
                                @if ($url->last_redirected_at)
                                    <flux:tooltip content="{{ Carbon::parse($url->last_redirected_at)->format('M j, Y g:i A') }}" class="block max-w-full">
                                        <span class="block truncate">{{ Carbon::parse($url->last_redirected_at)->diffForHumans() }}</span>
                                    </flux:tooltip>
                                @else
                                    <span class="text-zinc-400 dark:text-zinc-500">Never</span>
                                @endif
                            </flux:table.cell>

                            <flux:table.cell align="end" class="px-2!">
                                <div class="inline-flex items-center justify-end gap-0.5">
                                    <flux:tooltip content="Preview QR code">
                                        <flux:button
                                            type="button"
                                            size="xs"
                                            variant="ghost"
                                            square
                                            icon="qr-code"
                                            wire:click="openQrModal('{{ $url->id }}')"
                                            aria-label="Preview QR code for {{ $url->id }}"
                                        />
                                    </flux:tooltip>

                                    <flux:tooltip content="Edit link">
                                        <flux:button
                                            size="xs"
                                            variant="ghost"
                                            square
                                            icon="pencil-square"
                                            href="{{ route('urls.edit', $url) }}"
                                            aria-label="Edit {{ $url->id }}"
                                        />
                                    </flux:tooltip>

                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button size="xs" variant="ghost" square icon="ellipsis-horizontal" aria-label="More actions for {{ $url->id }}" />

                                        <flux:menu>
                                            <flux:menu.item
                                                icon="clipboard-document"
                                                x-on:click="navigator.clipboard?.writeText(@js($fullShortUrl))"
                                            >
                                                Copy short URL
                                            </flux:menu.item>
                                            <flux:menu.item
                                                icon="arrow-top-right-on-square"
                                                href="{{ route('site.redirect', $url) }}"
                                                target="_blank"
                                            >
                                                Test redirect
                                            </flux:menu.item>
                                            <flux:menu.item
                                                icon="qr-code"
                                                wire:click="openQrModal('{{ $url->id }}')"
                                            >
                                                View QR code
                                            </flux:menu.item>
                                            <flux:menu.item
                                                icon="pencil-square"
                                                href="{{ route('urls.edit', $url) }}"
                                            >
                                                Edit details
                                            </flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item
                                                icon="trash"
                                                variant="danger"
                                                wire:click="confirmDelete('{{ $url->id }}')"
                                            >
                                                Delete link
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="7" class="py-12">
                                <div class="flex flex-col items-center justify-center gap-3 text-center">
                                    <div class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400 dark:bg-zinc-800 dark:text-zinc-500">
                                        <flux:icon.link variant="outline" class="size-6" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="text-sm font-semibold text-zinc-900 dark:text-white">
                                            {{ $this->hasActiveFilters ? 'No URLs match your filters' : 'No URLs found' }}
                                        </div>
                                        <p class="max-w-sm text-xs text-zinc-500 dark:text-zinc-400">
                                            @if ($this->hasActiveFilters)
                                                Try adjusting your search query, creator filter, or status tab to see more links.
                                            @else
                                                Get started by creating your first shortened Marshall URL and QR code.
                                            @endif
                                        </p>
                                    </div>
                                    <div class="pt-1">
                                        @if ($this->hasActiveFilters)
                                            <flux:button type="button" wire:click="resetFilters" variant="subtle" size="sm">
                                                Reset filters
                                            </flux:button>
                                        @else
                                            <flux:button href="{{ route('urls.create') }}" variant="primary" size="sm" icon="plus">
                                                Create Short URL
                                            </flux:button>
                                        @endif
                                    </div>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    <flux:modal name="qr-preview" class="md:w-[26rem]">
        @if ($this->qrPreviewUrl)
            @php
                $preview = $this->qrPreviewUrl;
                $previewShortUrl = $this->shortBaseUrl . '/' . $preview->id;
                $qrImageUrl = Storage::disk('public')->url('qr_codes/' . $preview->id . '.svg');
            @endphp
            <div class="space-y-5">
                <div class="space-y-1">
                    <flux:heading size="lg">QR Code &amp; Short Link</flux:heading>
                    <flux:text class="text-sm">Ready for print materials, slides, and campus signage.</flux:text>
                </div>

                <div class="flex justify-center">
                    <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-700">
                        <img
                            src="{{ $qrImageUrl }}"
                            alt="QR code for {{ $previewShortUrl }}"
                            class="size-52 object-contain"
                        />
                    </div>
                </div>

                <flux:input label="Shortened URL" value="{{ $previewShortUrl }}" readonly copyable class:input="font-mono text-sm" />

                <div class="space-y-1">
                    <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Destination</div>
                    <p class="break-all rounded-lg bg-zinc-50 px-3 py-2 font-mono text-xs text-zinc-700 dark:bg-zinc-800/80 dark:text-zinc-300">
                        {{ $preview->long_url }}
                    </p>
                </div>

                <div class="flex items-center justify-between gap-2 pt-1">
                    <flux:button
                        variant="primary"
                        icon="arrow-down-tray"
                        href="{{ $qrImageUrl }}"
                        download="gomarshall-{{ $preview->id }}.svg"
                    >
                        Download SVG
                    </flux:button>

                    <div class="flex items-center gap-2">
                        <flux:button variant="subtle" href="{{ route('urls.edit', $preview) }}">
                            Edit
                        </flux:button>
                        <flux:modal.close>
                            <flux:button variant="ghost">Close</flux:button>
                        </flux:modal.close>
                    </div>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="confirm-delete" class="md:w-[26rem]">
        @if ($this->deletingUrl)
            <div class="space-y-5">
                <div class="flex items-start gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-50 text-red-600 dark:bg-red-500/15 dark:text-red-400">
                        <flux:icon.exclamation-triangle variant="outline" class="size-5" />
                    </div>
                    <div class="space-y-1">
                        <flux:heading size="lg">Delete short URL?</flux:heading>
                        <flux:text class="text-sm">
                            Removing <span class="font-mono font-semibold text-zinc-900 dark:text-white">/{{ $this->deletingUrl->id }}</span> will immediately break any printed QR codes or links pointing to it.
                        </flux:text>
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="deleteConfirmed" icon="trash">
                        Delete permanently
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
