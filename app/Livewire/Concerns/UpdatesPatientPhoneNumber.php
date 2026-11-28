<?php

namespace App\Livewire\Concerns;

use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

/**
 * Update no. HP pasien (SIMRS) dari komponen yang memiliki properti $patient.
 * Jika koneksi DB terputus (mis. "MySQL server has gone away"), lakukan reconnect lalu ulangi sekali.
 */
trait UpdatesPatientPhoneNumber
{
    #[On('updatePhoneNumber')]
    public function updatePhoneNumber($newPhoneNumber): void
    {
        if (!$this->patient || blank($newPhoneNumber)) {
            return;
        }

        $update = fn () => $this->patient->update(['no_tlp' => $newPhoneNumber]);

        $updated = rescue($update, function () use ($update) {
            DB::connection($this->patient->getConnectionName())->reconnect();

            return rescue($update, function (\Throwable $e) {
                ActivityLogService::error('database', 'update_no_hp', "Gagal update no. HP pasien: {$e->getMessage()}", [
                    'no_rkm_medis' => $this->patient->no_rkm_medis,
                ]);

                return false;
            });
        }, false);

        if ($updated) {
            ActivityLogService::success('database', 'update_no_hp', 'No. HP pasien berhasil diperbarui', [
                'no_rkm_medis' => $this->patient->no_rkm_medis,
            ]);
        }
    }
}
