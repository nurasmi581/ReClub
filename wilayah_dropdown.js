document.addEventListener("DOMContentLoaded", function () {
    const form = document.getElementById("formAktivitas");
    if (!form) {
        return;
    }

    const provinsi = document.getElementById("kode_provinsi");
    const kabupaten = document.getElementById("kode_kabupaten");
    const kecamatan = document.getElementById("kode_kecamatan");
    const desa = document.getElementById("kode_desa");
    const pesan = document.getElementById("pesanWilayah");
    const initialCodes = {
        province: provinsi.dataset.initialCode || "",
        regency: kabupaten.dataset.initialCode || "",
        district: kecamatan.dataset.initialCode || "",
        village: desa.dataset.initialCode || ""
    };

    function resetSelect(select, label) {
        select.replaceChildren(new Option(label, ""));
        select.disabled = true;
    }

    async function muatWilayah(select, tingkat, kodeInduk, label, kodeAwal) {
        resetSelect(select, "Memuat " + label.toLowerCase() + "...");
        pesan.textContent = "";

        const parameters = new URLSearchParams({ tingkat: tingkat });
        if (kodeInduk) {
            parameters.set("kode_induk", kodeInduk);
        }

        try {
            const response = await fetch("api_wilayah.php?" + parameters.toString(), {
                headers: { Accept: "application/json" }
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(result.error || "Data wilayah gagal dimuat.");
            }

            resetSelect(select, "Pilih " + label);
            result.data.forEach(function (item) {
                select.add(new Option(item.nama, item.kode));
            });
            select.disabled = result.data.length === 0;
            if (kodeAwal && result.data.some(function (item) {
                return item.kode === kodeAwal;
            })) {
                select.value = kodeAwal;
            }
            if (result.data.length === 0 && tingkat === "Provinsi") {
                pesan.textContent = "Data wilayah belum tersedia. Jalankan impor wilayah terlebih dahulu.";
            }
        } catch (error) {
            resetSelect(select, "Data gagal dimuat");
            pesan.textContent = error.message;
        }
    }

    resetSelect(kabupaten, "Pilih Kabupaten/Kota");
    resetSelect(kecamatan, "Pilih Kecamatan");
    resetSelect(desa, "Pilih Desa/Kelurahan");

    provinsi.addEventListener("change", function () {
        resetSelect(kabupaten, "Pilih Kabupaten/Kota");
        resetSelect(kecamatan, "Pilih Kecamatan");
        resetSelect(desa, "Pilih Desa/Kelurahan");
        if (provinsi.value) {
            muatWilayah(kabupaten, "Kabupaten/Kota", provinsi.value, "Kabupaten/Kota");
        }
    });

    kabupaten.addEventListener("change", function () {
        resetSelect(kecamatan, "Pilih Kecamatan");
        resetSelect(desa, "Pilih Desa/Kelurahan");
        if (kabupaten.value) {
            muatWilayah(kecamatan, "Kecamatan", kabupaten.value, "Kecamatan");
        }
    });

    kecamatan.addEventListener("change", function () {
        resetSelect(desa, "Pilih Desa/Kelurahan");
        if (kecamatan.value) {
            muatWilayah(desa, "Desa/Kelurahan", kecamatan.value, "Desa/Kelurahan");
        }
    });

    async function muatWilayahAwal() {
        await muatWilayah(
            provinsi,
            "Provinsi",
            "",
            "Provinsi",
            initialCodes.province
        );
        if (!provinsi.value) {
            return;
        }

        await muatWilayah(
            kabupaten,
            "Kabupaten/Kota",
            provinsi.value,
            "Kabupaten/Kota",
            initialCodes.regency
        );
        if (!kabupaten.value) {
            return;
        }

        await muatWilayah(
            kecamatan,
            "Kecamatan",
            kabupaten.value,
            "Kecamatan",
            initialCodes.district
        );
        if (!kecamatan.value) {
            return;
        }

        await muatWilayah(
            desa,
            "Desa/Kelurahan",
            kecamatan.value,
            "Desa/Kelurahan",
            initialCodes.village
        );
    }

    muatWilayahAwal();
});
