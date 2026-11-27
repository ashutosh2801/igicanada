@props([
    'currentPageOptionProperty' => 'tableRecordsPerPage',
    'extremeLinks' => false,
    'paginator',
    'pageOptions' => [],
])

@php
    use Illuminate\Contracts\Pagination\CursorPaginator;

    $isRtl = __('filament-panels::layout.direction') === 'rtl';
    $isSimple = ! $paginator instanceof \Illuminate\Pagination\LengthAwarePaginator;
    $usesGoToPage = $this instanceof \App\Filament\Resources\Products\Pages\ListProducts
        || $this instanceof \App\Filament\Resources\Inventory\Pages\ListInventory;
@endphp

<nav
    aria-label="{{ __('filament::components/pagination.label') }}"
    {{ $attributes->class(['fi-pagination', 'fi-simple' => $isSimple]) }}
>
    @if ((! $usesGoToPage) && (! $paginator->onFirstPage()))
        @php
            $wireClickAction = $paginator instanceof CursorPaginator
                ? "setPage('{$paginator->previousCursor()->encode()}', '{$paginator->getCursorName()}')"
                : "previousPage('{$paginator->getPageName()}')";
        @endphp
        <x-filament::button color="gray" rel="prev" :wire:click="$wireClickAction" :wire:key="$this->getId() . '.pagination.previous'" class="fi-pagination-previous-btn">
            {{ __('filament::components/pagination.actions.previous.label') }}
        </x-filament::button>
    @endif

    @if (! $isSimple)
        <span class="fi-pagination-overview">
            {{ trans_choice('filament::components/pagination.overview', $paginator->total(), ['first' => \Illuminate\Support\Number::format($paginator->firstItem() ?? 0), 'last' => \Illuminate\Support\Number::format($paginator->lastItem() ?? 0), 'total' => \Illuminate\Support\Number::format($paginator->total())]) }}
        </span>
    @endif

    @if (count($pageOptions) > 1)
        <div class="fi-pagination-records-per-page-select-ctn">
            <label class="fi-pagination-records-per-page-select fi-compact">
                <x-filament::input.wrapper>
                    <x-filament::input.select :wire:model.live="$currentPageOptionProperty">
                        @foreach ($pageOptions as $option)
                            <option value="{{ $option }}">{{ $option === 'all' ? __('filament::components/pagination.fields.records_per_page.options.all') : $option }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <span class="fi-sr-only">{{ __('filament::components/pagination.fields.records_per_page.label') }}</span>
            </label>

            <label class="fi-pagination-records-per-page-select">
                <x-filament::input.wrapper :prefix="__('filament::components/pagination.fields.records_per_page.label')">
                    <x-filament::input.select :wire:model.live="$currentPageOptionProperty">
                        @foreach ($pageOptions as $option)
                            <option value="{{ $option }}">{{ $option === 'all' ? __('filament::components/pagination.fields.records_per_page.options.all') : $option }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

        </div>
    @endif

    @if ($usesGoToPage && (! $isSimple) && $paginator->hasPages())
        <div class="fi-pagination-go-to-ctn">
            {{-- Custom list (not a native <select>) so the current page can be scrolled to the middle when it opens. --}}
            <div
                class="fi-pagination-go-to"
                wire:key="{{ $this->getId() }}.pagination.go-to-page.{{ $paginator->currentPage() }}.{{ $paginator->lastPage() }}"
                x-data="{
                    open: false,
                    current: {{ $paginator->currentPage() }},
                    toggle() {
                        this.open = ! this.open
                        if (this.open) {
                            this.$nextTick(() => {
                                const list = this.$refs.list
                                const active = list?.querySelector('[data-current]')
                                if (list && active) {
                                    list.scrollTop = active.offsetTop - (list.clientHeight / 2) + (active.offsetHeight / 2)
                                }
                            })
                        }
                    },
                    go(page) {
                        this.open = false
                        if (page === this.current) return
                        this.$wire.gotoPage(page, '{{ $paginator->getPageName() }}').then(() => {
                            const table = document.querySelector('.fi-ta')
                            if (table) {
                                window.scrollTo({ top: Math.max(0, table.getBoundingClientRect().top + window.scrollY - 80), behavior: 'instant' })
                            } else {
                                window.scrollTo({ top: 0, behavior: 'instant' })
                            }
                        })
                    },
                }"
                x-on:click.outside="open = false"
                x-on:keydown.escape.window="open = false"
            >
                <span>Go to page</span>
                <div class="fi-pagination-go-to-menu">
                    <button type="button" class="fi-pagination-go-to-trigger" x-on:click="toggle()" aria-haspopup="listbox" x-bind:aria-expanded="open" aria-label="Go to page">
                        <span>{{ $paginator->currentPage() }}</span>
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
                    </button>
                    <ul x-ref="list" x-show="open" x-cloak role="listbox" class="fi-pagination-go-to-list">
                        @for ($page = 1; $page <= $paginator->lastPage(); $page++)
                            <li
                                role="option"
                                aria-selected="{{ $page === $paginator->currentPage() ? 'true' : 'false' }}"
                                @if ($page === $paginator->currentPage()) data-current @endif
                                x-on:click="go({{ $page }})"
                            >{{ $page }}</li>
                        @endfor
                    </ul>
                </div>
                <span class="fi-pagination-go-to-total">of {{ \Illuminate\Support\Number::format($paginator->lastPage()) }}</span>
            </div>
        </div>
    @endif

    @if ((! $usesGoToPage) && $paginator->hasMorePages())
        @php
            $wireClickAction = $paginator instanceof CursorPaginator
                ? "setPage('{$paginator->nextCursor()->encode()}', '{$paginator->getCursorName()}')"
                : "nextPage('{$paginator->getPageName()}')";
        @endphp
        <x-filament::button color="gray" rel="next" :wire:click="$wireClickAction" :wire:key="$this->getId() . '.pagination.next'" class="fi-pagination-next-btn">
            {{ __('filament::components/pagination.actions.next.label') }}
        </x-filament::button>
    @endif

    @if ((! $usesGoToPage) && (! $isSimple) && $paginator->hasPages())
        <ol class="fi-pagination-items">
            @if (! $paginator->onFirstPage())
                @if ($extremeLinks)
                    <x-filament::pagination.item :aria-label="__('filament::components/pagination.actions.first.label')" :icon="$isRtl ? \Filament\Support\Icons\Heroicon::ChevronDoubleRight : \Filament\Support\Icons\Heroicon::ChevronDoubleLeft" :icon-alias="$isRtl ? \Filament\Support\View\SupportIconAlias::PAGINATION_FIRST_BUTTON_RTL : \Filament\Support\View\SupportIconAlias::PAGINATION_FIRST_BUTTON" rel="first" :wire:click="'gotoPage(1, \'' . $paginator->getPageName() . '\')'" :wire:key="$this->getId() . '.pagination.first'" />
                @endif
                <x-filament::pagination.item :aria-label="__('filament::components/pagination.actions.previous.label')" :icon="$isRtl ? \Filament\Support\Icons\Heroicon::ChevronRight : \Filament\Support\Icons\Heroicon::ChevronLeft" :icon-alias="$isRtl ? [\Filament\Support\View\SupportIconAlias::PAGINATION_PREVIOUS_BUTTON_RTL, \Filament\Support\View\SupportIconAlias::PAGINATION_PREVIOUS_BUTTON] : \Filament\Support\View\SupportIconAlias::PAGINATION_PREVIOUS_BUTTON" rel="prev" :wire:click="'previousPage(\'' . $paginator->getPageName() . '\')'" :wire:key="$this->getId() . '.pagination.previous'" />
            @endif

            @foreach ($paginator->render()->offsetGet('elements') as $element)
                @if (is_string($element))
                    <x-filament::pagination.item disabled :label="$element" />
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <x-filament::pagination.item :active="$page === $paginator->currentPage()" :aria-label="trans_choice('filament::components/pagination.actions.go_to_page.label', $page, ['page' => \Illuminate\Support\Number::format($page)])" :label="\Illuminate\Support\Number::format($page)" :wire:click="'gotoPage(' . $page . ', \'' . $paginator->getPageName() . '\')'" :wire:key="$this->getId() . '.pagination.' . $paginator->getPageName() . '.' . $page" />
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <x-filament::pagination.item :aria-label="__('filament::components/pagination.actions.next.label')" :icon="$isRtl ? \Filament\Support\Icons\Heroicon::ChevronLeft : \Filament\Support\Icons\Heroicon::ChevronRight" :icon-alias="$isRtl ? [\Filament\Support\View\SupportIconAlias::PAGINATION_NEXT_BUTTON_RTL, \Filament\Support\View\SupportIconAlias::PAGINATION_NEXT_BUTTON] : \Filament\Support\View\SupportIconAlias::PAGINATION_NEXT_BUTTON" rel="next" :wire:click="'nextPage(\'' . $paginator->getPageName() . '\')'" :wire:key="$this->getId() . '.pagination.next'" />
                @if ($extremeLinks)
                    <x-filament::pagination.item :aria-label="__('filament::components/pagination.actions.last.label')" :icon="$isRtl ? \Filament\Support\Icons\Heroicon::ChevronDoubleLeft : \Filament\Support\Icons\Heroicon::ChevronDoubleRight" :icon-alias="$isRtl ? \Filament\Support\View\SupportIconAlias::PAGINATION_LAST_BUTTON_RTL : \Filament\Support\View\SupportIconAlias::PAGINATION_LAST_BUTTON" rel="last" :wire:click="'gotoPage(' . $paginator->lastPage() . ', \'' . $paginator->getPageName() . '\')'" :wire:key="$this->getId() . '.pagination.last'" />
                @endif
            @endif
        </ol>
    @endif
</nav>
