<div class="fi-ta-data-terpilah-column-headers hidden items-center border-b border-gray-200 bg-gray-50 text-sm font-semibold text-gray-700 dark:border-white/5 dark:bg-white/5 dark:text-gray-300 md:flex">
    <div class="w-10 shrink-0"></div>

    <x-filament::grid
        :default="1"
        :md="4"
        :two-xl="6"
        class="flex-1 gap-1 md:gap-3 2xl:gap-3"
    >
        @foreach ($columns as $column)
            <div class="min-w-0 py-3">
                {{ $column->getLabel() }}
            </div>
        @endforeach
    </x-filament::grid>
</div>
