<?php

namespace App\Livewire\OldPatient;

use App\Models\ActivityLog;
use App\Services\ActivityLogService;
use App\Services\SepPrintService;
use Livewire\Component;

class SepPrint extends Component
{
    public string $noRawat;
    public ?array $sep = null;
    public int $printCount = 1;

    public function mount(): void
    {
        $this->sep = app(SepPrintService::class)->find($this->noRawat);

        if ($this->sep) {
            $this->printCount = $this->loggedPrintCount() + 1;
        }
    }

    /**
     * Dipanggil sebelum cetak: catat log dan perbarui nomor cetakan pada lembar SEP.
     */
    public function markPrinted(): int
    {
        ActivityLogService::success('system', 'cetak_sep', "SEP {$this->sep['no_sep']} dicetak", [
            'no_sep' => $this->sep['no_sep'],
            'no_rawat' => $this->noRawat,
            'no_rkm_medis' => $this->sep['nomr'] ?? null,
        ]);

        $this->printCount = max($this->loggedPrintCount(), $this->printCount);

        return $this->printCount;
    }

    public function render()
    {
        return view('livewire.old-patient.sep-print', [
            'sheet' => $this->sep
                ? app(SepPrintService::class)->format($this->sep, $this->printCount)
                : null,
        ]);
    }

    public function placeholder()
    {
        return view('placeholders.sep-print');
    }

    private function loggedPrintCount(): int
    {
        return ActivityLog::where('event', 'cetak_sep')
            ->where('context', 'like', '%"no_sep":"' . $this->sep['no_sep'] . '"%')
            ->count();
    }
}
