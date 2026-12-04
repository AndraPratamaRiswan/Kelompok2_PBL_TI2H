CREATE TABLE public.log_perubahan (
    id_log     bigserial   PRIMARY KEY,
    nama_tabel varchar(50) NOT NULL,
    id_data    jsonb       NOT NULL,
    aksi       varchar(10) NOT NULL,
    perubahan  jsonb       NOT NULL,
    id_admin   integer,
    waktu      timestamp   NOT NULL DEFAULT now(),
    CONSTRAINT chk_log_perubahan_aksi CHECK (aksi IN ('INSERT', 'UPDATE', 'DELETE'))
);
