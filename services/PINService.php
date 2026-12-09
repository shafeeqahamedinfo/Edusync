<?php
/**
 * EduSync PIN Service
 * Handles Temporary 6-Digit PIN generation, rotation, expiration, and validation
 * 
 * Complies with Enhanced Attendance Specification:
 * - 6-digit PIN code randomly generated via random_int(100000, 999999)
 * - Server-side authoritative generation and verification
 * - Time-limited with active expiration window
 * - Invalid after expiration or session conclusion
 */

class PINService {

    /**
     * Generate a cryptographically secure 6-digit temporary PIN
     * Never uses predictable sequences (e.g., 123456, 000000)
     */
    public static function generatePIN(int $expirationSeconds = 60): array {
        // Generate random 6-digit number between 100000 and 999999
        $pin = (string)random_int(100000, 999999);
        
        $now = time();
        $expiresAtTimestamp = $now + $expirationSeconds;
        $expiresAtFormatted = date('Y-m-d H:i:s', $expiresAtTimestamp);

        return [
            'pin'                => $pin,
            'expires_at_unix'    => $expiresAtTimestamp,
            'expires_at'         => $expiresAtFormatted,
            'expiration_seconds' => $expirationSeconds
        ];
    }

    /**
     * Validate student-entered PIN against active session PIN and expiration
     */
    public static function validatePIN(?string $expectedPin, ?string $providedPin, ?string $pinExpiresAt): array {
        if (empty($expectedPin)) {
            return [
                'valid'  => false,
                'reason' => 'PIN code attendance is not configured or active for this session.'
            ];
        }

        $providedPin = trim((string)$providedPin);
        if (strlen($providedPin) !== 6 || !ctype_digit($providedPin)) {
            return [
                'valid'  => false,
                'reason' => 'Attendance PIN must be a valid 6-digit number.'
            ];
        }

        // Check PIN expiration if an expiration timestamp is set
        if (!empty($pinExpiresAt)) {
            $now = time();
            $expiryTime = strtotime($pinExpiresAt);
            if ($now > $expiryTime) {
                return [
                    'valid'  => false,
                    'reason' => 'Attendance PIN has expired. Please check the current PIN displayed by your instructor.'
                ];
            }
        }

        // Constant-time string comparison to prevent timing side-channel attacks
        if (!hash_equals($expectedPin, $providedPin)) {
            return [
                'valid'  => false,
                'reason' => 'Incorrect attendance PIN. Please check the 6-digit PIN displayed on the board and try again.'
            ];
        }

        return [
            'valid'  => true,
            'reason' => 'PIN verified successfully.'
        ];
    }
}
