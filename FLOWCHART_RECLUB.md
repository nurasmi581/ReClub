# Flowchart Aplikasi ReClub

Dokumentasi ini merangkum alur yang tersedia pada kode PHP, JavaScript, CSS, dan skema database ReClub di repositori ini. Diagram menggunakan simbol keputusan Mermaid (`{}`) untuk percabangan. CSS mengatur tampilan dan responsivitas; keputusan bisnis berada terutama di PHP.

## 1. Flowchart utama aplikasi

```mermaid
flowchart TD
    A([Mulai]) --> B["Pengguna membuka aplikasi index.php"]
    B --> C{"Sesi user_id tersedia?"}
    C -- Ya --> D{"Sesi merujuk ke akun Aktif di reclub.php?"}
    C -- Tidak --> E{"Pilih registrasi atau login?"}
    E -- Registrasi --> F["Buka daftar_reclub.php"]
    F --> G["Kirim username dan password"]
    G --> H{"Token CSRF valid?"}
    H -- Tidak --> H1["Tolak permintaan dengan respons 403"]
    H -- Ya --> H2{"Username dan password valid?"}
    H2 -- Tidak --> H3["Tampilkan kesalahan registrasi"]
    H3 --> F
    H2 -- Ya --> I["Hash password dan simpan akun"]
    I --> J{"Registrasi berhasil?"}
    J -- Tidak --> J1["Tampilkan gagal atau username sudah digunakan"]
    J1 --> F
    J -- Ya --> K["Akun dibuat dan lanjut ke login_reclub.php"]
    E -- Login --> L["Buka login_reclub.php"]
    K --> L
    L --> M["Kirim kredensial"]
    M --> N{"Token CSRF valid?"}
    N -- Tidak --> N1["Tolak permintaan dengan respons 403"]
    N -- Ya --> N2{"Username dan password terisi?"}
    N2 -- Tidak --> N3["Tampilkan kesalahan input login"]
    N3 --> L
    N2 -- Ya --> O["Periksa throttle melalui reclub_login_security.php"]
    O --> O1{"Batas percobaan mengizinkan?"}
    O1 -- Tidak --> O2["Tampilkan HTTP 429 dan minta coba lagi"]
    O2 --> L
    O1 -- Ya --> O3["Autentikasi melalui reclub_lib.php"]
    O3 --> P{"Kredensial cocok?"}
    P -- Tidak --> P1["Catat kegagalan dan tampilkan pesan login"]
    P1 --> L
    P -- Ya --> Q{"Akun berstatus Aktif?"}
    D -- Tidak --> Q1["Hapus sesi tidak aktif dan arahkan ke login"]
    D -- Ya --> S
    Q1 --> L
    Q -- Tidak --> Q2["Tolak login akun tidak Aktif"]
    Q2 --> L
    Q -- Ya --> R["Regenerasi ID sesi dan simpan user_id serta username"]
    R --> S{"Peran akun Administrator?"}
    S -- Ya --> T["Dashboard Administrator admin_reclub.php"]
    S -- Tidak --> U{"Pengguna memiliki aktivitas sebagai Host?"}
    U -- Ya --> V["Dashboard Host dashboard_host.php"]
    U -- Tidak --> W["Dashboard Pengguna reclub.php"]
    T --> X{"Pilih proses di dashboard"}
    V --> X
    W --> X
    X -- Cari aktivitas --> Y["Cari aktivitas Aktif di reclub.php"]
    Y --> Z{"Aktivitas ditemukan?"}
    Z -- Tidak --> Z1["Tampilkan hasil kosong atau ubah filter"]
    Z1 --> Y
    Z -- Ya --> AA{"Pengguna mengajukan gabung?"}
    AA -- Tidak --> X
    AA -- Ya --> AB["Kirim permintaan melalui join_reclub.php"]
    AB --> AC{"Aktivitas valid dan pengajuan dapat diproses?"}
    AC -- Tidak --> AC1["Tampilkan alasan gagal dan kembali ke reclub.php"]
    AC1 --> X
    AC -- Ya --> AD["Simpan peserta berstatus Menunggu"]
    AD --> AE["Simpan permintaan dan notifikasi dalam satu transaksi"]
    AE --> AE1{"Transaksi berhasil?"}
    AE1 -- Tidak --> AE2["Rollback dan tampilkan pesan gagal"]
    AE2 --> X
    AE1 -- Ya --> AE3["Notifikasi permintaan muncul untuk Host dan pemohon"]
    AE3 --> AF["Host meninjau permintaan di dashboard_host.php"]
    AF --> AG{"Host menerima peserta?"}
    AG -- Ya --> AH{"Aktivitas Aktif dan kapasitas tersedia?"}
    AH -- Tidak --> AH1["Tolak keputusan dan pertahankan permintaan"]
    AH1 --> AF
    AH -- Ya --> AI["Terima peserta melalui proses_peserta.php"]
    AG -- Tidak --> AJ["Tolak peserta melalui proses_peserta.php"]
    AI --> AK["Perbarui status dan simpan notifikasi keputusan dalam transaksi"]
    AJ --> AK
    AK --> AK1{"Transaksi keputusan berhasil?"}
    AK1 -- Tidak --> AK2["Rollback dan tampilkan pesan gagal"]
    AK2 --> V
    AK1 -- Ya --> AK3["Kirim notifikasi keputusan kepada peserta"]
    AK3 --> X
    X -- Buat aktivitas --> AL["Buka buat_aktivitas.php"]
    AL --> AM{"Data aktivitas, kategori, wilayah, dan koordinat valid?"}
    AM -- Tidak --> AM1["Tampilkan kesalahan dan perbaiki formulir"]
    AM1 --> AL
    AM -- Ya --> AN["Simpan aktivitas dengan Host dari sesi"]
    AN --> AO{"Penyimpanan berhasil?"}
    AO -- Tidak --> AO1["Rollback dan tampilkan pesan gagal"]
    AO1 --> AL
    AO -- Ya --> AP["Aktivitas Aktif muncul di reclub.php"]
    AP --> W
    X -- Kelola pengguna atau kategori --> BA{"Peran akun Administrator?"}
    BA -- Tidak --> BB["Arahkan kembali ke reclub.php"]
    BB --> W
    BA -- Ya --> BC["Kelola pengguna dan kategori di admin_reclub.php"]
    BC --> T
    X -- Lihat notifikasi --> AR["Tampilkan notifikasi di reclub.php"]
    AR --> AS{"Tandai notifikasi sudah dibaca?"}
    AS -- Ya --> AT["Proses baca_notifikasi.php"]
    AS -- Tidak --> X
    AT --> X
    X -- Logout --> AU["Kirim POST ke logout_reclub.php"]
    AU --> AV{"Token CSRF valid?"}
    AV -- Tidak --> AV1["Tolak logout dan tampilkan respons 403"]
    AV1 --> X
    AV -- Ya --> AW["Hapus sesi dan arahkan ke login_reclub.php"]
    AW --> AX([Selesai])
```

`index.php` hanya mengarahkan pengguna berdasarkan keberadaan `user_id` di sesi; pemeriksaan bahwa sesi masih merujuk ke akun aktif dilakukan pada halaman yang memanggil `reclub_require_login()` dari `reclub_lib.php`. Peran Host bukan nilai peran tersendiri dalam skema: dashboard Host menampilkan aktivitas yang dibuat oleh akun tersebut.

## 2. Flowchart registrasi dan login

```mermaid
flowchart TD
    A([Mulai]) --> B{Pilih proses?}
    B -- Registrasi --> C[GET daftar_reclub.php]
    C --> D[POST username dan password]
    D --> E{Token CSRF valid?}
    E -- Tidak --> E1[403: permintaan ditolak]
    E -- Ya --> F{Username terisi dan password valid?}
    F -- Tidak --> F1[Tampilkan kesalahan validasi]
    F1 --> C
    F -- Ya --> G[Hash password lalu INSERT pengguna]
    G --> H{Simpan berhasil?}
    H -- Tidak, username duplikat --> H1[Tampilkan pesan username sudah digunakan]
    H -- Tidak, kesalahan DB --> H2[Tampilkan akun gagal dibuat]
    H1 --> C
    H2 --> C
    H -- Ya --> I[Akun berhasil dibuat, arahkan pengguna ke login]
    I --> J[login_reclub.php]
    B -- Login --> J
    J --> K[POST username dan password]
    K --> L{Token CSRF valid?}
    L -- Tidak --> L1[403: permintaan ditolak]
    L -- Ya --> M{Input username dan password terisi?}
    M -- Tidak --> M1[Tampilkan username atau password salah]
    M1 --> J
    M -- Ya --> N[reclub_login_security.php: reservasi throttle]
    N --> O{Batas percobaan mengizinkan?}
    O -- Tidak --> O1[HTTP 429 dan pesan login gagal]
    O -- Ya --> P[reclub_lib.php: cari akun dan verifikasi hash]
    P --> Q{Autentikasi selesai tanpa kesalahan sistem?}
    Q -- Tidak --> Q1[Batalkan reservasi bila aktif, catat error, dan tampilkan pesan coba lagi]
    Q1 --> J
    Q -- Ya --> R{Password cocok dan status akun Aktif?}
    R -- Tidak --> R1[Catat percobaan gagal pada throttle]
    R1 --> R2[Tampilkan username atau password salah]
    R2 --> J
    R -- Ya --> S[Selesaikan reservasi throttle sebagai berhasil]
    S --> T[Regenerasi ID sesi dan simpan user_id serta username]
    T --> U[reclub.php]
    N -- Kesalahan throttle --> V[Catat kesalahan dan tampilkan pesan coba lagi]
    V --> J
```

Validasi registrasi mensyaratkan password minimal 8 karakter; batas byte maksimum mengikuti algoritme hash yang digunakan (72 byte untuk bcrypt). Throttle login menyimpan status percobaan di penyimpanan lokal privat, dan membatasi berdasarkan alamat IP serta identitas login. Token CSRF yang tidak valid menghasilkan respons 403.

## 3. Flowchart pengguna mencari dan bergabung dengan aktivitas

```mermaid
flowchart TD
    A([Pengguna masuk]) --> B[reclub.php: ambil aktivitas berstatus Aktif]
    B --> C{Ada filter pencarian?}
    C -- Ya --> D[Filter judul atau lokasi dengan q, olahraga dengan sport, atau kategori]
    C -- Tidak --> E[Tampilkan daftar aktivitas aktif]
    D --> E
    E --> F{Ada hasil?}
    F -- Tidak --> F1[Tampilkan pesan tidak ada aktivitas yang cocok]
    F -- Ya --> G[Pilih kartu aktivitas]
    G --> H{Pilih aksi?}
    H -- Cari lagi --> B
    H -- Petunjuk arah --> H1[Buka Google Maps dengan koordinat atau nama lokasi]
    H -- Gabung --> I[POST join_reclub.php]
    I --> J{Sesi aktif, metode POST, dan CSRF valid?}
    J -- Tidak --> J1[Ditolak: login atau token tidak valid]
    J -- Ya --> K{ID aktivitas valid?}
    K -- Tidak --> K1[Kembali ke reclub.php]
    K -- Ya --> L[Mulai transaksi dan kunci data aktivitas]
    L --> M{Aktivitas ada dan berstatus Aktif?}
    M -- Tidak --> M1[Batalkan transaksi dan tampilkan pesan gagal]
    M -- Ya --> N{Pengguna adalah Host aktivitas?}
    N -- Ya --> N1[Batalkan: Host tidak mengajukan gabung ke aktivitas sendiri]
    N -- Tidak --> O{Status peserta sebelumnya?}
    O -- Menunggu --> O1[Batalkan: permintaan masih menunggu]
    O -- Diterima --> O2[Batalkan: pengguna sudah diterima]
    O -- Ditolak --> O3[Ubah status menjadi Menunggu]
    O -- Belum pernah meminta --> O4[Tambah peserta berstatus Menunggu]
    O3 --> P[Buat notifikasi untuk Host dan pemohon]
    O4 --> P
    P --> Q{Transaksi berhasil?}
    Q -- Tidak --> Q1[Rollback dan tampilkan pesan gagal]
    Q -- Ya --> Q2[Commit dan tampilkan konfirmasi menunggu persetujuan]
    M1 --> R[Kembali ke reclub.php]
    N1 --> R
    O1 --> R
    O2 --> R
    Q1 --> R
    Q2 --> R
    F1 --> B
    H1 --> G
```

Pencarian teks pada `reclub.php` mencocokkan judul aktivitas atau lokasi; penyaringan olahraga dan kategori menggunakan kecocokan nilai yang dipilih. Daftar hasil hanya memuat aktivitas berstatus `Aktif`. Permintaan bergabung memerlukan persetujuan Host dan dicatat dengan status `Menunggu`.

## 4. Flowchart Host membuat aktivitas dan mengelola peserta

```mermaid
flowchart TD
    A([Host: pengguna yang sudah login]) --> B[dashboard_host.php atau pengenalan_host.php]
    B --> C{Pilih tindakan?}
    C -- Buat aktivitas --> D[buat_aktivitas.php]
    C -- Tinjau permintaan atau peserta --> E[kelola_peserta.php?id]
    D --> F{Kirim formulir dengan token CSRF valid?}
    F -- Tidak --> F1[403: permintaan ditolak]
    F -- Ya --> G[Pilih kategori aktif, wilayah, lokasi peta, jadwal, tingkat, kapasitas]
    G --> H{Input valid dan lokasi lengkap?}
    H -- Tidak --> H1[Tampilkan pesan kesalahan pada formulir]
    H1 --> D
    H -- Ya --> I[Periksa kembali kategori aktif dan hubungan kode wilayah]
    I --> J{Kategori dan wilayah masih sesuai?}
    J -- Tidak --> J1[Batalkan proses dan tampilkan pesan gagal]
    J -- Ya --> K[Transaksi: INSERT aktivitas dengan id_host dari sesi]
    K --> L{Penyimpanan berhasil?}
    L -- Tidak --> L1[Rollback, catat kesalahan, dan tampilkan pesan gagal]
    L -- Ya --> L2[Commit dan arahkan ke reclub.php]
    E --> M{ID valid dan aktivitas milik pengguna ini?}
    M -- Tidak --> M1[Tampilkan bahwa aktivitas tidak ditemukan atau bukan milik Host]
    M -- Ya --> N[Tampilkan peserta dan ringkasan status]
    N --> O{Ada permintaan berstatus Menunggu?}
    O -- Tidak --> O1[Tampilkan daftar kosong atau riwayat peserta]
    O -- Ya --> P[Pilih Terima atau Tolak melalui POST proses_peserta.php]
    P --> Q{Login, POST, CSRF, dan data tindakan valid?}
    Q -- Tidak --> Q1[Tolak tindakan]
    Q -- Ya --> R[Transaksi: kunci aktivitas dan pastikan milik Host]
    R --> S{Permintaan masih Menunggu dan bukan akun Host?}
    S -- Tidak --> S1[Rollback dan tampilkan pesan kesalahan]
    S -- Ya --> T{Tindakan Terima?}
    T -- Ya --> U{Aktivitas Aktif dan kapasitas belum penuh?}
    U -- Tidak --> U1[Rollback: tidak dapat menerima peserta]
    U -- Ya --> V[Ubah status peserta menjadi Diterima]
    T -- Tidak, Tolak --> W[Ubah status peserta menjadi Ditolak]
    V --> X[Buat notifikasi hasil keputusan untuk peserta]
    W --> X
    X --> Y{Transaksi berhasil?}
    Y -- Tidak --> Y1[Rollback dan tampilkan pesan gagal]
    Y -- Ya --> Y2[Commit dan kembali ke kelola_peserta.php]
    L1 --> D
    J1 --> D
    L2 --> Z([Selesai])
    M1 --> Z
    O1 --> Z
    Q1 --> E
    S1 --> E
    U1 --> E
    Y1 --> E
    Y2 --> E
```

`dashboard_host.php` membatasi daftar aktivitas dan permintaan pada `id_host` milik sesi serta menautkan pengelolaan ke `kelola_peserta.php`. Pemilih wilayah menggunakan `wilayah_dropdown.js` dan `api_wilayah.php`; pemilih peta serta pencarian tempat menggunakan `buat_aktivitas_peta.js`, Leaflet, OpenStreetMap, dan Nominatim. Jika pencarian tempat/peta eksternal gagal, koordinat tetap harus valid untuk menyimpan aktivitas.

## 5. Flowchart Administrator mengelola pengguna dan kategori

```mermaid
flowchart TD
    A([Administrator membuka admin_reclub.php]) --> B{Login aktif dan peran Administrator?}
    B -- Tidak --> B1[Arahkan kembali ke reclub.php]
    B -- Ya --> C[Muat ringkasan dan daftar admin]
    C --> D{Pilih bagian?}
    D -- Pengguna --> E[Cari pengguna atau pilih tambah/edit/status]
    D -- Kategori --> F[Cari kategori atau pilih tambah/edit/status]
    D -- Bagian ringkasan lain --> G[Tampilkan aktivitas, lokasi, laporan, dan ulasan terbaru]
    E --> H[POST dengan token CSRF admin]
    F --> H
    H --> I{Token CSRF valid?}
    I -- Tidak --> I1[403: permintaan ditolak]
    I -- Ya --> J{Tindakan pengguna atau kategori?}
    J -- Tambah pengguna --> K{Username, password, konfirmasi, dan peran valid?}
    K -- Tidak --> K1[Redirect dengan pesan validasi]
    K -- Ya --> K2[Hash password dan INSERT pengguna]
    K2 --> K3{Username unik dan transaksi berhasil?}
    K3 -- Ya --> K4[Redirect dengan pesan berhasil]
    K3 -- Tidak --> K5[Rollback atau tampilkan pesan duplikat/gagal]
    J -- Edit pengguna --> L{Data valid dan aturan Administrator terpenuhi?}
    L -- Tidak --> L1[Redirect dengan pesan gagal]
    L -- Ya --> L2[UPDATE username dan peran; password opsional]
    L2 --> L3{Simpan berhasil?}
    L3 -- Ya --> L4[Commit dan redirect dengan pesan berhasil]
    L3 -- Tidak --> L5[Rollback dan tampilkan pesan gagal]
    J -- Ubah status pengguna --> M{Status valid dan bukan upaya menonaktifkan diri atau Admin aktif terakhir?}
    M -- Tidak --> M1[Redirect dengan pesan gagal]
    M -- Ya --> M2[UPDATE status pengguna]
    M2 --> M3{Simpan berhasil?}
    M3 -- Ya --> M4[Commit dan redirect dengan pesan berhasil]
    M3 -- Tidak --> M5[Rollback dan tampilkan pesan gagal]
    J -- Tambah kategori --> N{Nama kategori valid dan belum digunakan?}
    N -- Tidak --> N1[Redirect dengan pesan gagal]
    N -- Ya --> N2[INSERT kategori berstatus Aktif]
    N2 --> N3{Simpan berhasil?}
    N3 -- Ya --> N4[Redirect dengan pesan berhasil]
    N3 -- Tidak --> N5[Tampilkan duplikat atau kegagalan DB]
    J -- Edit kategori --> O{Kategori ditemukan dan data valid?}
    O -- Tidak --> O1[Rollback dan redirect dengan pesan gagal]
    O -- Ya --> O2[UPDATE kategori; jika nama berubah, sinkronkan olahraga aktivitas]
    O2 --> O3{Transaksi berhasil?}
    O3 -- Ya --> O4[Commit dan redirect dengan pesan berhasil]
    O3 -- Tidak --> O5[Rollback seluruh perubahan]
    J -- Aktifkan atau nonaktifkan kategori --> P{Kategori dan status target valid?}
    P -- Tidak --> P1[Rollback dan redirect dengan pesan gagal]
    P -- Ya --> P2[UPDATE status kategori]
    P2 --> P3{Simpan berhasil?}
    P3 -- Ya --> P4[Commit dan redirect dengan pesan berhasil]
    P3 -- Tidak --> P5[Rollback dan tampilkan pesan gagal]
    J -- Tindakan tidak dikenal --> Q[HTTP 400]
    K4 --> C
    K5 --> C
    K1 --> C
    L1 --> C
    L4 --> C
    L5 --> C
    M1 --> C
    M4 --> C
    M5 --> C
    N1 --> C
    N4 --> C
    N5 --> C
    O1 --> C
    O4 --> C
    O5 --> C
    P1 --> C
    P4 --> C
    P5 --> C
```

Panel admin mengimplementasikan tambah, edit, dan pengaktifan/nonaktifkan pengguna serta kategori. Pengubahan peran/status melindungi akun Administrator yang sedang digunakan dan Administrator aktif terakhir. Daftar aktivitas, lokasi, laporan, dan ulasan di halaman ini merupakan ringkasan baca-saja.

## Ringkasan struktur database

Skema utama berada di `reclub_schema.sql` dan pembuatan tabel juga tersedia di `reclub_lib.php` melalui `reclub_ensure_schema()`.

- `pengguna`: kredensial, peran (`Pengguna` atau `Administrator`), dan status akun.
- `kategori_olahraga` dan `lokasi_tempat`: kategori aktivitas serta hierarki wilayah Indonesia.
- `aktivitas`: Host, kategori/lokasi, jadwal, kapasitas, tingkat, koordinat, dan status.
- `peserta_aktivitas`: relasi pengguna-aktivitas yang unik per pasangan dan status `Menunggu`, `Diterima`, atau `Ditolak`.
- `notifikasi`: penerima, isi, jenis, status baca, dan waktu pembuatan.
- `laporan`, `pesan`, dan `ulasan`: tabel tersedia di skema. Alur aplikasinya belum semuanya terimplementasi, seperti dijelaskan di bawah.

## 6. Flowchart notifikasi

```mermaid
flowchart TD
    A([Pemicu notifikasi]) --> B{Peristiwa apa?}
    B -- Pengguna mengajukan gabung --> C[join_reclub.php]
    C --> D[Buat notifikasi permintaan untuk Host]
    C --> E[Buat notifikasi status permohonan untuk pengguna]
    D --> F[Commit bersama data peserta]
    E --> F
    B -- Host menerima atau menolak peserta --> G[proses_peserta.php]
    G --> H[Buat notifikasi keputusan untuk peserta]
    H --> I[Commit bersama perubahan status peserta]
    F --> J{Transaksi sukses?}
    I --> J
    J -- Tidak --> K[Rollback data dan notifikasi]
    J -- Ya --> L[Notifikasi tersimpan di tabel notifikasi]
    L --> M[reclub.php: hitung belum dibaca dan tampilkan 10 terbaru]
    L --> N[dashboard_host.php: tampilkan 5 terbaru]
    M --> O{Pengguna memilih Tandai sudah dibaca?}
    O -- Tidak --> P[Tetap tampil sesuai status]
    O -- Ya --> Q[POST baca_notifikasi.php]
    Q --> R{Login aktif, POST, CSRF valid, dan notifikasi milik pengguna belum dibaca?}
    R -- Tidak --> S[Tampilkan pesan gagal atau tolak permintaan]
    R -- Ya --> T[UPDATE status menjadi Sudah Dibaca]
    T --> U{Baris berhasil diperbarui?}
    U -- Ya --> V[Redirect ke reclub.php bagian pemberitahuan]
    U -- Tidak --> S
    N --> W[Hanya ditampilkan; tidak ada aksi baca dari dashboard Host]
```

Notifikasi yang dibuat oleh alur gabung dan keputusan peserta disimpan dalam transaksi yang sama dengan perubahan peserta. Tampilan notifikasi berada di halaman dashboard; berkas yang diperiksa tidak menunjukkan pengiriman melalui email atau push notification.

## Fitur yang belum diimplementasikan atau belum memiliki alur input

- Tabel `laporan` ada di `reclub_schema.sql` dan admin menampilkan laporan terbaru, tetapi tidak ditemukan formulir/alur untuk membuat atau memoderasi laporan.
- Tabel `pesan` tersedia di skema database, tetapi tidak ditemukan alur kirim atau baca pesan di halaman PHP yang tersedia.
- Tabel `ulasan` tersedia dan admin menampilkan beberapa ulasan terakhir, tetapi tidak ditemukan proses untuk mengirim atau mengelola ulasan.
- Aktivitas dapat dibuat, dicari, dan peserta dapat dikelola; alur edit atau hapus aktivitas tidak ditemukan.
- Bagian profil menampilkan username dan aksi keluar; pengubahan profil mandiri tidak tersedia.
- Pengguna dan kategori dapat ditambahkan, diedit, atau dinonaktifkan/diaktifkan melalui admin; penghapusan permanen tidak tersedia.

## File yang terkait

- Alur sesi, autentikasi, dan koneksi: `index.php`, `login_reclub.php`, `daftar_reclub.php`, `logout_reclub.php`, `reclub_session.php`, `reclub_lib.php`, `reclub_csrf.php`, `reclub_login_security.php`, `koneksi.php`.
- Jelajah aktivitas dan pengajuan peserta: `reclub.php`, `join_reclub.php`.
- Host: `pengenalan_host.php`, `dashboard_host.php`, `buat_aktivitas.php`, `kelola_peserta.php`, `proses_peserta.php`.
- Wilayah dan peta: `api_wilayah.php`, `impor_wilayah.php`, `wilayah_dropdown.js`, `buat_aktivitas_peta.js`, `buat_aktivitas_peta.css`.
- Admin dan notifikasi: `admin_reclub.php`, `admin_reclub.css`, `baca_notifikasi.php`.
- Skema: `reclub_schema.sql`, `migrasi_bahasa_indonesia.sql`, `migrasi_status_pengguna.sql`.
- Gaya halaman utama: `reclub.css`; login dan beberapa halaman Host memakai gaya yang ditulis langsung di file PHP.