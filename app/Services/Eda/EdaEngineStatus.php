<?php
declare(strict_types=1);

namespace Myar\Services\Eda;

use Myar\Services\Engineering\EngineeringWorkerClient;

/**
 * Aggregated EDA engine status for UI settings.
 */
final class EdaEngineStatus
{
    public static function snapshot(): array
    {
        $cli = EdaCliAdapter::status();
        $ngspicePath = MYAR_ROOT . '/engineer-ai/public/vendor/eda/ngspice/ngspice.wasm';
        $ngspiceJs = MYAR_ROOT . '/engineer-ai/public/vendor/eda/ngspice/ngspice.js';
        $ngspice = is_file($ngspicePath) || is_file($ngspiceJs);

        $mode = $cli['available'] ? 'cli-in-source' : 'browser-wasm';

        return [
            'ok' => true,
            'brand' => [
                'fa' => 'موتور EDA درون‌سورس مهندس‌یار (سازگار با KiCad)',
                'en' => 'MohandesYar In-Source EDA Engine (KiCad-compatible)',
                'honest' => 'GUI دسکتاپ KiCad نیست؛ فایل‌سازگار + Place/Route/Gerber/Spice در مرورگر؛ CLI اختیاری داخل سورس.',
            ],
            'mode' => $mode,
            'mode_label_fa' => $mode === 'cli-in-source' ? 'CLI داخل سورس' : 'مرورگر/WASM',
            'browser' => [
                'available' => true,
                'paths' => [
                    'eda' => '/assets/js/eda/',
                    'native' => '/assets/js/native/',
                    'vendor' => '/vendor/eda/',
                ],
                'features' => [
                    'kicad_sexpr_rw',
                    'place_route',
                    'erc_drc_expandable',
                    'gerber_excellon',
                    'spice_lite',
                    'pcb_3d_glb',
                ],
            ],
            'ngspice_wasm' => [
                'vendored' => $ngspice,
                'js' => is_file($ngspiceJs),
                'wasm' => is_file($ngspicePath),
                'fetch_script' => 'scripts/fetch-ngspice-wasm.ps1|.sh',
            ],
            'cli' => $cli,
            'worker' => EngineeringWorkerClient::status(),
            'cpanel_note' => 'روی cPanel اشتراکی پیش‌فرض مرورگر/WASM است — نیازی به VPS نیست. CLI فقط اگر باینری fetch شده و exec مجاز باشد.',
        ];
    }
}
