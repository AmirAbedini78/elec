<?php
declare(strict_types=1);

namespace Myar\Services\DesignPath;

use Myar\Database\Connection;
use Myar\Models\AuditLog;
use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Circuit\CircuitDesigner;
use Myar\Services\Engineering\EngineeringWorkerClient;
use PDO;

/**
 * Automated Design Path steps 1–8 scaffolding.
 * Real artifacts when possible; Worker-gated for schematic/PCB/ERC/DRC/STEP.
 */
final class DesignPathService
{
    public const STEPS = [
        1 => ['slug' => 'requirements', 'title' => 'تحلیل نیازمندی', 'worker' => false],
        2 => ['slug' => 'architecture', 'title' => 'معماری مدار', 'worker' => false],
        3 => ['slug' => 'parts', 'title' => 'انتخاب قطعات واقعی', 'worker' => false],
        4 => ['slug' => 'schematic', 'title' => 'خلاصه شماتیک / نت‌لیست بومی', 'worker' => false, 'native' => true, 'job' => 'kicad_schematic_gen'],
        5 => ['slug' => 'simulation', 'title' => 'شبیه‌سازی DC بومی', 'worker' => false, 'native' => true, 'job' => 'ngspice_sim'],
        6 => ['slug' => 'pcb', 'title' => 'PCB Auto Designer بومی (چیدمان + مسیر)', 'worker' => false, 'native' => true, 'job' => 'kicad_pcb_route'],
        7 => ['slug' => 'erc_drc', 'title' => 'ERC/DRC-Lite بومی', 'worker' => false, 'native' => true, 'job' => 'kicad_erc_drc'],
        8 => ['slug' => '3d', 'title' => 'مدل سه‌بعدی GLB بومی', 'worker' => false, 'native' => true, 'job' => 'kicad_step'],
    ];

    public static function stepsMeta(): array
    {
        $enabled = EngineeringWorkerClient::isEnabled();
        $out = [];
        foreach (self::STEPS as $n => $s) {
            $out[] = [
                'step' => $n,
                'slug' => $s['slug'],
                'title' => $s['title'],
                'requires_worker' => !empty($s['worker']),
                'available' => empty($s['worker']) || $enabled,
                'native' => !empty($s['native']) || empty($s['worker']),
                'job_type' => $s['job'] ?? null,
            ];
        }
        return $out;
    }

    public static function runLocalStep(int $userId, int $projectId, int $step, array $input, ?string $provider, bool $consent): array
    {
        if ($step < 1 || $step > 3) {
            return ['ok' => false, 'error' => 'گام‌های ۴–۸ در مرورگر با موتور بومی اجرا می‌شوند (یا Worker اختیاری).'];
        }
        if (!$consent) {
            return ['ok' => false, 'error' => 'رضایت AI لازم است.'];
        }

        if ($step === 1) {
            $messages = [
                ['role' => 'system', 'content' => 'Extract engineering requirements as JSON in Persian fields: goals, electrical, mechanical, interfaces, constraints, success_criteria. JSON only.'],
                ['role' => 'user', 'content' => mb_substr((string) ($input['text'] ?? ''), 0, 6000)],
            ];
            $res = AiOrchestrator::chat($userId, $messages, 'design_path_req', $provider, ['expect_json' => true, 'json_mode' => true]);
        } elseif ($step === 2) {
            $messages = [
                ['role' => 'system', 'content' => 'Produce architecture notes JSON: blocks, power_tree, clocks, buses, risks. Persian. JSON only. No fake schematic.'],
                ['role' => 'user', 'content' => json_encode($input, JSON_UNESCAPED_UNICODE)],
            ];
            $res = AiOrchestrator::chat($userId, $messages, 'design_path_arch', $provider, ['expect_json' => true, 'json_mode' => true]);
        } else {
            $res = CircuitDesigner::generateSpec($userId, [
                'title' => (string) ($input['title'] ?? 'Design'),
                'goal' => (string) ($input['goal'] ?? json_encode($input, JSON_UNESCAPED_UNICODE)),
                'supply' => $input['supply'] ?? null,
                'interfaces' => $input['interfaces'] ?? null,
                'constraints' => $input['constraints'] ?? null,
            ], $input['component_hints'] ?? null, $provider, true);
        }

        if (!empty($res['ok'])) {
            $artifact = [
                'type' => self::STEPS[$step]['slug'],
                'format' => 'json',
                'content' => $res['json'] ?? ['text' => $res['text'] ?? ''],
            ];
            self::saveArtifact($userId, $projectId, $step, $artifact);
            $res['artifact'] = $artifact;
            $res['step'] = $step;
        }
        return $res;
    }

    public static function runWorkerStep(int $userId, int $projectId, int $step, array $payload): array
    {
        $meta = self::STEPS[$step] ?? null;
        if (!$meta || empty($meta['worker'])) {
            return ['ok' => false, 'error' => 'گام Worker نیست.'];
        }
        $job = (string) $meta['job'];
        $res = EngineeringWorkerClient::request($job, $payload, $projectId);
        if (!empty($res['ok']) || !empty($res['job_id'])) {
            self::saveJob($userId, $projectId, $step, $job, $res);
        }
        return $res;
    }

    public static function listArtifacts(int $projectId, int $userId): array
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT a.* FROM design_artifacts a
             INNER JOIN projects p ON p.id = a.project_id
             WHERE a.project_id = ? AND p.user_id = ?
             ORDER BY a.step_number ASC, a.id ASC'
        );
        $stmt->execute([$projectId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function setHumanReview(int $projectId, int $userId, bool $approved, string $note = ''): array
    {
        $pdo = Connection::get();
        $own = $pdo->prepare('SELECT id, meta_json FROM projects WHERE id = ? AND user_id = ?');
        $own->execute([$projectId, $userId]);
        $row = $own->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'پروژه یافت نشد'];
        }
        $meta = json_decode((string) ($row['meta_json'] ?? '{}'), true) ?: [];
        $meta['human_review'] = [
            'approved' => $approved,
            'note' => mb_substr($note, 0, 1000),
            'at' => date('c'),
            'by' => $userId,
        ];
        $upd = $pdo->prepare('UPDATE projects SET meta_json = ? WHERE id = ?');
        $upd->execute([json_encode($meta, JSON_UNESCAPED_UNICODE), $projectId]);
        AuditLog::write($userId, $approved ? 'design.human_approve' : 'design.human_reject', 'project', $projectId);
        return ['ok' => true, 'human_review' => $meta['human_review']];
    }

    public static function exportPanel(int $projectId, int $userId): array
    {
        $pdo = Connection::get();
        $own = $pdo->prepare('SELECT meta_json FROM projects WHERE id = ? AND user_id = ?');
        $own->execute([$projectId, $userId]);
        $row = $own->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'پروژه یافت نشد'];
        }
        $meta = json_decode((string) ($row['meta_json'] ?? '{}'), true) ?: [];
        $approved = !empty($meta['human_review']['approved']);
        $artifacts = self::listArtifacts($projectId, $userId);
        $byType = [];
        foreach ($artifacts as $a) {
            $byType[$a['artifact_type']] = $a;
        }
        $buttons = [
            'bom' => ['label' => 'BOM / CSV', 'active' => $approved && (isset($byType['parts']) || isset($byType['bom']) || isset($byType['bom_csv']))],
            'mfg_svg' => ['label' => 'پیش‌نمایش ساخت SVG', 'active' => $approved && (isset($byType['mfg_svg']) || isset($byType['kicad_parse']) || isset($byType['pcb']))],
            'drill' => ['label' => 'Drill CSV', 'active' => $approved && (isset($byType['drill_csv']) || isset($byType['kicad_parse']) || isset($byType['pcb']))],
            'report' => ['label' => 'Engineering Report JSON', 'active' => $approved && count($artifacts) > 0],
            'erc_drc' => ['label' => 'ERC/DRC-Lite', 'active' => $approved && isset($byType['erc_drc_lite'])],
            'step3d' => ['label' => 'GLB 3D (بومی)', 'active' => $approved && isset($byType['3d'])],
            'firmware' => ['label' => 'Firmware ZIP', 'active' => $approved && isset($byType['firmware'])],
            'worker_gerber' => ['label' => 'Gerber صنعتی (Worker)', 'active' => $approved && isset($byType['gerber'])],
        ];
        return [
            'ok' => true,
            'human_approved' => $approved,
            'exports' => $buttons,
            'artifacts' => $artifacts,
            'note' => $approved
                ? 'فقط خروجی‌هایی که واقعاً موجودند فعال‌اند.'
                : 'ابتدا تأیید مهندس (Human Review) لازم است.',
        ];
    }

    private static function saveArtifact(int $userId, int $projectId, int $step, array $artifact): void
    {
        try {
            $pdo = Connection::get();
            $stmt = $pdo->prepare(
                'INSERT INTO design_artifacts (project_id, user_id, step_number, artifact_type, format, content_json, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $projectId,
                $userId,
                $step,
                $artifact['type'],
                $artifact['format'] ?? 'json',
                json_encode($artifact['content'] ?? [], JSON_UNESCAPED_UNICODE),
            ]);
            AuditLog::write($userId, 'design.artifact', 'project', $projectId, ['step' => $step]);
        } catch (\Throwable $e) {
            error_log('design_artifact: ' . $e->getMessage());
        }
    }

    private static function saveJob(int $userId, int $projectId, int $step, string $jobType, array $res): void
    {
        try {
            $pdo = Connection::get();
            $stmt = $pdo->prepare(
                'INSERT INTO design_jobs (project_id, user_id, step_number, job_type, worker_job_id, status, result_json, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $projectId,
                $userId,
                $step,
                $jobType,
                $res['job_id'] ?? null,
                $res['status'] ?? ($res['ok'] ? 'queued' : 'failed'),
                json_encode($res, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Throwable $e) {
            error_log('design_job: ' . $e->getMessage());
        }
    }
}