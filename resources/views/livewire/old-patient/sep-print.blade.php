<div class="flex-1">
    @if ($sheet)
        <flux:button size="2xl" variant="primary"
            x-on:click="$wire.markPrinted().then(() => $nextTick(() => printArea('sep')))"
            class="h-24 !text-3xl w-full print:hidden">
            Cetak SEP
        </flux:button>

        <x-sep-sheet :data="$sheet" />
    @endif
</div>
