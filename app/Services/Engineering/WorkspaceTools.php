<?php
declare(strict_types=1);

namespace Myar\Services\Engineering;

use InvalidArgumentException;

final class WorkspaceTools
{
    public static function execute(array $call): array
    {
        if (($call['tool'] ?? null) !== 'ohm_law' || !is_array($call['arguments'] ?? null)) {
            throw new InvalidArgumentException('ابزار درخواستی در میزکار در دسترس نیست.');
        }

        $args = $call['arguments'];
        $units = ['voltage' => 'V', 'current' => 'A', 'resistance' => 'Ω'];
        if (count($args) !== 2 || array_diff_key($args, $units)) {
            throw new InvalidArgumentException('برای قانون اهم دقیقاً دو کمیت را وارد کنید.');
        }
        foreach ($args as $value) {
            if ((!is_float($value) && !is_int($value)) || !is_finite((float) $value) || abs($value) > 1e15) {
                throw new InvalidArgumentException('کمیت باید یک عدد متناهی در محدوده مجاز باشد.');
            }
        }
        if (isset($args['resistance']) && $args['resistance'] <= 0) {
            throw new InvalidArgumentException('مقاومت باید بزرگ‌تر از صفر باشد.');
        }
        $quantity = array_key_first(array_diff_key($units, $args));
        if ($quantity === 'resistance' && (float) $args['current'] === 0.0) {
            throw new InvalidArgumentException('مقاومت با جریان صفر قابل محاسبه نیست.');
        }
        $value = match ($quantity) {
            'voltage' => $args['current'] * $args['resistance'],
            'current' => $args['voltage'] / $args['resistance'],
            'resistance' => $args['voltage'] / $args['current'],
        };
        if (!is_finite($value) || ($quantity === 'resistance' && $value <= 0)) {
            throw new InvalidArgumentException('ورودی‌ها برای یک مقاومت مثبت معتبر نیستند.');
        }
        return ['tool' => 'ohm_law', 'quantity' => $quantity, 'value' => $value, 'unit' => $units[$quantity]];
    }
}
