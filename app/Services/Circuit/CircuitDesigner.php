<?php
declare(strict_types=1);

namespace Myar\Services\Circuit;

use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Engineering\EngineeringWorkerClient;

/**
 * Guided requirements → architecture → part suggestions.
 * Exports structured JSON/spec for human review. No fake SPICE/schematic.
 */
final class CircuitDesigner
{
    public static function generateSpec(
        int $userId,
        array $requirements,
        ?string $componentHints = null,
        ?string $provider = null,
        bool $consent = false
    ): array {
        if (!$consent) {
            return ['ok' => false, 'error' => 'رضایت ارسال نیازمندی‌ها به AI لازم است.'];
        }

        $title = trim((string) ($requirements['title'] ?? ''));
        $goal = trim((string) ($requirements['goal'] ?? ''));
        if ($title === '' || $goal === '') {
            return ['ok' => false, 'error' => 'عنوان و هدف طراحی الزامی است.'];
        }

        $payload = [
            'title' => mb_substr($title, 0, 200),
            'goal' => mb_substr($goal, 0, 4000),
            'supply' => $requirements['supply'] ?? null,
            'interfaces' => $requirements['interfaces'] ?? null,
            'constraints' => $requirements['constraints'] ?? null,
            'mcu_preference' => $requirements['mcu_preference'] ?? null,
            'component_hints' => mb_substr((string) $componentHints, 0, 8000),
        ];

        $system = "You are an electronics system architect. Reply in Persian prose fields inside JSON only.\n"
            . "Return JSON keys: title, summary, architecture_notes, block_diagram_text, "
            . "suggested_parts (array of {role, part_number_hint, manufacturer_hint, notes, alts}), "
            . "bom_seed (array of {refdes_hint, description, qty}), risks, open_questions, "
            . "next_steps, spice_ready (always false unless worker), schematic_ready (always false unless worker).\n"
            . "Do NOT invent ERC/DRC/SPICE results. Do NOT claim schematic files were generated.";

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => "نیازمندی‌های طراحی:\n" . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)],
        ];

        $res = AiOrchestrator::chat($userId, $messages, 'circuit_designer', $provider, [
            'expect_json' => true,
            'json_mode' => true,
        ]);

        $worker = EngineeringWorkerClient::status();
        if ($res['ok']) {
            $spec = $res['json'] ?? [];
            if (is_array($spec)) {
                $spec['spice_ready'] = false;
                $spec['schematic_ready'] = false;
                $spec['worker_gates'] = [
                    'ngspice_sim' => $worker['enabled'],
                    'kicad_schematic_gen' => $worker['enabled'],
                ];
                $spec['generated_at'] = date('c');
                $res['json'] = $spec;
                $res['spec_json'] = $spec;
            }
            $res['worker'] = $worker;
            $res['disclaimer'] = 'خروجی یک مشخصات قابل‌بازبینی است؛ شماتیک/شبیه‌سازی واقعی فقط با Worker.';
        }
        return $res;
    }

    public static function requestSimulation(array $payload, ?int $projectId = null): array
    {
        return EngineeringWorkerClient::request('ngspice_sim', $payload, $projectId);
    }

    public static function requestSchematic(array $payload, ?int $projectId = null): array
    {
        return EngineeringWorkerClient::request('kicad_schematic_gen', $payload, $projectId);
    }
}