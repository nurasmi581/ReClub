USE reclub;

RENAME TABLE
    users TO pengguna,
    reclub_activities TO aktivitas,
    reclub_participants TO peserta_aktivitas;

ALTER TABLE pengguna
    DROP INDEX uq_reclub_username,
    CHANGE id id_pengguna INT UNSIGNED NOT NULL AUTO_INCREMENT,
    CHANGE username nama_pengguna VARCHAR(100) NOT NULL,
    CHANGE password kata_sandi VARCHAR(255) NOT NULL,
    CHANGE role peran VARCHAR(20) NOT NULL DEFAULT 'Pengguna',
    CHANGE created_at dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD UNIQUE KEY unik_nama_pengguna (nama_pengguna);

UPDATE pengguna SET peran = 'Pengguna' WHERE peran = 'User';
UPDATE pengguna SET peran = 'Administrator' WHERE peran = 'Admin';

ALTER TABLE aktivitas
    DROP INDEX idx_reclub_host,
    DROP INDEX idx_reclub_sport,
    DROP INDEX idx_reclub_date,
    CHANGE id id_aktivitas INT UNSIGNED NOT NULL AUTO_INCREMENT,
    CHANGE host_user_id id_host INT UNSIGNED NOT NULL,
    CHANGE title judul VARCHAR(150) NOT NULL,
    CHANGE sport olahraga VARCHAR(50) NOT NULL,
    CHANGE description deskripsi TEXT NOT NULL,
    CHANGE location_name lokasi VARCHAR(180) NOT NULL,
    CHANGE latitude lintang DECIMAL(10,7) NULL,
    CHANGE longitude bujur DECIMAL(10,7) NULL,
    CHANGE activity_date tanggal_aktivitas DATE NOT NULL,
    CHANGE start_time waktu_mulai TIME NOT NULL,
    CHANGE end_time waktu_selesai TIME NOT NULL,
    CHANGE max_participants kapasitas_peserta INT UNSIGNED NOT NULL DEFAULT 20,
    CHANGE level tingkat VARCHAR(30) NOT NULL DEFAULT 'Semua tingkat',
    CHANGE created_at dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD INDEX idx_aktivitas_host (id_host),
    ADD INDEX idx_aktivitas_olahraga (olahraga),
    ADD INDEX idx_aktivitas_tanggal (tanggal_aktivitas);

ALTER TABLE peserta_aktivitas
    DROP INDEX uq_reclub_activity_user,
    DROP INDEX idx_reclub_participant_user,
    CHANGE id id_peserta INT UNSIGNED NOT NULL AUTO_INCREMENT,
    CHANGE activity_id id_aktivitas INT UNSIGNED NOT NULL,
    CHANGE user_id id_pengguna INT UNSIGNED NOT NULL,
    CHANGE joined_at waktu_bergabung TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD UNIQUE KEY unik_peserta_aktivitas (id_aktivitas, id_pengguna),
    ADD INDEX idx_peserta_pengguna (id_pengguna);

UPDATE aktivitas SET olahraga = 'Bulu Tangkis' WHERE olahraga = 'Badminton';
UPDATE aktivitas SET olahraga = 'Gimnasium' WHERE olahraga = 'Gym';
UPDATE aktivitas SET tingkat = 'Semua tingkat' WHERE tingkat = 'Semua level';
