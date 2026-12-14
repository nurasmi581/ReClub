USE reclub;

ALTER TABLE pengguna
    ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'Aktif' AFTER peran;
