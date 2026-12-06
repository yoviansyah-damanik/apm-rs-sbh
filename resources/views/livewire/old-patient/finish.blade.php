<div class="flex flex-col items-center justify-center gap-3 w-full">
    <div class="w-full" data-area="print" data-printable="antrean-loket" data-page-type="antrean">
        <x-queue-number type="poli" :queueNumber="$registrationData['kd_poli'] . '-' . $registrationData['no_reg']" :date="now()->format('Y-m-d')" :data="$registrationData" />
    </div>

    <div class="flex w-full gap-3 print:hidden">
        <flux:button size="2xl" variant="primary" color="red"
            x-on:click="printArea('antrean-loket'); window.addEventListener('afterprint', () => $wire.backToHome(), { once: true })"
            class="h-24 !text-3xl flex-1">
            Cetak Antrean Poli
        </flux:button>

        <livewire:old-patient.sep-print :noRawat="$registrationData['no_rawat']" wire:key="sep-print" lazy />
    </div>
</div>
