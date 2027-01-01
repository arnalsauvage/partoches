<?php
/**
 * SERVICE : ApiRateLimiter
 * Limiteur de débit à fenêtre fixe/glissante légère basé sur fichier verrouillé (flock).
 * Compatible hébergement mutualisé Hostinger sans Redis (RG-56).
 */

class ApiRateLimiter
{
    private int $defaultLimit;
    private int $defaultWindowSeconds;
    private string $storageDir;

    public function __construct(
        int $defaultLimit = 120,
        int $defaultWindowSeconds = 60,
        ?string $storageDir = null
    ) {
        $this->defaultLimit = max(1, $defaultLimit);
        $this->defaultWindowSeconds = max(1, $defaultWindowSeconds);
        $this->storageDir = $storageDir !== null && trim($storageDir) !== ''
            ? rtrim($storageDir, '/\\')
            : rtrim(sys_get_temp_dir(), '/\\') . '/partoches_api_ratelimit';
    }

    /**
     * Vérifie et incrémente le compteur du bucket.
     * Retourne : ['allowed' => bool, 'limit' => int, 'remaining' => int, 'reset' => int, 'retry_after' => int]
     */
    public function check(string $bucketKey, ?int $limit = null, ?int $windowSeconds = null): array
    {
        $maxReq = $limit !== null ? max(1, $limit) : $this->defaultLimit;
        $window = $windowSeconds !== null ? max(1, $windowSeconds) : $this->defaultWindowSeconds;
        $now = time();

        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0775, true);
        }

        $filePath = $this->storageDir . '/' . hash('sha256', $bucketKey) . '.json';
        $fh = @fopen($filePath, 'c+');
        if (!$fh) {
            return [
                'allowed'     => true,
                'limit'       => $maxReq,
                'remaining'   => $maxReq,
                'reset'       => $now + $window,
                'retry_after' => 0,
            ];
        }

        try {
            if (!flock($fh, LOCK_EX)) {
                return [
                    'allowed'     => true,
                    'limit'       => $maxReq,
                    'remaining'   => $maxReq,
                    'reset'       => $now + $window,
                    'retry_after' => 0,
                ];
            }

            $raw = stream_get_contents($fh);
            $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($state) || !isset($state['reset']) || !isset($state['count']) || (int)$state['reset'] <= $now) {
                $state = [
                    'count' => 0,
                    'reset' => $now + $window,
                ];
            }

            $reset = (int)$state['reset'];
            $count = (int)$state['count'];

            if ($count >= $maxReq) {
                return [
                    'allowed'     => false,
                    'limit'       => $maxReq,
                    'remaining'   => 0,
                    'reset'       => $reset,
                    'retry_after' => max(1, $reset - $now),
                ];
            }

            $count++;
            $state['count'] = $count;

            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string)json_encode($state));
            fflush($fh);

            return [
                'allowed'     => true,
                'limit'       => $maxReq,
                'remaining'   => max(0, $maxReq - $count),
                'reset'       => $reset,
                'retry_after' => 0,
            ];
        } finally {
            @flock($fh, LOCK_UN);
            @fclose($fh);
        }
    }

    /**
     * Formate les en-têtes HTTP X-RateLimit-* standard.
     */
    public static function buildHeaders(array $result): array
    {
        $headers = [
            'X-RateLimit-Limit'     => (string)($result['limit'] ?? 0),
            'X-RateLimit-Remaining' => (string)($result['remaining'] ?? 0),
            'X-RateLimit-Reset'     => (string)($result['reset'] ?? 0),
        ];
        if (empty($result['allowed'])) {
            $headers['Retry-After'] = (string)max(1, (int)($result['retry_after'] ?? 1));
        }
        return $headers;
    }
}
