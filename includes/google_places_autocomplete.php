<?php
include_once __DIR__ . '/../config/google_maps.php';

$googlePlacesInputId = $googlePlacesInputId ?? 'autocomplete_location';
$googlePlacesStatusId = $googlePlacesStatusId ?? 'autocomplete_location_status';
$googlePlacesLatId = $googlePlacesLatId ?? 'latitude';
$googlePlacesLngId = $googlePlacesLngId ?? 'longitude';
$googlePlacesAddressId = $googlePlacesAddressId ?? 'formatted_address';
$googlePlacesMapLocationId = $googlePlacesMapLocationId ?? 'map_location';
$googlePlacesManualAddressSelector = $googlePlacesManualAddressSelector ?? '[name="address"]';
$googlePlacesCountry = $googlePlacesCountry ?? 'in';
$googlePlacesMode = $googlePlacesMode ?? 'owner';
$googlePlacesCityId = $googlePlacesCityId ?? '';
$googlePlacesAreaFieldId = $googlePlacesAreaFieldId ?? '';
$googlePlacesAreaId = $googlePlacesAreaId ?? '';
$googlePlacesLandmarkId = $googlePlacesLandmarkId ?? '';
$googlePlacesUnavailableMessage = $googlePlacesUnavailableMessage ?? 'Location autocomplete unavailable';
$googlePlacesApiKey = defined('GOOGLE_MAPS_API_KEY') ? trim((string) GOOGLE_MAPS_API_KEY) : '';
$googlePlacesKeyConfigured = $googlePlacesApiKey !== '' && $googlePlacesApiKey !== 'PASTE_API_KEY_HERE';
?>
<style>
.pac-container{
    border:1px solid rgba(15,23,42,.08);
    border-radius:14px;
    box-shadow:0 20px 45px rgba(15,23,42,.15);
    font-family:inherit;
    margin-top:6px;
    z-index:2000;
}
.pac-item{
    padding:10px 14px;
    font-size:.95rem;
}
.pac-item:hover,
.pac-item-selected{
    background:#f4f9ff;
}
.google-location-status{
    margin-top:8px;
    color:#b45309;
    font-size:.9rem;
}
.location-card{
    padding:16px;
    border:1px solid rgba(15,23,42,.08);
    border-radius:18px;
    background:linear-gradient(180deg,#ffffff 0,#f8fbff 100%);
}
</style>
<script>
(function () {
    const config = {
        apiKey: <?php echo json_encode($googlePlacesApiKey); ?>,
        keyConfigured: <?php echo $googlePlacesKeyConfigured ? 'true' : 'false'; ?>,
        inputId: <?php echo json_encode($googlePlacesInputId); ?>,
        statusId: <?php echo json_encode($googlePlacesStatusId); ?>,
        latitudeId: <?php echo json_encode($googlePlacesLatId); ?>,
        longitudeId: <?php echo json_encode($googlePlacesLngId); ?>,
        formattedAddressId: <?php echo json_encode($googlePlacesAddressId); ?>,
        mapLocationId: <?php echo json_encode($googlePlacesMapLocationId); ?>,
        manualAddressSelector: <?php echo json_encode($googlePlacesManualAddressSelector); ?>,
        country: <?php echo json_encode($googlePlacesCountry); ?>,
        mode: <?php echo json_encode($googlePlacesMode); ?>,
        cityId: <?php echo json_encode($googlePlacesCityId); ?>,
        areaFieldId: <?php echo json_encode($googlePlacesAreaFieldId); ?>,
        areaId: <?php echo json_encode($googlePlacesAreaId); ?>,
        landmarkId: <?php echo json_encode($googlePlacesLandmarkId); ?>,
        unavailableMessage: <?php echo json_encode($googlePlacesUnavailableMessage); ?>
    };
    const debugPrefix = '[PG Google Places]';
    let autocompleteInstance = null;
    let autocompleteReady = false;

    function debug(level, message, extra) {
        if (!window.console || typeof console[level] !== 'function') {
            return;
        }

        if (typeof extra === 'undefined') {
            console[level](debugPrefix + ' ' + message);
            return;
        }

        console[level](debugPrefix + ' ' + message, extra);
    }

    function showStatus(message) {
        const status = document.getElementById(config.statusId);
        if (!status) {
            debug('warn', 'Status container not found for message: ' + message);
            return;
        }

        status.textContent = message;
        status.classList.remove('d-none');
        debug('warn', 'UI fallback shown: ' + message);
    }

    function hideStatus() {
        const status = document.getElementById(config.statusId);
        if (!status) {
            return;
        }

        status.textContent = '';
        status.classList.add('d-none');
    }

    function placesLibraryReady() {
        return !!(window.google && google.maps && google.maps.places && google.maps.places.Autocomplete);
    }

    function getAddressComponent(place, candidates) {
        if (!place || !Array.isArray(place.address_components)) {
            return '';
        }

        for (const candidate of candidates) {
            const match = place.address_components.find(function (component) {
                return Array.isArray(component.types) && component.types.indexOf(candidate) !== -1;
            });

            if (match) {
                return (match.long_name || match.short_name || '').trim();
            }
        }

        return '';
    }

    function setFieldValue(id, value) {
        if (!id) {
            return;
        }

        const field = document.getElementById(id);
        if (field) {
            field.value = value;
        }
    }

    function initializeAutocomplete(source) {
        const input = document.getElementById(config.inputId);
        if (!input) {
            debug('warn', 'Autocomplete input not found. Skipping init.', { inputId: config.inputId, source: source || 'unknown' });
            return;
        }

        if (!placesLibraryReady()) {
            debug('error', 'Google Maps Places library is unavailable.', {
                hasGoogle: !!window.google,
                hasMaps: !!(window.google && google.maps),
                hasPlaces: !!(window.google && google.maps && google.maps.places),
                source: source || 'unknown'
            });
            showStatus(config.unavailableMessage);
            return;
        }

        if (autocompleteReady && autocompleteInstance) {
            debug('debug', 'Autocomplete already initialized.');
            return;
        }

        const form = input.form;
        const latitudeField = document.getElementById(config.latitudeId);
        const longitudeField = document.getElementById(config.longitudeId);
        const formattedAddressField = document.getElementById(config.formattedAddressId);
        const mapLocationField = document.getElementById(config.mapLocationId);
        const manualAddressField = form && config.manualAddressSelector ? form.querySelector(config.manualAddressSelector) : null;

        hideStatus();
        debug('info', 'Initializing Google Places Autocomplete.', {
            source: source || 'unknown',
            inputId: config.inputId,
            country: config.country
        });

        autocompleteInstance = new google.maps.places.Autocomplete(input, {
            types: ['geocode'],
            componentRestrictions: { country: config.country }
        });
        autocompleteReady = true;

        let lastResolvedValue = input.value.trim();

        function clearCoordinatesWhenManualInputChanges() {
            const currentValue = input.value.trim();
            if (currentValue === '' || currentValue === lastResolvedValue) {
                return;
            }

            if (latitudeField) {
                latitudeField.value = '';
            }
            if (longitudeField) {
                longitudeField.value = '';
            }
            if (formattedAddressField) {
                formattedAddressField.value = currentValue;
            }
            if (mapLocationField) {
                mapLocationField.value = currentValue;
            }
            debug('debug', 'Manual location entry detected. Cleared coordinates.', {
                currentValue: currentValue
            });
        }

        input.addEventListener('input', clearCoordinatesWhenManualInputChanges);

        if (form) {
            form.addEventListener('submit', function () {
                const currentValue = input.value.trim();

                if (formattedAddressField && formattedAddressField.value.trim() === '' && currentValue !== '') {
                    formattedAddressField.value = currentValue;
                }

                if (mapLocationField && mapLocationField.value.trim() === '' && currentValue !== '') {
                    mapLocationField.value = currentValue;
                }

                if (manualAddressField && manualAddressField.value.trim() === '' && formattedAddressField && formattedAddressField.value.trim() !== '') {
                    manualAddressField.value = formattedAddressField.value.trim();
                }

                debug('debug', 'Form submit sync completed.', {
                    formattedAddress: formattedAddressField ? formattedAddressField.value : '',
                    latitude: latitudeField ? latitudeField.value : '',
                    longitude: longitudeField ? longitudeField.value : ''
                });
            });
        }

        autocompleteInstance.addListener('place_changed', function () {
            const place = autocompleteInstance.getPlace();
            if (!place || !place.geometry || !place.geometry.location) {
                debug('error', 'Place selected but geometry is missing.', place || null);
                showStatus(config.unavailableMessage);
                return;
            }

            const formattedAddress = (place.formatted_address || input.value || '').trim();
            const latitude = place.geometry.location.lat();
            const longitude = place.geometry.location.lng();
            const city = getAddressComponent(place, [
                'locality',
                'administrative_area_level_3',
                'administrative_area_level_2'
            ]);
            const areaName = getAddressComponent(place, [
                'sublocality_level_1',
                'sublocality',
                'neighborhood',
                'route'
            ]);
            const landmark = getAddressComponent(place, [
                'premise',
                'subpremise',
                'point_of_interest',
                'establishment',
                'route'
            ]);

            lastResolvedValue = formattedAddress;
            input.value = formattedAddress;

            if (latitudeField) {
                latitudeField.value = latitude;
            }
            if (longitudeField) {
                longitudeField.value = longitude;
            }
            if (formattedAddressField) {
                formattedAddressField.value = formattedAddress;
            }
            if (mapLocationField) {
                mapLocationField.value = formattedAddress;
            }
            if (manualAddressField && manualAddressField.value.trim() === '') {
                manualAddressField.value = formattedAddress;
            }
            if (config.mode === 'owner') {
                setFieldValue(config.cityId, city);
                setFieldValue(config.areaFieldId, areaName !== '' ? areaName : city);
                setFieldValue(config.areaId, areaName);
                const landmarkField = config.landmarkId ? document.getElementById(config.landmarkId) : null;
                if (landmarkField && landmarkField.value.trim() === '' && landmark !== '') {
                    landmarkField.value = landmark;
                }
                if (manualAddressField) {
                    manualAddressField.value = formattedAddress;
                }
            }

            hideStatus();
            debug('info', 'Place selected successfully.', {
                formattedAddress: formattedAddress,
                latitude: latitude,
                longitude: longitude,
                city: city,
                areaName: areaName,
                landmark: landmark
            });
        });
    }

    if (!config.keyConfigured) {
        debug('warn', 'Google Maps API key is missing or still set to placeholder.', {
            apiKeyPresent: config.apiKey !== '',
            keyConfigured: config.keyConfigured
        });
        document.addEventListener('DOMContentLoaded', function () {
            showStatus(config.unavailableMessage);
        });
        return;
    }

    window.gm_authFailure = function () {
        debug('error', 'Google Maps authentication failure. Check API key restrictions, Maps JavaScript API, and Places API.');
        showStatus(config.unavailableMessage);
    };

    window.initAutocomplete = function () {
        debug('debug', 'Google Maps callback executed.');
        initializeAutocomplete('callback');
    };

    function bindModalReinit() {
        const input = document.getElementById(config.inputId);
        const modal = input ? input.closest('.modal') : null;
        if (!modal || modal.dataset.googlePlacesBound === '1') {
            return;
        }

        modal.dataset.googlePlacesBound = '1';
        modal.addEventListener('shown.bs.modal', function () {
            debug('debug', 'Bootstrap modal shown. Rechecking autocomplete init.');
            initializeAutocomplete('modal-shown');
        });
    }

    function loadGoogleMapsScript() {
        debug('debug', 'Checking Google Maps script state before load.');

        if (placesLibraryReady()) {
            debug('info', 'Google Maps Places library already available.');
            initializeAutocomplete('already-loaded');
            bindModalReinit();
            return;
        }

        if (window.__pgGoogleMapsScriptLoading) {
            debug('debug', 'Google Maps script is already loading.');
            return;
        }

        window.__pgGoogleMapsScriptLoading = true;

        const existingScript = document.querySelector('script[data-pg-google-places="1"]');
        if (existingScript) {
            debug('debug', 'Existing Google Maps script tag found. Waiting for callback.', existingScript.src);
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(config.apiKey) + '&libraries=places&callback=initAutocomplete&v=weekly';
        script.async = true;
        script.defer = true;
        script.dataset.pgGooglePlaces = '1';
        debug('info', 'Loading Google Maps script.', { src: script.src });
        script.onload = function () {
            debug('debug', 'Google Maps script tag loaded.');
            bindModalReinit();
            window.setTimeout(function () {
                if (!placesLibraryReady()) {
                    debug('error', 'Google Maps script loaded but Places library is still missing. Places API may be disabled.');
                    showStatus(config.unavailableMessage);
                    return;
                }

                initializeAutocomplete('script-onload');
            }, 0);
        };
        script.onerror = function () {
            debug('error', 'Google Maps script failed to load. Check internet connection and API key restrictions.');
            showStatus(config.unavailableMessage);
        };
        document.head.appendChild(script);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            debug('debug', 'DOMContentLoaded received. Starting Google Maps loader.');
            loadGoogleMapsScript();
            bindModalReinit();
        });
    } else {
        debug('debug', 'Document already ready. Starting Google Maps loader immediately.');
        loadGoogleMapsScript();
        bindModalReinit();
    }
})();
</script>
