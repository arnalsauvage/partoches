<?php
/**
 * SERVICE : ApiAuditLogger
 * Journal d'audit NDJSON dédié aux appels API (DATA_DIR/logs/api_audit.log).
 * Garantit qu'aucune clé brute, token ou header Authorization n'est jamais écrit (RG-56).
 */

class ApiAuditLogger
{
    private const FORBIDDEN_KEYS = [
        'raw_key',
        'authorization',
        'token',
        'api_key',
        'key_hash',
        'x-api-key',
        'x_api_key',
        'password',
        'secret',
        'mdp',
    ];

    private string $logFile;

    public function __construct(?string $logFile = null)
    {
        if ($logFile !== null && trim($logFile) !== '') {
            $this->logFile = $logFile;
        } else {
            $dataDir = defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data';
            $this->logFile = rtrim($dataDir, '/\\') . '/logs/api_audit.log';
        }
    }

    public function getLogFile(): string
    {
        return $this->logFile;
    }

    public function log(array $entry): void
    {
        try {
            $dir = dirname($this->logFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $sanitized = $this->sanitizeArray($entry);
            $record = array_merge(['ts' => gmdate('c')], $sanitized);
            $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($line !== false) {
                @file_put_contents($this->logFile, $line . "\n", FILE_APPEND | LOCK_EX);
            }
        } catch (\Throwable $e) {
            // Tolérance silencieuse : l'audit ne doit jamais bloquer l'API.
        }
    }

    private function sanitizeArray(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string)$key);
            if (in_array($lowerKey, self::FORBIDDEN_KEYS, true)) {
                continue;
            }
            if (is_array($value)) {
                $out[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                // Masquage défensif d'une éventuelle clé ptk_<8>_<48> infiltrée dans un texte.
                $out[$key] = preg_replace('/(ptk_[a-f0-9]{8})_[a-f0-9]{48}/i', '$1_***', $value) ?? $value;
            } elseif (is_scalar($value) || $value === null) {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
