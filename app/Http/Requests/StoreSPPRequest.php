<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use App\Services\GoogleSheetsService;

class StoreSPPRequest extends FormRequest
{
    public const REQUIRED_TEXT_FIELDS = [
        'nama_supplier' => 'Nama supplier / PT / CV wajib diisi.',
        'nomor_kontrak' => 'Nomor kontrak wajib diisi.',
        'jenis_alat'    => 'Jenis alat / barang wajib diisi.',
        'unit'          => 'Jumlah unit wajib diisi.',
        'uraian'        => 'Uraian pembayaran wajib diisi.',
    ];

    public const REQUIRED_CURRENCY_FIELDS = [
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

    public const CURRENCY_PATTERN = '/^(rp\.?)?\s*\d[\d.\s]*(,\d{1,2})?$/i';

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
            'tgl_mulai'        => 'nullable|string',
            'tgl_selesai'      => 'nullable|string',
            'nomor_adendum'    => 'nullable|string',
            'tgl_adendum'      => 'nullable|string',
            'jenis_alat'       => $coreRule,
            'unit'             => [...explode('|', $coreRule), 'regex:/^\d+$/'],
            'uraian'           => $coreRule,
            'nilai_kontrak'    => $coreRule,
            'nilai_tagihan'    => $coreRule,
            'sisa_kontrak'     => 'nullable|string',
            'ppn'              => 'nullable|string',
            'pph'              => 'nullable|string',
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
     * Validasi tambahan untuk memastikan nominal kontrak & tagihan bernilai > Rp 0.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $sheets = app(GoogleSheetsService::class);
            $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');

            foreach (self::CURRENCY_FIELDS as $field => $label) {
                $raw = trim((string) $this->input($field, ''));
                if ($raw !== '' && !preg_match(self::CURRENCY_PATTERN, $raw)) {
                    $validator->errors()->add($field, "{$label} harus berupa angka, mis. Rp 1.500.000.");
                }
            }

            foreach (self::REQUIRED_CURRENCY_FIELDS as $field => $label) {
                if ($isUpdate && !$this->has($field)) {
                    continue;
                }

                $raw = trim((string) $this->input($field, ''));
                if ($raw !== '' && !$validator->errors()->has($field) && $sheets->parseCurrency($raw) <= 0) {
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
            'no_spp.required_without_all' => 'Isi NO SPP, atau No BAP / BAST / BAPP bila NO SPP belum ada.',
        ];
        foreach (self::REQUIRED_TEXT_FIELDS as $field => $msg) {
            $messages["{$field}.required"] = $msg;
        }
        foreach (self::REQUIRED_CURRENCY_FIELDS as $field => $label) {
            $messages["{$field}.required"] = "{$label} wajib diisi.";
        }
        return $messages;
    }
}
