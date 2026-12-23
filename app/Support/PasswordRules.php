<?php

namespace App\Support;

/**
 * Aturan password akun: minimal 8 karakter, berisi huruf dan angka.
 * Dipakai di Kelola Pengguna (admin) dan Ganti Password (pengguna sendiri).
 */
class PasswordRules
{
    public const MIN = 8;

    /** @return array<int, string> */
    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'min:'.self::MIN, 'max:72', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'];
    }

    /** @return array<string, string> */
    public static function messages(string $field = 'password', string $label = 'Password'): array
    {
        return [
            "{$field}.required" => "{$label} wajib diisi.",
            "{$field}.min" => "{$label} minimal ".self::MIN.' karakter.',
            "{$field}.max" => "{$label} maksimal 72 karakter.",
            "{$field}.regex" => "{$label} harus berisi huruf dan angka.",
        ];
    }
}
