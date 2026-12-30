<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use App\Services\GoogleSheetsService;
use App\Models\PilihanSpp;
use App\Support\Rupiah;

class StoreSPPRequest extends FormRequest
{
    /** Wajib sejak input awal. Kolom yang boleh menyusul ada di SppRules::KOLOM_MENYUSUL. */
    public const REQUIRED_TEXT_FIELDS = [
        'nama_supplier' => 'Nama supplier / PT / CV wajib diisi.',
        'nomor_kontrak' => 'Nomor kontrak wajib diisi.',
    ];

    /** Boleh kosong, tapi kalau diisi harus lebih dari Rp 0. */
    public const POSITIVE_CURRENCY_FIELDS = [
        'nilai_kontrak' => 'Nilai kontrak',
        'nilai_tagihan' => 'Nilai tagihan / SPM',
    ];

    /** Kolom uang: kosong boleh, tapi kalau diisi harus berupa angka (mis. "Rp 1.234.567" atau "1.234.567,50"). */
    public const CURRENCY_FIELDS = [
        'nilai_kontrak' => 'Nilai kontrak',
        'nilai_tagihan' => 'Nilai tagihan',
        'ppn'           => 'PPN',
        'pph'           => 'PPH',
        'denda'         => 'Denda',
        'nilai_sp2d'    => 'Nilai SP2D',
    ];

    public const CURRENCY_PATTERN = Rupiah::INPUT;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * NO SPP diseragamkan: huruf besar, tanpa spasi di awal/akhir.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('no_spp') && is_string($this->input('no_spp'))) {
            $this->merge(['no_spp' => mb_strtoupper(trim($this->input('no_spp')), 'UTF-8')]);
        }
        if (is_string($this->input('jenis_spp'))) {
            $this->merge(['jenis_spp' => PilihanSpp::jenisSpp($this->input('jenis_spp'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $coreRule = $isUpdate ? 'sometimes|required|string' : 'required|string';

        return [
            'year'             => 'nullable|string',
            // Pengenal berkas: NO SPP, atau No BAP/BAST/BAPP bila NO SPP belum terbit
            'no_spp'           => $isUpdate ? 'sometimes|nullable|string' : 'nullable|string|required_without_all:no_bap,no_bast,no_bapp',
            'nama_supplier'    => $coreRule,
            'nomor_kontrak'    => $coreRule,
            'jenis_kontrak'    => 'nullable|string|max:255',
            'tgl_mulai'        => 'nullable|string',
            'tgl_selesai'      => 'nullable|string',
            'nomor_adendum'    => 'nullable|string',
            'tgl_adendum'      => 'nullable|string',
            'jenis_alat'       => 'nullable|string',
            'unit'             => ['nullable', 'string', 'regex:/^\d+$/'],
            'uraian'           => 'nullable|string',
            'nilai_kontrak'    => 'nullable|string',
            'nilai_tagihan'    => 'nullable|string',
            'ppn'              => 'nullable|string',
            'pph'              => 'nullable|string',
            'pajak'            => 'sometimes|array:metode,ppn,pph',
            'pajak.metode'     => 'sometimes|in:termasuk',
            'sp2d_otomatis'    => 'sometimes|boolean',
            'pajak.ppn'        => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,4})?$/D', 'numeric', 'between:0,100'],
            'pajak.pph'        => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,4})?$/D', 'numeric', 'between:0,100'],
            'denda'            => 'nullable|string',
            'tgl_spp'          => 'nullable|string',
            'tgl_spm'          => 'nullable|string',
            'no_bap'           => 'nullable|string',
            'no_bast'          => 'nullable|string',
            'no_bapp'          => 'nullable|string',
            'jenis_spp'        => 'nullable|string',
            'sumber'           => 'nullable|string',
            'kode_mak'         => 'nullable|string',
            'tgl_masuk_berkas' => 'nullable|string',
            'cek_kelengkapan'  => 'nullable|string',
            'buat_spp'         => 'nullable|string',
            'ktu_ttd_ppk'      => 'nullable|string',
            'berkas_kembali'   => 'nullable|string',
            'otp_ppk'          => 'nullable|string',
            'ke_spm'           => 'nullable|string',
            'no_sp2d'          => 'nullable|string',
            'tgl_sp2d'         => 'nullable|string',
            'nilai_sp2d'       => 'nullable|string',
            'ket'              => 'nullable|string',
            'catatan'          => 'nullable|string|max:1000',
        ];
    }

    /**
     * Validasi tambahan: kolom uang harus angka, dan nominal kontrak & tagihan yang diisi harus > Rp 0.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $sheets = app(GoogleSheetsService::class);

            foreach (self::CURRENCY_FIELDS as $field => $label) {
                if ($validator->errors()->has($field)) {
                    continue;
                }
                $raw = trim((string) $this->input($field, ''));
                if ($raw !== '' && (!preg_match(self::CURRENCY_PATTERN, $raw) || Rupiah::parse($raw) === null)) {
                    $validator->errors()->add($field, "{$label} harus berupa angka, mis. Rp 1.500.000.");
                }
            }

            foreach (self::POSITIVE_CURRENCY_FIELDS as $field => $label) {
                if ($validator->errors()->has($field)) {
                    continue;
                }
                $raw = trim((string) $this->input($field, ''));
                if ($raw !== '' && $sheets->parseCurrency($raw) <= 0) {
                    $validator->errors()->add($field, "{$label} harus lebih besar dari Rp 0.");
                }
            }
        });
    }

    /**
     * Custom messages for validation errors.
     */
    public function messages(): array
    {
        $messages = [
            'unit.regex' => 'Jumlah unit harus berupa angka bulat, mis. 30.',
            'jenis_kontrak.max' => 'Jenis kontrak maksimal 255 karakter.',
            'pajak.metode.*' => 'Tagihan selalu termasuk pajak. Muat ulang formulir untuk menghitung kembali.',
            'pajak.ppn.*' => 'Tarif PPN harus antara 0 dan 100 persen dengan maksimal 4 angka desimal.',
            'pajak.pph.*' => 'Tarif PPh harus antara 0 dan 100 persen dengan maksimal 4 angka desimal.',
            'no_spp.required_without_all' => 'Isi NO SPP, atau No BAP / BAST / BAPP bila NO SPP belum ada.',
        ];
        foreach (self::REQUIRED_TEXT_FIELDS as $field => $msg) {
            $messages["{$field}.required"] = $msg;
        }
        return $messages;
    }
}
