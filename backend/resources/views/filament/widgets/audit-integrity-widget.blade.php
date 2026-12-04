<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                    Tamper-Evident Audit Ledger Status
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    SHA-256 hash chain verification across {{ $checkedCount }} immutable audit entries.
                </p>
            </div>
            <div class="flex items-center gap-3">
                <span class="rounded-full px-3 py-1 text-xs font-bold {{ $chainValid ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                    {{ $chainValid ? 'CHAIN INTACT' : 'TAMPER DETECTED' }}
                </span>
                <x-filament::button size="sm" color="primary" wire:click="verifyNow">
                    Verify Hash Chain
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
