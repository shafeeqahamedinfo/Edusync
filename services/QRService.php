<?php
/**
 * EduSync QR Service
 * Handles Dynamic QR code token generation, payload construction, and cryptographic validation
 * 
 * Complies with specification:
 * - Dynamic QR containing:
 *   EDUSYNC_ATTENDANCE
 *   SESSION=ATD-20261008-001
 *   TOKEN=SECURE_RANDOM_TOKEN
 *   EXPIRES=2026-10-08 12:30:00
 * - Configurable expiration: 30, 60, 120 seconds
 * - Cryptographically secure tokens
 */

class QRService {
    private static string $secretKey = 'EduSync_Dynamic_QR_Secret_Key_2026_Secure';

    /**
     * Generate a cryptographically secure dynamic token
     */
    public static function generateToken(int $sessionId, int $subjectId, int $expirationSeconds): array {
        $now = time();
        $expiresAtTimestamp = $now + $expirationSeconds;
        $expiresAtFormatted = date('Y-m-d H:i:s', $expiresAtTimestamp);

        // Generate a cryptographically secure 32-byte random token
        $randomEntropy = bin2hex(random_bytes(24));
        $rawPayload = "{$sessionId}:{$subjectId}:{$expiresAtTimestamp}:{$randomEntropy}";
        $token = hash_hmac('sha256', $rawPayload, self::$secretKey);

        return [
            'token'              => $token,
            'expires_at_unix'    => $expiresAtTimestamp,
            'expires_at'         => $expiresAtFormatted,
            'expiration_seconds' => $expirationSeconds
        ];
    }

    /**
     * Build standard human-readable / structured QR Code payload text
     * Example:
     * EDUSYNC_ATTENDANCE
     * SESSION=ATD-20261008-001
     * TOKEN=SECURE_RANDOM_TOKEN
     * EXPIRES=2026-10-08 12:30:00
     */
    public static function buildPayloadText(string $sessionCode, string $token, string $expiresAtFormatted, ?int $subjectId = null, ?int $sectionId = null): string {
        $text = "EDUSYNC\n" .
                "SESSION: {$sessionCode}\n" .
                "TOKEN: {$token}\n";
        if ($subjectId !== null) {
            $text .= "SUBJECT: {$subjectId}\n";
        }
        if ($sectionId !== null) {
            $text .= "SECTION: {$sectionId}\n";
        }
        $text .= "EXPIRES: {$expiresAtFormatted}";
        return $text;
    }

    /**
     * Build JSON payload representation
     */
    public static function buildJSONPayload(string $sessionCode, int $sessionId, string $token, int $subjectId, int $sectionId, int $expiresAtUnix, string $expiresAtFormatted): string {
        $payload = [
            'app'          => 'EDUSYNC_ATTENDANCE',
            'session_code' => $sessionCode,
            'session_id'   => $sessionId,
            'subject_id'   => $subjectId,
            'section_id'   => $sectionId,
            'token'        => $token,
            'expires_at'   => $expiresAtFormatted,
            'expires_unix' => $expiresAtUnix
        ];

        return json_encode($payload, JSON_UNESCAPED_SLASHES);
    }

    /**
     * Parse scanned QR text (supports both structured line-format and JSON format)
     */
    public static function parseQRPayload(string $rawText): ?array {
        $rawText = trim($rawText);
        if (empty($rawText)) {
            return null;
        }

        // 1. Try JSON parsing
        if (str_starts_with($rawText, '{') && str_ends_with($rawText, '}')) {
            $json = json_decode($rawText, true);
            if (is_array($json)) {
                $sessionCode = $json['session_code'] ?? ($json['session_id'] ?? null);
                $token = $json['token'] ?? ($json['qr_token'] ?? null);
                $expires = $json['expires_at'] ?? null;
                $sessionId = isset($json['session_id']) && is_numeric($json['session_id']) ? (int)$json['session_id'] : null;

                if ($token && ($sessionCode || $sessionId)) {
                    return [
                        'session_code' => (string)$sessionCode,
                        'session_id'   => $sessionId,
                        'token'        => (string)$token,
                        'expires_at'   => $expires,
                        'raw_format'   => 'json'
                    ];
                }
            }
        }

        // 2. Try line-based Key=Value format
        $lines = preg_split('/[\r\n]+/', $rawText);
        $data = [];
        $hasHeader = false;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === 'EDUSYNC_ATTENDANCE' || $line === 'EDUSYNC') {
                $hasHeader = true;
                continue;
            }

            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $data[strtoupper(trim($key))] = trim($val);
            } elseif (strpos($line, ':') !== false) {
                list($key, $val) = explode(':', $line, 2);
                $data[strtoupper(trim($key))] = trim($val);
            }
        }

        $sessionVal = $data['SESSION'] ?? ($data['SESSION_ID'] ?? ($data['SESSION_CODE'] ?? null));
        $tokenVal   = $data['TOKEN'] ?? ($data['QR_TOKEN'] ?? null);
        $expiresVal = $data['EXPIRES'] ?? ($data['EXPIRES_AT'] ?? null);
        $subjectVal = $data['SUBJECT'] ?? ($data['SUBJECT_ID'] ?? null);
        $sectionVal = $data['SECTION'] ?? ($data['SECTION_ID'] ?? null);

        if ($tokenVal && $sessionVal) {
            return [
                'session_code' => $sessionVal,
                'session_id'   => is_numeric($sessionVal) ? (int)$sessionVal : null,
                'token'        => $tokenVal,
                'expires_at'   => $expiresVal,
                'subject_id'   => is_numeric($subjectVal) ? (int)$subjectVal : null,
                'section_id'   => is_numeric($sectionVal) ? (int)$sectionVal : null,
                'raw_format'   => 'text'
            ];
        }

        return null;
    }

    /**
     * Validate token against session expiry and match
     */
    public static function validateToken(string $expectedToken, string $providedToken, string $tokenExpiresAt): array {
        $now = time();
        $expiryTime = strtotime($tokenExpiresAt);

        if ($now > $expiryTime) {
            return [
                'valid'   => false,
                'reason'  => 'This attendance QR code has expired. Please scan the latest QR code.'
            ];
        }

        if (!hash_equals($expectedToken, $providedToken)) {
            return [
                'valid'   => false,
                'reason'  => 'Invalid attendance QR code.'
            ];
        }

        return [
            'valid'   => true,
            'reason'  => 'QR Token is valid.'
        ];
    }
}
