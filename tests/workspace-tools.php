<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Services/Engineering/WorkspaceTools.php';

use Myar\Services\Engineering\WorkspaceTools;

$cases = [
    [['voltage' => 12, 'resistance' => 6], 'current', 2.0, 'A'],
    [['current' => 0.002, 'resistance' => 1500], 'voltage', 3.0, 'V'],
    [['voltage' => 5, 'current' => 0.01], 'resistance', 500.0, 'Ω'],
];
foreach ($cases as [$input, $quantity, $value, $unit]) {
    $result = WorkspaceTools::execute(['tool' => 'ohm_law', 'arguments' => $input]);
    if ($result['quantity'] !== $quantity || abs($result['value'] - $value) > 1e-10 || $result['unit'] !== $unit) {
        throw new RuntimeException('Wrong quantity, value or unit for ' . $quantity);
    }
}

$invalid = [
    ['tool' => 'delete_project', 'arguments' => []],
    ['tool' => 'ohm_law', 'arguments' => ['voltage' => 12, 'resistance' => 0]],
    ['tool' => 'ohm_law', 'arguments' => ['voltage' => 12, 'current' => 0]],
    ['tool' => 'ohm_law', 'arguments' => ['voltage' => '12', 'resistance' => 6]],
    ['tool' => 'ohm_law', 'arguments' => ['voltage' => INF, 'resistance' => 6]],
    ['tool' => 'ohm_law', 'arguments' => ['current' => 1, 'frequency' => 6]],
];
foreach ($invalid as $call) {
    try {
        WorkspaceTools::execute($call);
    } catch (InvalidArgumentException) {
        continue;
    }
    throw new RuntimeException('Invalid tool call was accepted');
}

echo "PASS: 3 Ohm-law computations and 6 invalid tool calls rejected\n";
