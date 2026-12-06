<?php

namespace App\Services;

use App\Helpers\QrHelper;
use App\Helpers\SettingHelper;
use App\Models\Register;
use App\Models\Sep;
use App\Models\SepInternal;
use Carbon\Carbon;
use Picqer\Barcode\BarcodeGeneratorSVG;

class SepPrintService
{
    /**
     * Ambil SEP (reguler/internal) beserta no. reg berdasarkan no. rawat. Null jika SEP tidak ada.
     */
    public function find(string $noRawat): ?array
    {
        $sep = Sep::where('no_rawat', $noRawat)->first()
            ?? SepInternal::where('no_rawat', $noRawat)->first();

        if (!$sep) {
            return null;
        }

        return [
            ...$sep->toArray(),
            'no_reg' => Register::where('no_rawat', $noRawat)->value('no_reg'),
        ];
    }

    /**
     * Susun data tampilan lembar SEP dari kolom bridging_sep.
     */
    public function format(array $sep, int $printCount = 1, ?Carbon $printedAt = null): array
    {
        $printedAt ??= now();
        $patientName = (string) ($sep['nama_pasien'] ?? '');

        return [
            'title' => 'SURAT ELEGIBILITAS PESERTA',
            'hospital' => strtoupper((string) SettingHelper::get('hospitalName')),
            'barcode' => $this->barcode((string) $sep['no_sep']),
            'left' => [
                ['No. SEP', $sep['no_sep']],
                ['Tgl. SEP', $this->date($sep['tglsep'] ?? null)],
                ['No. Kartu', ($sep['no_kartu'] ?? '-') . ' ( MR : ' . ($sep['nomr'] ?? '-') . ' )'],
                ['Nama Peserta', $patientName],
                ['Tgl. Lahir', $this->date($sep['tanggal_lahir'] ?? null)],
                ['No.Telepon', $sep['notelep'] ?? '-'],
                ['Sub/Spesialis', $sep['nmpolitujuan'] ?? '-'],
                ['Dokter', $sep['nmdpjplayanan'] ?? $sep['nmdpdjp'] ?? '-'],
                ['Faskes Perujuk', $sep['nmppkrujukan'] ?? '-'],
                ['Diagnosa Awal', trim(($sep['diagawal'] ?? '') . ' - ' . ($sep['nmdiagnosaawal'] ?? ''), ' -') ?: '-'],
            ],
            'note' => ['Catatan', filled($sep['catatan'] ?? null) ? $sep['catatan'] : '-'],
            'right' => [
                ['No. Rawat', $sep['no_rawat'] ?? '-'],
                ['No. Reg', $sep['no_reg'] ?? '-'],
                ['Peserta', $sep['peserta'] ?? '-'],
                ['Jns. Rawat', $this->serviceType($sep['jnspelayanan'] ?? null)],
            ],
            'visitPurpose' => ['Jns.Kunjungan', $this->visitPurpose($sep['tujuankunjungan'] ?? null)],
            'rightBottom' => [
                ['Poli Perujuk', '-'],
                ['Kls. Hak', $this->classLabel($sep['klsrawat'] ?? null)],
                ['Kls. Rawat', $this->classLabel($sep['klsrawat'] ?? null)],
                ['Penjamin', 'BPJS Kesehatan'],
            ],
            'printCount' => $printCount,
            'printedAt' => $printedAt->format('d/m/Y g:i:s A'),
            'patientName' => strtoupper($patientName),
            'qr' => QrHelper::svgDataUri($this->signatureText($sep)),
        ];
    }

    /**
     * Data contoh untuk simulasi cetak (tidak mengambil data dari database).
     * $type: 'rawat-jalan' (poli) atau 'rawat-inap'.
     */
    public function sample(string $type = 'rawat-jalan'): array
    {
        $data = $this->sampleOutpatient();

        if ($type === 'rawat-inap') {
            return [
                ...$data,
                'no_sep' => '0220R0021226V000574',
                'nmpolitujuan' => 'PENYAKIT DALAM',
                'nmdpjplayanan' => 'dr. RISKI HARAHAP, Sp.PD',
                'diagawal' => 'K29.7',
                'nmdiagnosaawal' => 'Gastritis, unspecified',
                'catatan' => 'Rujukan IGD',
                'no_rawat' => 'D20261206000003',
                'no_reg' => '001',
                'jnspelayanan' => '1',
                'tujuankunjungan' => '',
                'klsrawat' => '2',
            ];
        }

        return $data;
    }

    private function sampleOutpatient(): array
    {
        return [
            'no_sep' => '0220R0021226V000573',
            'tglsep' => '2026-12-06',
            'no_kartu' => '0003553173674',
            'nomr' => '044904',
            'nama_pasien' => 'ALESHA FAKHIRAH LUBIS',
            'tanggal_lahir' => '2023-10-06',
            'notelep' => '085371891606',
            'nmpolitujuan' => 'INSTALASI GAWAT DARURAT',
            'nmdpjplayanan' => 'dr. AHMAD NAZHARUDDIN LUBIS',
            'nmppkrujukan' => 'RUMKIT TK IV PADANGSIDIMPUAN',
            'diagawal' => 'A09.9',
            'nmdiagnosaawal' => 'Gastroenteritis and colitis of unspecified origin',
            'catatan' => '',
            'no_rawat' => 'C20261206000012',
            'no_reg' => '011',
            'peserta' => 'PBPU DAN BP PEMERINTAH DAERAH',
            'jnspelayanan' => '2',
            'tujuankunjungan' => '0',
            'klsrawat' => '3',
        ];
    }

    private function barcode(string $noSep): string
    {
        $svg = (new BarcodeGeneratorSVG())->getBarcode($noSep, BarcodeGeneratorSVG::TYPE_CODE_128, 1, 40);
        $svg = preg_replace('/<svg /', '<svg preserveAspectRatio="none" ', $svg, 1);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function signatureText(array $sep): string
    {
        return implode("\n", [
            'Dikeluarkan di ' . SettingHelper::get('hospitalName') . ', Kabupaten/Kota ' . SettingHelper::get('hospitalCity'),
            'Ditandatangani secara elektronik oleh',
            strtoupper((string) ($sep['nama_pasien'] ?? '')),
            'ID ' . ($sep['no_kartu'] ?? '-'),
            $this->date($sep['tglsep'] ?? null),
        ]);
    }

    private function date(mixed $value): string
    {
        return $value ? Carbon::parse($value)->format('d/m/Y') : '-';
    }

    private function serviceType(mixed $value): string
    {
        return match ((string) $value) {
            '1' => 'Rawat Inap',
            '2' => 'Rawat Jalan',
            default => '-',
        };
    }

    private function visitPurpose(mixed $value): string
    {
        return match ((string) $value) {
            '0' => '- Konsultasi dokter(pertama)',
            '1' => '- Prosedur',
            '2' => '- Konsultasi dokter(kontrol)',
            default => '-',
        };
    }

    private function classLabel(mixed $value): string
    {
        return filled($value) ? 'Kelas ' . $value : '-';
    }
}
