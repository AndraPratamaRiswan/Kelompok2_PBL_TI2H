-- =====================================================================
-- FUNCTION
-- Termasuk dua trigger function: fn_audit_pesanan dan fn_set_updated_at.
-- =====================================================================

-- fn_audit_pesanan
CREATE OR REPLACE FUNCTION public.fn_audit() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE
    v_admin   integer := NULLIF(current_setting('app.id_admin', true), '')::integer;
    v_rahasia CONSTANT text[] := ARRAY['password_hash'];
    v_abaikan CONSTANT text[] := ARRAY['updated_at', 'dokumen_cari'];
    v_lama    jsonb;
    v_baru    jsonb;
    v_data    jsonb;
    v_kunci   jsonb;
BEGIN
    IF TG_OP <> 'INSERT' THEN v_lama := to_jsonb(OLD); END IF;
    IF TG_OP <> 'DELETE' THEN v_baru := to_jsonb(NEW); END IF;

    -- kolom kunci dikirim lewat argumen trigger, mis. fn_audit('id_menu')
    SELECT COALESCE(jsonb_object_agg(k, COALESCE(v_baru, v_lama) -> k), '{}'::jsonb)
    INTO v_kunci
    FROM unnest(TG_ARGV) AS k;

    IF TG_OP = 'INSERT' THEN
        v_data := v_baru - v_rahasia - v_abaikan;

    ELSIF TG_OP = 'UPDATE' THEN
        SELECT jsonb_object_agg(
                   n.key,
                   jsonb_build_object(
                       'lama', CASE WHEN n.key = ANY (v_rahasia) THEN to_jsonb('[disembunyikan]'::text) ELSE o.value END,
                       'baru', CASE WHEN n.key = ANY (v_rahasia) THEN to_jsonb('[disembunyikan]'::text) ELSE n.value END))
        INTO v_data
        FROM jsonb_each(v_baru) AS n
        JOIN jsonb_each(v_lama) AS o ON o.key = n.key
        WHERE n.value IS DISTINCT FROM o.value
          AND n.key <> ALL (v_abaikan);

        IF v_data IS NULL THEN       -- tidak ada perubahan berarti
            RETURN NEW;
        END IF;

    ELSE  -- DELETE
        IF TG_TABLE_NAME = 'pesanan' THEN
            v_data := jsonb_build_object(
                'pesanan', v_lama,
                'items', COALESCE((
                    SELECT jsonb_agg(jsonb_build_object(
                               'id_menu',      dp.id_menu,
                               'nama_menu',    m.nama_menu,
                               'jumlah',       dp.jumlah,
                               'harga_satuan', dp.harga_satuan))
                    FROM detail_pesanan dp
                    JOIN menu m ON m.id_menu = dp.id_menu
                    WHERE dp.id_pesanan = OLD.id_pesanan
                ), '[]'::jsonb));
        ELSE
            v_data := v_lama - v_rahasia - v_abaikan;
        END IF;
    END IF;

    INSERT INTO log_perubahan (nama_tabel, id_data, aksi, perubahan, id_admin)
    VALUES (TG_TABLE_NAME, v_kunci, TG_OP, v_data, v_admin);

    IF TG_OP = 'DELETE' THEN RETURN OLD; ELSE RETURN NEW; END IF;
END;
$$;

-- fn_cari_atau_buat_pembeli
CREATE OR REPLACE FUNCTION public.fn_cari_atau_buat_pembeli(p_no_hp character varying) RETURNS integer
    LANGUAGE plpgsql
    AS $$
DECLARE
    v_id integer;
BEGIN
    INSERT INTO pembeli (password_hash, no_hp)
    VALUES ('!' || md5(random()::text || clock_timestamp()::text), p_no_hp)
    ON CONFLICT (no_hp) DO NOTHING
    RETURNING id_pembeli INTO v_id;

    IF v_id IS NULL THEN
        -- nomor sudah terdaftar: ambil id yang ada
        SELECT id_pembeli INTO STRICT v_id
        FROM pembeli
        WHERE no_hp = p_no_hp;
    END IF;

    RETURN v_id;
END;
$$;

-- fn_cari_menu
CREATE OR REPLACE FUNCTION public.fn_cari_menu(p_kata text) RETURNS TABLE(menu_id integer, skor real)
    LANGUAGE plpgsql STABLE
    AS $$
DECLARE
    v_teks  text;
    v_query tsquery;
BEGIN
    v_teks := array_to_string(ARRAY(
        SELECT w || ':*'
        FROM unnest(regexp_split_to_array(
                 trim(regexp_replace(coalesce(p_kata, ''), '[^[:alnum:]]+', ' ', 'g')),
                 '\s+')) AS w
        WHERE w <> ''
    ), ' & ');

    IF v_teks = '' THEN
        RETURN;                      -- input kosong/simbol saja: tidak ada hasil
    END IF;

    v_query := to_tsquery('simple', v_teks);

    RETURN QUERY
    SELECT m.id_menu, ts_rank(m.dokumen_cari, v_query)
    FROM menu m
    WHERE m.dokumen_cari @@ v_query
    ORDER BY 2 DESC;
END;
$$;

-- fn_cetak_laporan
CREATE OR REPLACE FUNCTION public.fn_cetak_laporan(p_tanggal_awal text, p_tanggal_akhir text) RETURNS SETOF public.v_cetak_laporan_admin
    LANGUAGE plpgsql
    AS $$
    begin
    return query execute format(
        'select * from v_cetak_laporan_admin where tanggal_dipesan between %L::date and %L::date', p_tanggal_awal, p_tanggal_akhir
    );
    end;
    $$;

-- fn_daftar_pembeli
CREATE OR REPLACE FUNCTION public.fn_daftar_pembeli(p_no_hp character varying, p_password_hash character varying) RETURNS text
    LANGUAGE plpgsql
    AS $$
BEGIN
    -- 1) nomor belum ada -> buat akun baru
    INSERT INTO pembeli (password_hash, no_hp)
    VALUES (p_password_hash, p_no_hp)
    ON CONFLICT (no_hp) DO NOTHING;

    IF FOUND THEN
        RETURN 'dibuat';
    END IF;

    -- 2) nomor sudah ada tapi belum diklaim (dibuat admin) -> pasang kata sandi
    UPDATE pembeli
    SET password_hash = p_password_hash
    WHERE no_hp = p_no_hp
      AND password_hash LIKE '!%';

    IF FOUND THEN
        RETURN 'diklaim';
    END IF;

    -- 3) nomor sudah punya akun aktif
    RETURN 'sudah_terdaftar';
END;
$$;

-- fn_hitung_subtotal
CREATE OR REPLACE FUNCTION public.fn_hitung_subtotal(p_harga_satuan numeric, p_jumlah integer) RETURNS numeric
    LANGUAGE plpgsql
    AS $$
    begin
        return p_harga_Satuan * p_jumlah;
    end;
    $$;

-- fn_hitung_total
CREATE OR REPLACE FUNCTION public.fn_hitung_total(p_id_pesanan integer) RETURNS numeric
    LANGUAGE plpgsql
    AS $$
    declare
        v_total numeric := 0;
        r record;
    begin
        for r in
        select dp.subtotal
        from detail_pesanan dp
        where dp.id_pesanan = p_id_pesanan
        loop
        raise notice 'sedang looping';
        v_total := v_total + r.subtotal;
        end loop;
	raise notice 'nilai dikembalikan!';
    return v_total + (select p.biaya_ongkir from pesanan p where p.id_pesanan = p_id_pesanan);
    end;
    $$;

-- fn_menu_terlaris
CREATE OR REPLACE FUNCTION public.fn_menu_terlaris(p_tanggal_awal text, p_tanggal_akhir text)
RETURNS TABLE (id_menu integer, nama_menu varchar, total_unit_dipesan bigint)
LANGUAGE sql
STABLE
AS $$
    SELECT dp.id_menu,
           m.nama_menu,
           SUM(dp.jumlah)::bigint
    FROM detail_pesanan dp
    JOIN v_pesanan_terkonfirmasi p ON p.id_pesanan = dp.id_pesanan
    JOIN menu m ON m.id_menu = dp.id_menu
    WHERE p.tanggal_dipesan BETWEEN p_tanggal_awal::date AND p_tanggal_akhir::date
    GROUP BY dp.id_menu, m.nama_menu
    ORDER BY 3 DESC;
$$;

-- fn_set_updated_at
CREATE OR REPLACE FUNCTION public.fn_set_updated_at() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END;
$$;

-- fn_ubah_status_menu
CREATE OR REPLACE FUNCTION public.fn_ubah_status_menu(p_id_menu integer, p_tersedia boolean) RETURNS boolean
    LANGUAGE plpgsql
    AS $$
BEGIN
    UPDATE menu
    SET is_tersedia = p_tersedia
    WHERE id_menu = p_id_menu;

    RETURN FOUND;
END;
$$;

  CREATE OR REPLACE FUNCTION public.fn_validasi_aturan_pembeli(
    p_id_menu            integer[],
    p_jumlah             integer[],
    p_tanggal_pengiriman date
) RETURNS void
    LANGUAGE plpgsql
    AS $$
DECLARE
    c_min_box  CONSTANT integer := 15;
    c_hari_min CONSTANT integer := 3;
    v_hari_ini date := (now() AT TIME ZONE 'Asia/Jakarta')::date;
BEGIN
    IF p_id_menu IS NULL OR cardinality(p_id_menu) = 0
       OR cardinality(p_id_menu) <> cardinality(p_jumlah) THEN
        RAISE EXCEPTION 'Daftar menu dan jumlah tidak valid'
            USING ERRCODE = '22023';
    END IF;

    IF EXISTS (SELECT 1 FROM unnest(p_jumlah) AS j WHERE j < c_min_box) THEN
        RAISE EXCEPTION 'Pemesanan minimal % box per menu', c_min_box
            USING ERRCODE = '23514';
    END IF;

    IF p_tanggal_pengiriman < v_hari_ini + c_hari_min THEN
        RAISE EXCEPTION 'Pemesanan minimal H-%. Tanggal pengiriman paling awal %',
            c_hari_min, v_hari_ini + c_hari_min
            USING ERRCODE = '23514';
    END IF;
END;
$$;
