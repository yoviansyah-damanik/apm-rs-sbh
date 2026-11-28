<?php

namespace App\Livewire;

use App\Enums\PurposeOfVisit;
use App\Helpers\SettingHelper;
use App\Models\BpjsDoctor;
use App\Models\BpjsPolyclinic;
use App\Models\ControlLetter;
use App\Models\Register;
use App\Models\JknRef;
use App\Models\PatientDiagnose;
use App\Models\Sep;
use App\Models\SepInternal;
use App\Services\ActivityLogService;
use App\Services\BpjsService;
use App\Services\RegisterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Jantinnerezo\LivewireAlert\Facades\LivewireAlert;
use Livewire\Component;

class Elegtability extends Component
{
    // TARIK
    public $reference;
    public $controlLetter;
    public $payType;
    public array $participantData;
    public $patient;
    public $schedule;
    public $purposeOfVisit;
    // END TARIK
    public $patientName;
    public $mrNumber;
    public $phoneNumber;
    public $nik;
    public $participantNumber;
    public $birthDate;
    public $refOriginId;
    public $refOrigin;
    public $refNumber;
    public $refOriginVisit;
    public $refDate;
    public $sepDate;
    public $servicePPKId;
    public $servicePPK;
    public $doctorId;
    public $doctorName;
    public $polyclinicId;
    public $polyclinicName;
    public $serviceType;
    public $classRights;
    public $classRightsName;
    public $note;
    public $serviceAssessment;
    public $procedureFlag;
    public $support;
    public $executive = 0;
    public $cob = 0;
    public $cataract = 0;
    public $controlNumber;
    public $user = 'APM';
    public BpjsDoctor $bpjsDoctor;
    public BpjsPolyclinic $bpjsPolyclinic;
    public bool $isOriginValid = true;
    public $diagnose;
    public $diagnoseId;

    public $status = '1'; //  1. Onsite, 2. JKN

    public function mount(): void
    {
        $this->bpjsDoctor = BpjsDoctor::where('kd_dokter', $this->schedule['doctor']['kd_dokter'])
            ->first();
        $this->bpjsPolyclinic = BpjsPolyclinic::where('kd_poli_rs', $this->schedule['polyclinic']['kd_poli'])
            ->first();

        // SET PASIEN
        $this->setPatientData();
        $this->checkSep();

    }

    public function checkSep()
    {
        $existSep = Sep::where([
            ['tglsep', now()->format('Y-m-d')],
            ['nomr', $this->mrNumber]
        ])
            ->exists();

        if ($existSep) {
            $this->dispatch('setFormStep');
        } else {
            // SET RUJUKAN
            $this->setReferalData();
            // SET SEP
            $this->setSepData();
        }
    }

    public function render()
    {
        return view('livewire.elegtability');
    }

    public function placeholder()
    {
        return view('placeholders.elegtability');
    }

    public function setPatientData(): void
    {
        $this->patientName = $this->participantData['peserta']['nama'];
        $this->mrNumber = $this->patient['no_rkm_medis'];
        $this->phoneNumber = $this->patient['no_tlp'];
        $this->birthDate = $this->participantData['peserta']['tglLahir'];
        $this->nik = $this->participantData['peserta']['nik'];
        $this->participantNumber = $this->participantData['peserta']['noKartu'];
    }

    public function setReferalData(): void
    {
        $this->refOrigin = '';
        $this->refOriginId = '';
        $this->refNumber = '';
        $this->refDate = '';
        $this->controlNumber = '';
        $this->diagnose = '';
        $this->diagnoseId = '';


        $bpjsService = new BpjsService($this->participantData['peserta']['noKartu']);

        // Perlu ditambahkan validasi, apabila tanggal rencana kontrol pada surat kontrol di SIMRS lebih kecil daripada rencana kontrol di service
        // otomatis SIMRS hanya perlu melakukan update data tanpa mengirim ulang ke service bpjs
        if (in_array($this->purposeOfVisit->name, [PurposeOfVisit::Kontrol->name, PurposeOfVisit::KontrolPostRanap->name])) {
            $existControl = ControlLetter::firstOrCreate([
                'no_surat' => $this->controlLetter['noSuratKontrol'],
            ], [
                'no_sep' => $this->controlLetter['sep']['noSep'],
                'tgl_surat' => $this->controlLetter['tglTerbit'],
                'tgl_rencana' => $this->controlLetter['tglRencanaKontrol'],
                'kd_dokter_bpjs' => $this->controlLetter['kodeDokter'],
                'nm_dokter_bpjs' => $this->controlLetter['namaDokter'],
                'kd_poli_bpjs' => $this->controlLetter['poliTujuan'],
                'nm_poli_bpjs' => $this->controlLetter['namaPoliTujuan'],
            ]);

            if (
                $existControl['tgl_rencana'] != now()->setTimezone('Asia/Jakarta')->format('Y-m-d')
                || $existControl['kd_dokter_bpjs'] != $this->bpjsDoctor->kd_dokter_bpjs
                || $existControl['kd_poli_bpjs'] != $this->bpjsPolyclinic->kd_poli_bpjs
            ) {
                $updateControl = $bpjsService->updateControlNumber(
                    $this->controlLetter['noSuratKontrol'],
                    $this->controlLetter['sep']['noSep'],
                    $this->bpjsDoctor->kd_dokter_bpjs,
                    $this->bpjsPolyclinic->kd_poli_bpjs,
                    now()->setTimezone('Asia/Jakarta')->format('Y-m-d'),
                );

                $isAlreadyUpdated = isset($updateControl['data']['metaData']['code'], $updateControl['data']['metaData']['message'])
                    && $updateControl['data']['metaData']['code'] == 203
                    && str_contains($updateControl['data']['metaData']['message'], 'Tanggal Yang Sama');

                if (isset($updateControl['success']) && $updateControl['success'] === false && !$isAlreadyUpdated) {
                    $errorMessage = $updateControl['data']['metaData']['message'] ?? 'Koneksi ke server BPJS gagal';

                    ActivityLogService::error('bpjs', 'update_control_number', "Gagal memperbarui rencana kontrol: {$errorMessage}", [
                        'no_surat' => $this->controlLetter['noSuratKontrol'],
                        'no_rkm_medis' => $this->mrNumber,
                        'response_code' => $updateControl['data']['metaData']['code'] ?? null,
                    ]);

                    LivewireAlert::error()
                        ->title("Terjadi kesalahan saat memperbarui tanggal kontrol.")
                        ->text($errorMessage)
                        ->timer(0)
                        ->show();
                    $this->isOriginValid = false;
                    return;
                } else {
                    $existControl->update([
                        'tgl_rencana' => now()->format('Y-m-d'),
                        'kd_dokter_bpjs' => $this->bpjsDoctor->kd_dokter_bpjs,
                        'nm_dokter_bpjs' => $this->bpjsDoctor->nm_dokter_bpjs,
                        'kd_poli_bpjs' => $this->bpjsPolyclinic->kd_poli_bpjs,
                        'nm_poli_bpjs' => $this->bpjsPolyclinic->nm_poli_bpjs,
                    ]);

                    ActivityLogService::success('bpjs', 'update_control_number', $isAlreadyUpdated
                        ? 'Rencana kontrol sudah diterbitkan di tanggal yang sama, suratkontrol lokal diperbarui'
                        : 'Rencana kontrol berhasil diperbarui ke BPJS', [
                        'no_surat' => $this->controlLetter['noSuratKontrol'],
                        'no_rkm_medis' => $this->mrNumber,
                        'response_code' => $updateControl['data']['metaData']['code'] ?? null,
                    ]);

                    LivewireAlert::success()
                        ->title("Status Surat Kontrol")
                        ->text("Surat kontrol anda berhasil diperbarui.")
                        ->show();
                }
            }

            $this->controlNumber = $this->controlLetter['noSuratKontrol'];

            $this->refOriginId = $this->controlLetter['sep']['provPerujuk']['kdProviderPerujuk'];
            $this->refOrigin = $this->controlLetter['sep']['provPerujuk']['nmProviderPerujuk'];
            // $this->refOriginVisit = Str::containsAll($this->refOriginId, ['R', 'S'], ignoreCase: true) ? 2 : 1;
            $this->refOriginVisit = $this->controlLetter['sep']['provPerujuk']['asalRujukan'];
            if ($this->purposeOfVisit->name == PurposeOfVisit::Kontrol->name) {
                $this->refNumber = $this->controlLetter['sep']['provPerujuk']['noRujukan'];
                $this->refDate = $this->controlLetter['sep']['provPerujuk']['tglRujukan'];
                $this->diagnoseId = 'Z09.8';
                $this->diagnose = 'Follow-up examination after other treatment for other conditions';
            } else {
                $this->refNumber = $this->controlLetter['sep']['noSep'];
                $this->refDate = $this->controlLetter['sep']['tglSep'];
                $this->diagnoseId = 'Z09.9';
                $this->diagnose = 'Follow-up examination after unspecified treatment for other conditions';
            }
        } else {
            $this->refNumber = $this->reference['noKunjungan'];
            $this->refOriginId = $this->reference['provPerujuk']['kode'];
            $this->refOrigin = $this->reference['provPerujuk']['nama'];
            $this->refDate = $this->reference['tglKunjungan'];
            $this->diagnoseId = $this->reference['diagnosa']['kode'];
            $this->diagnose = $this->reference['diagnosa']['nama'];
            $this->refOriginVisit = Str::contains($this->refOriginId, ['R', 'S'], ignoreCase: true) ? 2 : 1;
        }
    }

    public function backToSchedule(): void
    {
        $this->dispatch('setFormStep', 3);
    }

    public function setSepData(): void
    {
        // DOKTER
        $this->doctorId = $this->bpjsDoctor->kd_dokter_bpjs;
        $this->doctorName = $this->bpjsDoctor->nm_dokter_bpjs;

        // POLI
        $this->polyclinicId = $this->bpjsPolyclinic->kd_poli_bpjs;
        $this->polyclinicName = $this->bpjsPolyclinic->nm_poli_bpjs;

        // SEP
        $this->sepDate = now()->setTimezone('Asia/Jakarta')->format('Y-m-d');

        $this->servicePPKId = SettingHelper::get('hospitalBpjsCode');
        $this->servicePPK = SettingHelper::get('hospitalName');
        $this->serviceType = 2; // 1. Ranap 2. Ralan
        $this->classRights = $this->participantData['peserta']['hakKelas']['kode'];
        $this->note = $this->getSepData($this->purposeOfVisit->name)['note'];
        $this->serviceAssessment = $this->getSepData($this->purposeOfVisit->name)['serviceAssessment']['code'];
        $this->procedureFlag = $this->getSepData($this->purposeOfVisit->name)['flagProcedure']['code'];
        $this->support = $this->getSepData($this->purposeOfVisit->name)['support']['code'];
        $this->executive = 0;
        $this->cob = 0;
    }

    /* "tujuanKunj":        {"0": Normal,
     *                       "1": Prosedur,
     *                       "2": Konsul Dokter},
     * "flagProcedure":      {"0": Prosedur Tidak Berkelanjutan,
     *                       "1": Prosedur dan Terapi Berkelanjutan} ==> diisi "" jika tujuanKunj = "0",
     * "kdPenunjang":        {"1": Radioterapi,
     *                       "2": Kemoterapi,
     *                       "3": Rehabilitasi Medik,
     *                       "4": Rehabilitasi Psikososial,
     *                       "5": Transfusi Darah,
     *                       "6": Pelayanan Gigi,
     *                       "7": Laboratorium,
     *                       "8": USG,
     *                       "9": Farmasi,
     *                       "10": Lain-Lain,
     *                       "11": MRI,
     *                       "12": HEMODIALISA} ==> diisi "" jika tujuanKunj = "0",
     * "assesmentPel":       {"1": Poli spesialis tidak tersedia pada hari sebelumnya,
     *                       "2": Jam Poli telah berakhir pada hari sebelumnya,
     *                       "3": Dokter Spesialis yang dimaksud tidak praktek pada hari sebelumnya,
     *                       "4": Atas Instruksi RS} ==> diisi jika tujuanKunj = "2" atau "0" (politujuan beda dengan poli rujukan dan hari beda),
     *                       "5": Tujuan Kontrol,
     */
    public function getSepData($purposeOfVisit)
    {
        if ($this->payType == env('DEFAULT_BPJS_OFFLINE_PAY_TYPE')) {
            return [
                'purposeOfVisit' => [
                    'code' => 0,
                    'title' => 'Normal',
                ],
                'flagProcedure' => [
                    'code' => '',
                    'title' => '-'
                ],
                'support' => [
                    'code' => '',
                    'title' => '-'
                ],
                'serviceAssessment' => [
                    'code' => '',
                    'title' => '-'
                ],
                'note' => 'FKTP Non Jarkomdat'
            ];
        }

        $result = [
            'RujukPertama' => [
                'purposeOfVisit' => [
                    'code' => 0,
                    'title' => 'Normal',
                ],
                'flagProcedure' => [
                    'code' => '',
                    'title' => '-'
                ],
                'support' => [
                    'code' => '',
                    'title' => '-'
                ],
                'serviceAssessment' => [
                    'code' => '',
                    'title' => '-'
                ],
                'note' => 'Rujukan Pertama'
            ],
            'Kontrol' => [
                'purposeOfVisit' => [
                    'code' => 2,
                    'title' => 'Konsul Dokter',
                ],
                'flagProcedure' => [
                    'code' => '',
                    'title' => '-'
                ],
                'support' => [
                    'code' => '',
                    'title' => '-'
                ],
                'serviceAssessment' => [
                    'code' => '5',
                    'title' => 'Tujuan Kontrol'
                ],
                'note' => 'Kontrol'
            ],
            'KontrolPostRanap' => [
                'purposeOfVisit' => [
                    'code' => 0,
                    'title' => 'Normal',
                ],
                'flagProcedure' => [
                    'code' => '',
                    'title' => '-'
                ],
                'support' => [
                    'code' => '',
                    'title' => '-'
                ],
                'serviceAssessment' => [
                    'code' => '',
                    'title' => '-'
                ],
                'note' => 'Kontrol Post Ranap'
            ],
            'RujukInternal' => [
                'purposeOfVisit' => [
                    'code' => 0,
                    'title' => 'Normal',
                ],
                'flagProcedure' => [
                    'code' => '',
                    'title' => '-'
                ],
                'support' => [
                    'code' => '',
                    'title' => '-'
                ],
                'serviceAssessment' => [
                    'code' => 4,
                    'title' => 'Atas Instruksi RS'
                ],
                'note' => 'Rujukan Internal'
            ],
        ];

        return $result[$purposeOfVisit];
    }

    public function process()
    {
        if (empty($this->checkAvailableSEP())) {
            if ($this->status == 1) {
                $this->exeOnsite();
            } else {
                $this->exeJkn();
            }
        }
    }

    /**
     * Gunakan ulang SEP yang sudah terbit hari ini berdasarkan nomor rujukan.
     * Return [] jika tidak ada SEP yang bisa dipakai ulang (lanjut terbit SEP baru).
     */
    public function checkAvailableSEP(): array
    {
        if (empty($this->refNumber)) {
            return [];
        }

        $db = DB::connection('simrs');

        try {
            $vclaim = new BpjsService($this->participantNumber);
            $lastSep = $vclaim->getLastSEPByRujukan($this->refNumber);
            $noSep = data_get($lastSep, 'data.response.noSep');

            if (
                ($lastSep['success'] ?? true) === false
                || !$noSep
                || data_get($lastSep, 'data.response.tglSep') != now()->format('Y-m-d')
            ) {
                return [];
            }

            $sepDetail = $vclaim->getSEP($noSep);
            $sepData = data_get($sepDetail, 'data.response');

            if (($sepDetail['success'] ?? true) === false || !\is_array($sepData)) {
                ActivityLogService::error('bpjs', 'insert_sep', "SEP {$noSep} sudah terbit hari ini, tetapi detail SEP gagal diambil", [
                    'no_sep' => $noSep,
                    'no_rkm_medis' => $this->mrNumber,
                    'response_msg' => data_get($sepDetail, 'data.metaData.message'),
                ]);
                return [];
            }

            $db->beginTransaction();

            $register = null;
            if ($this->status == 1) {
                $register = $this->registerOnsite($this->buildReferralData());
                if (!$register) {
                    $db->rollBack();
                    return ['error' => true];
                }
                $noRawat = $register['no_rawat'];
            } else {
                $noRawat = $this->findJknCareNumber();
                if (!$noRawat) {
                    $db->rollBack();
                    $this->showError('Booking JKN Tidak Ditemukan', 'Data booking Mobile JKN hari ini tidak ditemukan.');
                    return ['error' => true];
                }
            }

            $sep = $this->storeSep($sepData, $noRawat, reuse: true);
            $this->addDiagnose($noRawat);

            $db->commit();

            ActivityLogService::success('bpjs', 'insert_sep', "SEP ditemukan & digunakan ulang: {$sepData['noSep']}", [
                'no_sep' => $sepData['noSep'],
                'no_rawat' => $noRawat,
                'no_rkm_medis' => $this->mrNumber,
                'purpose_of_visit' => $this->purposeOfVisit->name ?? null,
                'source' => 'checkAvailableSEP',
            ]);

            $this->dispatch('elegtabilityData', array_filter([
                'status' => true,
                'registration' => $register,
                'sep' => $sep,
            ], fn($value) => $value !== null));

            return ['handled' => true];
        } catch (\Exception $e) {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            ActivityLogService::error('bpjs', 'insert_sep', 'Exception pada checkAvailableSEP: ' . $e->getMessage(), [
                'no_rkm_medis' => $this->mrNumber,
                'error' => $e->getMessage(),
            ]);
            $this->showError('Error', $e->getMessage());
            return ['error' => true];
        }
    }

    public function exeOnsite()
    {
        $db = DB::connection('simrs');
        $db->beginTransaction();

        // Kode booking yang sudah masuk antrean BPJS, dibatalkan jika transaksi lokal di-rollback
        $queuedBookingCode = null;

        try {
            $referralData = $this->buildReferralData();

            $register = $this->registerOnsite($referralData);
            if (!$register) {
                $db->rollBack();
                return;
            }

            if ($this->payType != env('DEFAULT_BPJS_OFFLINE_PAY_TYPE')) {
                $register = $this->addAntrol($register, $referralData);
                if (!$register) {
                    $db->rollBack();
                    return;
                }
                $queuedBookingCode = $register['no_rawat'];
            }

            $sepData = $this->validateSepResponse(
                $this->insertSep($referralData),
                'exeOnsite'
            );

            if (!$sepData) {
                $db->rollBack();
                $this->cancelAntrol($queuedBookingCode, 'Gagal penerbitan SEP di APM');
                return;
            }

            $sep = $this->storeSep($sepData, $register['no_rawat']);
            $this->addDiagnose($register['no_rawat']);

            $db->commit();

            $this->logSepIssued($sepData, $register['no_rawat'], 'exeOnsite');

            $this->dispatch('elegtabilityData', [
                'status' => true,
                'registration' => $register,
                'sep' => $sep
            ]);
        } catch (\Exception $e) {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            $this->cancelAntrol($queuedBookingCode, 'Gagal proses pendaftaran di APM');
            ActivityLogService::error('bpjs', 'insert_sep', 'Exception pada exeOnsite: ' . $e->getMessage(), [
                'no_rkm_medis' => $this->mrNumber,
                'error' => $e->getMessage(),
            ]);
            $this->showError('Error', $e->getMessage());
        }
    }

    public function exeJkn()
    {
        $db = DB::connection('simrs');
        $db->beginTransaction();

        try {
            // Pastikan booking JKN ada sebelum SEP diterbitkan di BPJS
            $noRawat = $this->findJknCareNumber();
            if (!$noRawat) {
                $db->rollBack();
                ActivityLogService::error('bpjs', 'insert_sep', 'Booking Mobile JKN hari ini tidak ditemukan', [
                    'no_rkm_medis' => $this->mrNumber,
                    'no_kartu' => $this->participantNumber,
                ]);
                $this->showError('Booking JKN Tidak Ditemukan', 'Data booking Mobile JKN hari ini tidak ditemukan.');
                return;
            }

            $sepData = $this->validateSepResponse(
                $this->insertSep($this->buildReferralData()),
                'exeJkn'
            );

            if (!$sepData) {
                $db->rollBack();
                return;
            }

            $sep = $this->storeSep($sepData, $noRawat);
            $this->addDiagnose($noRawat);

            $db->commit();

            $this->logSepIssued($sepData, $noRawat, 'exeJkn');

            $this->dispatch('elegtabilityData', [
                'status' => true,
                'sep' => $sep
            ]);
        } catch (\Exception $e) {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            ActivityLogService::error('bpjs', 'insert_sep', 'Exception pada exeJkn: ' . $e->getMessage(), [
                'no_rkm_medis' => $this->mrNumber,
                'error' => $e->getMessage(),
            ]);
            $this->showError('Error', $e->getMessage());
        }
    }

    /**
     * Tambah antrean poli ke BPJS Antrol.
     * Jika duplikat (208) dan kode booking milik antrean lain, daftar ulang dengan no_rawat baru (maks. 3 percobaan).
     * Return register yang berhasil masuk antrean, atau null jika gagal (alert sudah ditampilkan).
     */
    private function addAntrol(mixed $register, array $referralData): mixed
    {
        $maxAttempts = 3;
        $antrol = new BpjsService($this->participantNumber, 'antrol');
        $doctor = ['doctorId' => $this->doctorId, 'doctorName' => $this->doctorName];
        $polyclinic = ['polyclinicId' => $this->polyclinicId, 'polyclinicName' => $this->polyclinicName];
        $message = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = $antrol->addQueue(
                patient: $this->patient,
                participantData: $this->participantData,
                register: $register,
                doctor: $doctor,
                polyclinic: $polyclinic,
                schedule: $this->schedule,
                referralData: $referralData,
                purposeOfVisit: $this->purposeOfVisit
            );

            $code = $this->antrolResponseCode($response);
            $message = data_get($response, 'data.metadata.message');

            ActivityLogService::log(
                type: 'bpjs',
                event: 'antrol_poli',
                status: $code === 200 ? 'success' : 'error',
                message: "addQueue [attempt-{$attempt}] — kode: " . ($code ?? '?'),
                context: [
                    'no_rawat' => $register['no_rawat'],
                    'no_rkm_medis' => $this->mrNumber,
                    'response_code' => $code,
                    'response_msg' => $message,
                ]
            );

            if ($code === 200) {
                $this->logAntrolAdded($register, $code);
                return $register;
            }

            if ($code !== 208) {
                break;
            }

            $bookingCodeIsCorrect = $antrol->checkQueue(
                registerNumber: $register['no_rawat'],
                referralData: $referralData,
                polyclinicId: $this->polyclinicId,
                doctorId: $this->doctorId,
                purposeOfVisit: $this->purposeOfVisit,
                schedule: $this->schedule,
                isJkn: true
            );

            ActivityLogService::log(
                type: 'bpjs',
                event: 'antrol_poli',
                status: $bookingCodeIsCorrect ? 'success' : 'error',
                message: 'checkQueue (duplikat 208) — booking ' . ($bookingCodeIsCorrect ? 'valid' : 'konflik'),
                context: [
                    'no_rawat' => $register['no_rawat'],
                    'no_rkm_medis' => $this->mrNumber,
                    'is_correct' => $bookingCodeIsCorrect,
                ]
            );

            if ($bookingCodeIsCorrect) {
                $this->logAntrolAdded($register, $code);
                return $register;
            }

            if ($attempt === $maxAttempts) {
                break;
            }

            // no_rawat sudah dipakai antrean lain — daftar ulang dengan no_rawat baru
            $newCareNumber = $this->nextCareNumber($register['no_rawat']);
            Register::where('no_rawat', $register['no_rawat'])->delete();

            $register = $this->registerOnsite($referralData, $newCareNumber);
            if (!$register) {
                return null;
            }
        }

        $errorMessage = $message ?? 'Gagal menambahkan antrean';
        ActivityLogService::error('bpjs', 'antrol_poli', "Gagal menambahkan antrean poli: {$errorMessage}", [
            'no_rawat' => $register['no_rawat'],
            'no_rkm_medis' => $this->mrNumber,
            'response_code' => $code ?? null,
        ]);
        $this->showError('Gagal Menambahkan Antrean', $errorMessage);

        return null;
    }

    /**
     * Batalkan antrean BPJS yang sudah terlanjur ditambahkan ketika transaksi lokal di-rollback.
     */
    private function cancelAntrol(?string $bookingCode, string $reason): void
    {
        if (!$bookingCode) {
            return;
        }

        try {
            $response = (new BpjsService($this->participantNumber, 'antrol'))->cancelQueue($bookingCode, $reason);
            $code = $this->antrolResponseCode($response);

            ActivityLogService::log(
                type: 'bpjs',
                event: 'antrol_poli',
                status: $code === 200 ? 'success' : 'error',
                message: 'batalAntrean — kode: ' . ($code ?? '?'),
                context: [
                    'no_rawat' => $bookingCode,
                    'no_rkm_medis' => $this->mrNumber,
                    'reason' => $reason,
                    'response_code' => $code,
                    'response_msg' => data_get($response, 'data.metadata.message'),
                ]
            );
        } catch (\Throwable $e) {
            ActivityLogService::error('bpjs', 'antrol_poli', 'Exception pada batalAntrean: ' . $e->getMessage(), [
                'no_rawat' => $bookingCode,
                'no_rkm_medis' => $this->mrNumber,
            ]);
        }
    }

    private function logAntrolAdded(mixed $register, ?int $code): void
    {
        ActivityLogService::success('bpjs', 'antrol_poli', 'Antrean poli berhasil ditambahkan ke BPJS Antrol', [
            'no_rawat' => $register['no_rawat'],
            'no_rkm_medis' => $this->mrNumber,
            'kd_poli' => $this->polyclinicId,
            'kd_dokter' => $this->doctorId,
            'response_code' => $code,
        ]);
    }

    /**
     * Ambil kode metadata respons Antrol secara null-safe (null jika respons tidak valid/timeout).
     */
    private function antrolResponseCode(?array $response): ?int
    {
        $code = data_get($response, 'data.metadata.code');

        return is_numeric($code) ? (int) $code : null;
    }

    /**
     * No. rawat berikutnya untuk retry antrean: nilai terbesar antara MAX+1 di SIMRS dan no. rawat lama + 1.
     */
    private function nextCareNumber(string $currentCareNumber): string
    {
        $latestSequence = (int) substr((new RegisterService())->getCareNumber(), 9);
        $sequence = max($latestSequence, (int) substr($currentCareNumber, 9) + 1);

        return 'D' . now()->format('Ymd') . \sprintf('%06d', $sequence);
    }

    private function registerOnsite(array $referralData, ?string $careNumber = null): mixed
    {
        return (new RegisterService())->insert(
            $this->patient,
            $referralData,
            [
                'polyclinicId' => $this->schedule['polyclinic']['kd_poli'],
                'polyclinicName' => $this->schedule['polyclinic']['nm_poli'],
            ],
            [
                'doctorId' => $this->schedule['doctor']['kd_dokter'],
                'doctorName' => $this->schedule['doctor']['nm_dokter'],
            ],
            $this->payType,
            false,
            $careNumber
        );
    }

    private function findJknCareNumber(): ?string
    {
        return JknRef::where('nomorkartu', $this->participantNumber)
            ->where('tanggalperiksa', now()->setTimezone('Asia/Jakarta')->format('Y-m-d'))
            ->where('status', '<>', 'Batal')
            ->value('no_rawat');
    }

    private function buildReferralData(): array
    {
        return [
            'refOrigin' => $this->refOrigin,
            'refOriginId' => $this->refOriginId,
            'refOriginVisit' => $this->refOriginVisit,
            'refNumber' => $this->refNumber,
            'refDate' => $this->refDate,
            'controlNumber' => $this->controlNumber,
            'diagnose' => $this->diagnose,
            'diagnoseId' => $this->diagnoseId,
            'serviceType' => $this->serviceType,
            'classRights' => $this->classRights,
            'note' => $this->note,
            'serviceAssessment' => $this->serviceAssessment,
            'procedureFlag' => $this->procedureFlag,
            'support' => $this->support,
            'executive' => $this->executive,
            'cob' => $this->cob,
            'cataract' => $this->cataract,
        ];
    }

    private function insertSep(array $referralData): array
    {
        return (new BpjsService($this->participantNumber))->insertSEP(
            $this->patient,
            $this->participantData,
            [
                'doctorId' => $this->doctorId,
                'doctorName' => $this->doctorName,
            ],
            [
                'polyclinicId' => $this->polyclinicId,
                'polyclinicName' => $this->polyclinicName,
            ],
            $referralData,
            $this->purposeOfVisit
        );
    }

    /**
     * Validasi respons insert SEP. Return data SEP, atau null jika gagal (log & alert sudah dibuat).
     */
    private function validateSepResponse(array $sep, string $source): ?array
    {
        if (isset($sep['success']) && $sep['success'] === false) {
            $errorMessage = $sep['data']['metaData']['message'] ?? 'Gagal insert SEP';
            ActivityLogService::error('bpjs', 'insert_sep', "Gagal insert SEP ke BPJS: {$errorMessage}", [
                'no_rkm_medis' => $this->mrNumber,
                'purpose_of_visit' => $this->purposeOfVisit->name ?? null,
                'error' => $errorMessage,
                'source' => $source,
            ]);
            $this->showError('Gagal Insert SEP', $errorMessage);
            return null;
        }

        if (!isset($sep['data']['response'])) {
            ActivityLogService::error('bpjs', 'insert_sep', 'Response SEP tidak memiliki data valid', [
                'no_rkm_medis' => $this->mrNumber,
                'source' => $source,
            ]);
            $this->showError('Data SEP Tidak Valid', 'Response SEP tidak memiliki data yang valid');
            return null;
        }

        return collect($sep['data']['response'])->toArray();
    }

    /**
     * Simpan SEP ke SIMRS (bridging_sep / bridging_sep_internal sesuai tujuan kunjungan).
     */
    private function storeSep(array $sepData, string $noRawat, bool $reuse = false): mixed
    {
        $model = $this->purposeOfVisit->name === PurposeOfVisit::KonsulInternal->name
            ? SepInternal::class
            : Sep::class;

        $fields = [...$this->buildSepFields($sepData), 'no_rawat' => $noRawat];

        return $reuse
            ? $model::firstOrCreate(['no_sep' => $sepData['noSep']], $fields)
            : $model::create(['no_sep' => $sepData['noSep'], ...$fields]);
    }

    private function buildSepFields(array $sepData): array
    {
        $gender = data_get($sepData, 'peserta.kelamin');

        return [
            'tglsep' => $sepData['tglSep'],
            'tglrujukan' => $this->refDate,
            'no_rujukan' => $sepData['noRujukan'] ?? $this->refNumber,
            'kdppkrujukan' => $this->refOriginId,
            'nmppkrujukan' => $this->refOrigin,
            'kdppkpelayanan' => SettingHelper::get('hospitalBpjsCode'),
            'nmppkpelayanan' => SettingHelper::get('hospitalName'),
            'jnspelayanan' => $this->serviceType,
            'catatan' => $sepData['catatan'] ?? '',
            'diagawal' => $this->diagnoseId,
            'nmdiagnosaawal' => $this->diagnose,
            'kdpolitujuan' => $this->polyclinicId,
            'nmpolitujuan' => $this->polyclinicName,
            'klsrawat' => $this->classRights,
            'klsnaik' => '',
            'pembiayaan' => '',
            'pjnaikkelas' => '',
            'lakalantas' => '0',
            'user' => 'APM',
            'nomr' => data_get($sepData, 'peserta.noMr', $this->mrNumber),
            'nama_pasien' => data_get($sepData, 'peserta.nama', $this->patientName),
            'tanggal_lahir' => data_get($sepData, 'peserta.tglLahir', $this->birthDate),
            'peserta' => data_get($sepData, 'peserta.jnsPeserta', ''),
            'jkel' => \in_array($gender, ['L', 'P'], true) ? $gender : ($gender === 'Perempuan' ? 'P' : 'L'),
            'no_kartu' => data_get($sepData, 'peserta.noKartu', $this->participantNumber),
            'tglpulang' => null,
            'asal_rujukan' => $this->refOriginVisit == 2 ? '2. Faskes 2(RS)' : '1. Faskes 1',
            'eksekutif' => $this->executive ? '1.Ya' : '0. Tidak',
            'cob' => $this->cob ? '1.Ya' : '0. Tidak',
            'notelep' => $this->participantData['peserta']['mr']['noTelepon'] ?? $this->patient['no_tlp'],
            'katarak' => $this->cataract ? '1.Ya' : '0. Tidak',
            'tglkkl' => null,
            'keterangankkl' => '',
            'suplesi' => '0. Tidak',
            'no_sep_suplesi' => '',
            'kdprop' => '',
            'nmprop' => '',
            'kdkab' => '',
            'nmkab' => '',
            'kdkec' => '',
            'nmkec' => '',
            'noskdp' => $this->controlNumber,
            'kddpjp' => $this->doctorId,
            'nmdpdjp' => $this->doctorName,
            'tujuankunjungan' => $this->sepCode($sepData, 'tujuanKunj', $this->purposeOfVisit->name === PurposeOfVisit::Kontrol->name ? '2' : '0'),
            'flagprosedur' => $this->sepCode($sepData, 'flagProcedure', $this->procedureFlag),
            'penunjang' => $this->sepCode($sepData, 'kdPenunjang', $this->support),
            'asesmenpelayanan' => $this->sepCode($sepData, 'assestmenPel', $this->serviceAssessment),
            'kddpjplayanan' => $this->doctorId,
            'nmdpjplayanan' => $this->doctorName,
            'backdate' => false,
            'antrean' => true,
        ];
    }

    /**
     * Ambil kode dari field SEP yang bisa berupa nilai langsung atau objek {kode, nama} (respons detail SEP).
     */
    private function sepCode(array $sepData, string $key, mixed $default): mixed
    {
        $value = $sepData[$key] ?? $default;

        return \is_array($value) ? ($value['kode'] ?? $default) : $value;
    }

    private function logSepIssued(array $sepData, string $noRawat, string $source): void
    {
        ActivityLogService::success('bpjs', 'insert_sep', "SEP berhasil diterbitkan: {$sepData['noSep']}", [
            'no_sep' => $sepData['noSep'],
            'no_rawat' => $noRawat,
            'no_rkm_medis' => $this->mrNumber,
            'tgl_sep' => $sepData['tglSep'],
            'diagnose' => $this->diagnoseId,
            'purpose_of_visit' => $this->purposeOfVisit->name,
            'source' => $source,
        ]);
    }

    private function showError(string $title, string $message): void
    {
        LivewireAlert::error()
            ->title($title)
            ->text($message)
            ->timer(0)
            ->show();
    }

    private function addDiagnose(string $noRawat)
    {
        $isOldDiagnose = PatientDiagnose::query()
            ->join('reg_periksa', 'diagnosa_pasien.no_rawat', '=', 'reg_periksa.no_rawat')
            ->where('reg_periksa.no_rkm_medis', $this->mrNumber)
            ->where('diagnosa_pasien.kd_penyakit', $this->diagnoseId)
            ->exists();

        PatientDiagnose::updateOrCreate(
            [
                'no_rawat' => $noRawat,
                'kd_penyakit' => $this->diagnoseId,
                'status' => 'Ralan',
            ],
            [
                'prioritas' => 1,
                'status_penyakit' => $isOldDiagnose ? 'Lama' : 'Baru',
            ]
        );
    }
}
