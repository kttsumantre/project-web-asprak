-- Migrasi Standar Penamaan Repo GitHub Organisasi (simlab-informatika)
-- Format baru: <ta>-<singkatan_matkul>-<modul>-<nim>-<NamaPascalCase>
-- Contoh     : 20262-pemweb-tugas2-230101002-KetutSumantre

-- 1. Tambahkan kolom singkatan_repo setelah kolom name (MySQL / MariaDB)
ALTER TABLE courses
    ADD COLUMN singkatan_repo VARCHAR(20) NULL UNIQUE AFTER name;

-- 2. Backfill / pengisian awal mata kuliah umum secara aman (hanya jika masih NULL)
--    Gunakan pengecekan NOT EXISTS agar tidak gagal karena constraint UNIQUE.
UPDATE courses SET singkatan_repo = 'pemweb'
WHERE singkatan_repo IS NULL
  AND LOWER(name) LIKE '%pemrograman web%'
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'pemweb') AS tmp);

UPDATE courses SET singkatan_repo = 'basdat'
WHERE singkatan_repo IS NULL
  AND LOWER(name) LIKE '%basis data%'
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'basdat') AS tmp);

UPDATE courses SET singkatan_repo = 'pbo'
WHERE singkatan_repo IS NULL
  AND (LOWER(name) LIKE '%pemrograman berorientasi objek%' OR LOWER(name) LIKE '%pbo%')
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'pbo') AS tmp);

UPDATE courses SET singkatan_repo = 'asd'
WHERE singkatan_repo IS NULL
  AND (LOWER(name) LIKE '%algoritma%' AND LOWER(name) LIKE '%struktur data%')
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'asd') AS tmp);

UPDATE courses SET singkatan_repo = 'alpro'
WHERE singkatan_repo IS NULL
  AND (LOWER(name) LIKE '%algoritma%' AND LOWER(name) LIKE '%pemrograman%')
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'alpro') AS tmp);

UPDATE courses SET singkatan_repo = 'jarkom'
WHERE singkatan_repo IS NULL
  AND LOWER(name) LIKE '%jaringan komputer%'
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'jarkom') AS tmp);

UPDATE courses SET singkatan_repo = 'sisop'
WHERE singkatan_repo IS NULL
  AND LOWER(name) LIKE '%sistem operasi%'
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'sisop') AS tmp);

UPDATE courses SET singkatan_repo = 'rpl'
WHERE singkatan_repo IS NULL
  AND LOWER(name) LIKE '%rekayasa perangkat lunak%'
  AND NOT EXISTS (SELECT 1 FROM (SELECT singkatan_repo FROM courses WHERE singkatan_repo = 'rpl') AS tmp);

-- Catatan: Jika masih ada mata kuliah lain yang singkatan_repo-nya NULL,
-- sistem akan otomatis memakai fallback autoSingkatanMatkul($namaMatkul)
-- dan Admin bisa meninjau/mengubahnya melalui menu Admin -> MK & Plotting Kelas.
