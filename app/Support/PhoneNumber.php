<?php

namespace App\Support;

final class PhoneNumber
{
    public const VN_REGEX = '/^(0|\+84)[1-9][0-9]{8,9}$/';

    public static function clean(mixed $raw): mixed
    {
        if (! is_string($raw) || mb_strlen($raw) > 32) {
            return $raw;
        }

        return preg_replace('/[\s.\-()]+/', '', trim($raw));
    }

    public static function normalizeLocal(string $cleaned): string
    {
        if (str_starts_with($cleaned, '+84')) {
            return '0' . substr($cleaned, 3);
        }

        return $cleaned;
    }

    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', 'string', 'max:32', 'regex:' . self::VN_REGEX];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field): array
    {
        return [
            "{$field}.required" => 'Vui lòng nhập số điện thoại.',
            "{$field}.string" => 'Số điện thoại không hợp lệ.',
            "{$field}.max" => 'Số điện thoại không được vượt quá 32 ký tự.',
            "{$field}.regex" => 'Số điện thoại không đúng định dạng Việt Nam (VD: 0901234567 hoặc +84901234567).',
        ];
    }
}
