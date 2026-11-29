CREATE OR REPLACE VIEW view_uang_muka_per_akun AS

SELECT
    j.id AS jurnal_id,
    j.kode_jurnal,
    j.keterangan,

    -- CABANG
    j.cabang_id,
    c.nama AS cabang_nama,

    -- TANGGAL
    j.tanggal,

    -- ENTITAS
    j.entitas_id,
    e.nama AS entitas_nama,

    -- PARTNER
    j.partner_id,
    p.nama AS partner_nama,
	
    -- ID AKUN UANG MUKA
    MIN(
        CASE
            WHEN ag.kategori = 'uang_muka'
                 AND ag.id NOT IN (168, 49, 167)
            THEN ag.id
            ELSE NULL
        END
    ) AS akun_uang_muka_id,
    -- AKUN UANG MUKA
    GROUP_CONCAT(
        DISTINCT
        CASE
            WHEN ag.kategori = 'uang_muka'
                 AND ag.id NOT IN (168, 49, 167)
            THEN CONCAT(ag.no_akun, ' - ', ag.nama)
            ELSE NULL
        END
        ORDER BY ag.no_akun
        SEPARATOR ', '
    ) AS akun_uang_muka,

    -- NOMINAL UANG MUKA
    SUM(
        CASE
            WHEN ag.kategori = 'uang_muka'
                 AND ag.id NOT IN (168, 49, 167)
            THEN d.debit
            ELSE 0
        END
    ) AS nominal,

    -- TERPAKAI / DIKEMBALIKAN
    COALESCE(
        (
            SELECT SUM(pu.jumlah)
            FROM pelunasan_uang_muka pu
            WHERE pu.jurnal_uang_muka_id = j.id
        ),
        0
    ) AS terpakai,

    -- SISA UANG MUKA
    (
        SUM(
            CASE
                WHEN ag.kategori = 'uang_muka'
                     AND ag.id NOT IN (168, 49, 167)
                THEN d.debit
                ELSE 0
            END
        )
        -
        COALESCE(
            (
                SELECT SUM(pu.jumlah)
                FROM pelunasan_uang_muka pu
                WHERE pu.jurnal_uang_muka_id = j.id
            ),
            0
        )
    ) AS sisa,

    -- UMUR UANG MUKA (HARI)
    DATEDIFF(CURDATE(), j.tanggal) AS umur,

    -- STATUS
    CASE
        WHEN (
            SUM(
                CASE
                    WHEN ag.kategori = 'uang_muka'
                         AND ag.id NOT IN (168, 49, 167)
                    THEN d.debit
                    ELSE 0
                END
            )
            -
            COALESCE(
                (
                    SELECT SUM(pu.jumlah)
                    FROM pelunasan_uang_muka pu
                    WHERE pu.jurnal_uang_muka_id = j.id
                ),
                0
            )
        ) <= 0
        THEN 'closed'
        ELSE 'open'
    END AS status

FROM jurnal_header j

INNER JOIN jurnal_detail d
    ON d.jurnal_id = j.id

LEFT JOIN m_akun_gl ag
    ON ag.id = d.akun_id

LEFT JOIN m_partner p
    ON p.id = j.partner_id

LEFT JOIN m_entitas e
    ON e.id = j.entitas_id

LEFT JOIN m_cabang c
    ON c.id = j.cabang_id

WHERE
    j.jenis = 'JKK'
    AND j.status = 'posted'

    -- HANYA JURNAL YANG MEMILIKI AKUN UANG MUKA
    -- SELAIN ID 168, 49, DAN 167
    AND EXISTS (
        SELECT 1
        FROM jurnal_detail d2

        INNER JOIN m_akun_gl ag2
            ON ag2.id = d2.akun_id

        WHERE d2.jurnal_id = j.id
          AND ag2.kategori = 'uang_muka'
          AND ag2.id NOT IN (168, 49, 167)
    )

GROUP BY
    j.id,
    j.kode_jurnal,
    j.keterangan,
    j.cabang_id,
    c.nama,
    j.tanggal,
    j.entitas_id,
    e.nama,
    j.partner_id,
    p.nama;