<?php

namespace App\Services;

use ErrorException;
use Illuminate\Support\Facades\Log;
use SNMP;
use SNMPException;

class XeroxSupplies
{
    /** @return list<array{name: string, index: string, percent: int|null, wasteStatus?: string}> */
    public function levels(): array
    {
        $table = $this->readTable();
        $levels = [];

        foreach ($table as $key => $name) {
            if (! str_starts_with($key, '6.')) {
                continue;
            }

            $index = substr($key, 2);
            $capacity = filter_var($table["8.$index"] ?? null, FILTER_VALIDATE_INT);
            $remaining = filter_var($table["9.$index"] ?? null, FILTER_VALIDATE_INT);
            $level = [
                'name' => mb_scrub((string) $name, 'UTF-8'),
                'index' => $index,
                'percent' => $capacity > 0 && $remaining !== false && $remaining >= 0 && $remaining <= $capacity
                    ? (int) round(100 * $remaining / $capacity)
                    : null,
            ];

            if ($this->isWasteToner($table, $index)) {
                $level['wasteStatus'] = $this->wasteStatus($table, $index, $remaining);
            }

            $levels[] = $level;
        }

        return $levels;
    }

    /** @param array<string, string|int> $table */
    private function isWasteToner(array $table, string $index): bool
    {
        return (int) ($table["5.$index"] ?? 0) === 4
            || preg_match('/^Waste Cartridge(?:;|$)/i', trim((string) ($table["6.$index"] ?? ''))) === 1;
    }

    /** @param array<string, string|int> $table */
    private function wasteStatus(array $table, string $index, int|false $remaining): string
    {
        $alert = $table["alert.$index"] ?? null;
        if ($alert === 15 || $remaining === 0) {
            return 'Plein';
        }
        if ($alert === 14) {
            return 'Presque plein';
        }

        return $remaining === -3 || $remaining > 0 ? 'Capacité disponible' : 'État non communiqué';
    }

    /**
     * Printer-MIB prtAlertTable, group 11 (marker supplies).
     *
     * @param  array<string, string|int>  $alerts
     * @return array<string, int>
     */
    protected function supplyAlerts(array $alerts): array
    {
        $codes = [];
        foreach ($alerts as $key => $group) {
            if ((int) $group !== 11 || ! preg_match('/^4\.(\d+)\.\d+$/', $key, $matches)) {
                continue;
            }

            $row = substr($key, 2);
            $supply = $alerts["5.$row"] ?? null;
            $code = (int) ($alerts["7.$row"] ?? 0);
            if ($supply !== null && in_array($code, [14, 15], true)) {
                $target = "alert.{$matches[1]}.$supply";
                $codes[$target] = max($codes[$target] ?? 0, $code);
            }
        }

        return $codes;
    }

    /** @return array<string, string|int> */
    protected function readTable(): array
    {
        $table = [];
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $table = $this->walk('.1.3.6.1.2.1.43.11.1.1');
                if ($table !== []) {
                    break;
                }
                $reason = 'empty';
            } catch (SNMPException|ErrorException $exception) {
                $reason = $exception::class.' '.$exception->getCode();
            }

            Log::warning('Lecture SNMP Xerox sans résultat', ['attempt' => $attempt, 'reason' => $reason]);
            if ($attempt === 1) {
                usleep(250000);
            }
        }

        if ($table === []) {
            return [];
        }

        foreach (array_keys($table) as $key) {
            if (str_starts_with($key, '6.') && $this->isWasteToner($table, substr($key, 2))) {
                try {
                    $alerts = $this->walk('.1.3.6.1.2.1.43.18.1.1');
                } catch (SNMPException|ErrorException) {
                    return $table;
                }

                return $table + $this->supplyAlerts($alerts);
            }
        }

        return $table;
    }

    /** @return array<string, string|int> */
    protected function walk(string $oid): array
    {
        $host = config('xerox.snmp_host');
        $community = config('xerox.snmp_community');
        if (! $host || ! $community || ! class_exists(SNMP::class)) {
            return [];
        }

        $session = new SNMP(SNMP::VERSION_2c, $host, $community, 800000, 0);
        try {
            $session->exceptions_enabled = SNMP::ERRNO_ANY;
            $session->valueretrieval = SNMP_VALUE_PLAIN;

            return $session->walk($oid, true) ?: [];
        } finally {
            $session->close();
        }
    }
}
