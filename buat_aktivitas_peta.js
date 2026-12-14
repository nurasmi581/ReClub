document.addEventListener("DOMContentLoaded", function () {
    const mapElement = document.getElementById("activityLocationMap");
    const latitudeInput = document.getElementById("activityLatitude");
    const longitudeInput = document.getElementById("activityLongitude");
    const status = document.getElementById("activityLocationStatus");
    const error = document.getElementById("activityLocationError");
    const searchContainer = document.getElementById("activityLocationSearch");
    const searchInput = document.getElementById("activityLocationQuery");
    const searchButton = document.getElementById("activityLocationSearchButton");
    const results = document.getElementById("activityLocationResults");

    if (
        !mapElement ||
        !latitudeInput ||
        !longitudeInput ||
        !status ||
        !error ||
        !searchContainer ||
        !searchInput ||
        !searchButton ||
        !results
    ) {
        return;
    }

    if (typeof L === "undefined") {
        error.textContent = "Peta tidak dapat dimuat. Periksa koneksi internet, lalu muat ulang halaman.";
        console.error("Leaflet gagal dimuat; pemilih lokasi tidak dapat diinisialisasi.");
        return;
    }

    const defaultCenter = [-2.5, 118];
    const initialLatitude = Number(latitudeInput.value);
    const initialLongitude = Number(longitudeInput.value);
    const hasInitialCoordinates =
        latitudeInput.value !== "" &&
        longitudeInput.value !== "" &&
        Number.isFinite(initialLatitude) &&
        Number.isFinite(initialLongitude) &&
        initialLatitude >= -90 &&
        initialLatitude <= 90 &&
        initialLongitude >= -180 &&
        initialLongitude <= 180;
    const initialCenter = hasInitialCoordinates
        ? [initialLatitude, initialLongitude]
        : defaultCenter;
    const map = L.map(mapElement, {
        scrollWheelZoom: false
    }).setView(initialCenter, hasInitialCoordinates ? 15 : 5);
    const tileLayer = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors'
    }).addTo(map);
    let marker = null;
    let lastSearchTime = 0;

    function updateCoordinates(location) {
        latitudeInput.value = location.lat.toFixed(7);
        longitudeInput.value = location.lng.toFixed(7);
        status.textContent =
            "Koordinat terpilih: lintang " +
            latitudeInput.value +
            ", bujur " +
            longitudeInput.value +
            ".";
        error.textContent = "";
    }

    function placeMarker(location) {
        if (marker) {
            marker.setLatLng(location);
        } else {
            marker = L.marker(location, {
                draggable: true,
                autoPan: true
            }).addTo(map);
            marker.on("dragend", function (event) {
                updateCoordinates(event.target.getLatLng());
            });
        }

        updateCoordinates(location);
    }

    function showResults(places) {
        results.replaceChildren();

        places.forEach(function (place) {
            const latitude = Number(place.lat);
            const longitude = Number(place.lon);
            if (
                !Number.isFinite(latitude) ||
                !Number.isFinite(longitude) ||
                latitude < -90 ||
                latitude > 90 ||
                longitude < -180 ||
                longitude > 180
            ) {
                return;
            }

            const button = document.createElement("button");
            button.className = "activity-location-result";
            button.type = "button";
            button.textContent = place.display_name || "Lokasi tanpa nama";
            button.addEventListener("click", function () {
                const location = L.latLng(latitude, longitude);
                map.flyTo(location, 16);
                placeMarker(location);
                status.textContent = "Lokasi terpilih: " + place.display_name;
                results.replaceChildren();
            });
            results.appendChild(button);
        });
    }

    async function searchLocations() {
        if (searchButton.disabled) {
            return;
        }

        const query = searchInput.value.trim();
        if (query.length < 2) {
            error.textContent = "Masukkan minimal 2 karakter untuk mencari lokasi.";
            return;
        }

        const waitTime = Math.max(0, 1000 - (Date.now() - lastSearchTime));
        searchButton.disabled = true;
        searchButton.textContent = "Mencari...";
        error.textContent = "";
        status.textContent = "Sedang mencari lapangan atau tempat...";
        results.replaceChildren();

        try {
            if (waitTime > 0) {
                await new Promise(function (resolve) {
                    window.setTimeout(resolve, waitTime);
                });
            }

            lastSearchTime = Date.now();
            const searchUrl = new URL("https://nominatim.openstreetmap.org/search");
            searchUrl.search = new URLSearchParams({
                q: query,
                format: "jsonv2",
                limit: "5",
                countrycodes: "id",
                "accept-language": "id"
            }).toString();
            const response = await fetch(searchUrl.toString(), {
                headers: {
                    "Accept": "application/json"
                }
            });
            if (!response.ok) {
                throw new Error("Layanan pencarian mengembalikan status " + response.status + ".");
            }

            const places = await response.json();
            if (!Array.isArray(places)) {
                throw new Error("Format hasil pencarian tidak valid.");
            }

            showResults(places);
            if (results.childElementCount === 0) {
                status.textContent = "Lokasi tidak ditemukan. Coba kata kunci lain atau pilih titik langsung pada peta.";
            } else {
                status.textContent = "Pilih hasil pencarian untuk menempatkan penanda pada peta.";
            }
        } catch (searchError) {
            error.textContent = "Pencarian lokasi gagal. Periksa koneksi internet, lalu coba lagi.";
            console.error("Pencarian lokasi aktivitas gagal:", searchError);
        } finally {
            searchButton.disabled = false;
            searchButton.textContent = "Cari";
        }
    }

    searchButton.addEventListener("click", searchLocations);
    searchInput.addEventListener("keydown", function (event) {
        if (event.key === "Enter") {
            event.preventDefault();
            searchLocations();
        }
    });

    if (hasInitialCoordinates) {
        placeMarker({
            lat: initialLatitude,
            lng: initialLongitude
        });
    }

    map.on("click", function (event) {
        if (map.getZoom() < 14) {
            map.setView(event.latlng, 14);
        }
        placeMarker(event.latlng);
    });

    tileLayer.on("tileerror", function () {
        error.textContent =
            "Sebagian peta gagal dimuat. Periksa koneksi internet atau coba muat ulang halaman.";
    });

    window.addEventListener("resize", function () {
        map.invalidateSize();
    });
    window.setTimeout(function () {
        map.invalidateSize();
    }, 0);
});
