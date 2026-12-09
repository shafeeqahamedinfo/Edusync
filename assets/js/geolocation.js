/**
 * EduSync Geolocation & Haversine Distance Helper
 * Complies with Section 7 & Section 8 of the Secure Geo-Fencing Specification
 */

window.EduSyncGeo = {
    currentCoords: null,
    maxAcceptableAccuracy: 100, // meters

    /**
     * Request browser GPS position with high accuracy
     */
    getLocation: function(maxAccuracy = 100) {
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject({
                    code: 'UNSUPPORTED',
                    message: "Geolocation is not supported by your browser."
                });
                return;
            }

            const options = {
                enableHighAccuracy: true,
                timeout: 12000,
                maximumAge: 0
            };

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const coords = {
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy: Math.round(position.coords.accuracy * 10) / 10,
                        timestamp: position.timestamp || Date.now()
                    };

                    this.currentCoords = coords;

                    // Accuracy validation
                    if (coords.accuracy > maxAccuracy) {
                        reject({
                            code: 'LOW_ACCURACY',
                            accuracy: coords.accuracy,
                            maxAccuracy: maxAccuracy,
                            coords: coords,
                            message: "Location accuracy is too low (" + coords.accuracy + "m). Please move to an area with better GPS reception and try again."
                        });
                        return;
                    }

                    resolve(coords);
                },
                (error) => {
                    let userMsg = "Unable to verify your location.";
                    let errCode = 'UNKNOWN';

                    switch (error.code) {
                        case error.PERMISSION_DENIED:
                            errCode = 'PERMISSION_DENIED';
                            userMsg = "Unable to verify your location.\n\nPlease enable location permission in your browser and try again.";
                            break;
                        case error.POSITION_UNAVAILABLE:
                            errCode = 'POSITION_UNAVAILABLE';
                            userMsg = "GPS location signal is unavailable on your device. Please ensure location services are enabled.";
                            break;
                        case error.TIMEOUT:
                            errCode = 'TIMEOUT';
                            userMsg = "Location request timed out. Please try again outdoors or near a window.";
                            break;
                    }

                    reject({
                        code: errCode,
                        originalCode: error.code,
                        message: userMsg
                    });
                },
                options
            );
        });
    },

    /**
     * Spherical Haversine Distance computation (in meters)
     * R = 6371000m
     */
    calculateHaversineDistance: function(lat1, lon1, lat2, lon2) {
        const R = 6371000;
        const toRad = deg => deg * (Math.PI / 180);

        const dLat = toRad(lat2 - lat1);
        const dLon = toRad(lon2 - lon1);

        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);

        const clamped = Math.max(0, Math.min(1, a));
        const c = 2 * Math.atan2(Math.sqrt(clamped), Math.sqrt(1 - clamped));

        return Math.round(R * c * 100) / 100;
    }
};
