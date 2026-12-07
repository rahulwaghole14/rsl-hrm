<?php
// includes/user_helper.php

/**
 * Generate the next sequential Employee ID across all users (active and inactive).
 * Examples: RSL001..RSL010 -> RSL011; defaults to RSL001 if none exist.
 */
function getNextEmployeeId(PDO $pdo, string $defaultPrefix = 'RSL', int $defaultPad = 3): string
{
    try {
        $stmt = $pdo->query("SELECT emp_id FROM users WHERE emp_id IS NOT NULL AND TRIM(emp_id) != ''");
        $empIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return $defaultPrefix . str_pad('1', $defaultPad, '0', STR_PAD_LEFT);
    }

    $rslMax = 0;
    $rslPad = $defaultPad;
    $hasRsl = false;

    $otherMax = 0;
    $otherPrefix = $defaultPrefix;
    $otherPad = $defaultPad;
    $hasOther = false;

    foreach ($empIds as $rawId) {
        $id = trim((string) $rawId);
        if (preg_match('/^([A-Za-z]+?)(\d+)$/', $id, $matches)) {
            $prefix = strtoupper($matches[1]);
            $numStr = $matches[2];
            $num = (int) $numStr;
            $pad = max($defaultPad, strlen($numStr));

            if ($prefix === strtoupper($defaultPrefix)) {
                $hasRsl = true;
                if ($num > $rslMax) {
                    $rslMax = $num;
                    $rslPad = $pad;
                }
            } elseif ($num > $otherMax) {
                $hasOther = true;
                $otherMax = $num;
                $otherPrefix = $matches[1];
                $otherPad = $pad;
            }
        }
    }

    if ($hasRsl) {
        return $defaultPrefix . str_pad((string) ($rslMax + 1), $rslPad, '0', STR_PAD_LEFT);
    }

    if ($hasOther) {
        return $otherPrefix . str_pad((string) ($otherMax + 1), $otherPad, '0', STR_PAD_LEFT);
    }

    return $defaultPrefix . str_pad('1', $defaultPad, '0', STR_PAD_LEFT);
}
