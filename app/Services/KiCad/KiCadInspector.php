<?php
declare(strict_types=1);

namespace Myar\Services\KiCad;

use Myar\Helpers\UploadGuard;
use Myar\Services\Engineering\EngineeringWorkerClient;

/**
 * Structure-only KiCad project inspection. NO fake ERC/DRC.
 * Heavy jobs go through EngineeringWorkerClient when configured.
 */
final class KiCadInspector
{
    /**
     * @param list<array{name:string, size?:int, dir?:bool}> $entries from client JSZip listing
     */
    public static function analyzeStructure(array $entries): array
    {
        $guard = UploadGuard::validateZipEntries($entries);
        if (!$guard['ok']) {
            return $guard;
        }

        $files = [];
        $dirs = [];
        foreach ($entries as $e) {
            $name = str_replace('\\', '/', (string) ($e['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (!empty($e['dir']) || str_ends_with($name, '/')) {
                $dirs[] = rtrim($name, '/');
                continue;
            }
            $files[] = [
                'path' => $name,
                'size' => (int) ($e['size'] ?? 0),
                'ext' => strtolower(pathinfo($name, PATHINFO_EXTENSION)),
                'base' => basename($name),
            ];
        }

        $find = static function (string $ext) use ($files): array {
            return array_values(array_filter($files, static fn($f) => $f['ext'] === $ext));
        };

        $pro = $find('kicad_pro');
        $sch = array_values(array_filter($files, static fn($f) => in_array($f['ext'], ['kicad_sch', 'sch'], true)));
        $pcb = $find('kicad_pcb');
        $lib = array_values(array_filter($files, static fn($f) => in_array($f['ext'], ['kicad_sym', 'kicad_mod', 'pretty'], true)));
        $gerberish = array_values(array_filter($files, static fn($f) => preg_match('/\.(gbr|drl|gbl|gtl|gbs|gts|gbo|gto)$/i', $f['path'])));


        $missing = [];
        if (!$pro) {
            $missing[] = 'فایل پروژه (.kicad_pro) یافت نشد.';
        }
        if (!$sch) {
            $missing[] = 'شماتیک (.kicad_sch) یافت نشد.';
        }
        if (!$pcb) {
            $missing[] = 'PCB (.kicad_pcb) یافت نشد.';
        }

        $projectName = $pro[0]['base'] ?? ($sch[0]['base'] ?? ($pcb[0]['base'] ?? 'unknown'));

        return [
            'ok' => true,
            'project_name' => $projectName,
            'counts' => [
                'files' => count($files),
                'dirs' => count($dirs),
                'schematics' => count($sch),
                'pcbs' => count($pcb),
                'project_files' => count($pro),
                'libs' => count($lib),
                'gerbers' => count($gerberish),
            ],
            'has' => [
                'kicad_pro' => count($pro) > 0,
                'kicad_sch' => count($sch) > 0,
                'kicad_pcb' => count($pcb) > 0,
            ],
            'files' => $files,
            'missing' => $missing,
            'warnings' => $missing,
            'erc_drc' => [
                'available' => EngineeringWorkerClient::isEnabled(),
                'message' => EngineeringWorkerClient::isEnabled()
                    ? 'ERC/DRC از طریق Engineering Worker قابل درخواست است.'
                    : 'ERC/DRC روی این استقرار غیرفعال است (ENGINEERING_WORKER_URL تنظیم نشده). نتیجه جعلی نمایش داده نمی‌شود.',
            ],
            'worker' => EngineeringWorkerClient::status(),
        ];
    }

    public static function requestErcDrc(array $payload): array
    {
        return EngineeringWorkerClient::request('kicad_erc_drc', $payload);
    }
}
