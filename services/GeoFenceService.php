<?php
/**
 * EduSync Geo-Fencing Service
 * Implements high-precision Haversine Distance computation and classroom boundary verification
 * 
 * Formula:
 * R = 6371000 meters
 * a = sin²((lat2-lat1)/2) + cos(lat1) * cos(lat2) * sin²((lon2-lon1)/2)
 * c = 2 * atan2(√a, √(1-a))
 * distance = R * c
 */

class GeoFenceService {
    // Earth's mean radius in meters
    const EARTH_RADIUS_METERS = 6371000.0;
    const DEFAULT_MAX_GPS_ACCURACY = 100; // in meters

    /**
     * Calculate spherical distance between two GPS coordinates using Haversine formula
     * @param float $studentLatitude Student Latitude
     * @param float $studentLongitude Student Longitude
     * @param float $classroomLatitude Classroom Latitude
     * @param float $classroomLongitude Classroom Longitude
     * @return float Distance in meters
     */
    public static function calculateDistance(
        float $studentLatitude,
        float $studentLongitude,
        float $classroomLatitude,
        float $classroomLongitude
    ): float {
        $lat1 = deg2rad($studentLatitude);
        $lon1 = deg2rad($studentLongitude);
        $lat2 = deg2rad($classroomLatitude);
        $lon2 = deg2rad($classroomLongitude);

        $dLat = $lat2 - $lat1;
        $dLon = $lon2 - $lon1;

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos($lat1) * cos($lat2) *
             sin($dLon / 2) * sin($dLon / 2);

        // Clamp $a between 0 and 1 to prevent domain errors with floating point precision
        $a = max(0.0, min(1.0, $a));

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round(self::EARTH_RADIUS_METERS * $c, 2);
    }

    /**
     * Validate GPS accuracy against allowable threshold
     * @param float|null $accuracy GPS accuracy reported by browser (in meters)
     * @param int $maxAllowedAccuracy Maximum allowed accuracy in meters (e.g. 100m)
     * @return array
     */
    public static function validateAccuracy(?float $accuracy, int $maxAllowedAccuracy = self::DEFAULT_MAX_GPS_ACCURACY): array {
        if ($accuracy === null || !is_numeric($accuracy)) {
            return [
                'valid'       => false,
                'accuracy'    => null,
                'max_allowed' => $maxAllowedAccuracy,
                'reason'      => 'GPS accuracy information is missing from the location request.'
            ];
        }

        $accuracy = (float)$accuracy;

        if ($accuracy > $maxAllowedAccuracy) {
            return [
                'valid'       => false,
                'accuracy'    => $accuracy,
                'max_allowed' => $maxAllowedAccuracy,
                'reason'      => "Location accuracy is too low (" . round($accuracy, 1) . "m > max " . $maxAllowedAccuracy . "m). Please move to an area with better GPS reception and try again."
            ];
        }

        return [
            'valid'       => true,
            'accuracy'    => $accuracy,
            'max_allowed' => $maxAllowedAccuracy,
            'reason'      => 'GPS accuracy is acceptable.'
        ];
    }

    /**
     * Check if a location is within the allowed classroom perimeter
     */
    public static function isWithinClassroom(
        float $studentLat,
        float $studentLon,
        float $classLat,
        float $classLon,
        int $allowedRadius
    ): array {
        $distance = self::calculateDistance($studentLat, $studentLon, $classLat, $classLon);
        $isWithin = ($distance <= $allowedRadius);

        return [
            'is_within'       => $isWithin,
            'distance_meters' => $distance,
            'allowed_radius'  => $allowedRadius,
            'difference'      => round($distance - $allowedRadius, 2)
        ];
    }

    /**
     * Validate student position against classroom geo-fence
     */
    public static function validateGeoFence(
        float $studentLat,
        float $studentLon,
        float $classLat,
        float $classLon,
        int $allowedRadius
    ): array {
        $check = self::isWithinClassroom($studentLat, $studentLon, $classLat, $classLon, $allowedRadius);

        if ($check['is_within']) {
            return [
                'valid'           => true,
                'distance_meters' => $check['distance_meters'],
                'allowed_radius'  => $allowedRadius,
                'message'         => 'Location verified successfully. You are inside the classroom attendance area.'
            ];
        } else {
            return [
                'valid'           => false,
                'distance_meters' => $check['distance_meters'],
                'allowed_radius'  => $allowedRadius,
                'message'         => "Attendance rejected. You are outside the classroom attendance area. Distance: {$check['distance_meters']} meters Allowed Radius: {$allowedRadius} meters"
            ];
        }
    }
}
