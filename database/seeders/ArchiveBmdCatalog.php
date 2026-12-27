<?php

namespace Database\Seeders;

/**
 * Indeks pencarian dan daftar periksa awal Bidang Aset.
 * Nomor, nama dan tahun dokumen sudah ditangani oleh formulir inti.
 */
final class ArchiveBmdCatalog
{
    public static function types(): array
    {
        $date = self::field('tanggal_dokumen', 'Tanggal dokumen', 'date');
        $opd = self::field('opd', 'OPD / SKPD');
        $object = self::field('objek', 'Barang atau kelompok barang');
        $nibar = self::field('nibar', 'NIBAR (jika satu barang)');
        $value = self::field('nilai', 'Nilai (Rp)', 'number');
        $party = self::field('pihak_lain', 'Pihak lain');
        $package = self::field('paket', 'Nama paket pekerjaan');
        $period = self::field('periode', 'Periode laporan');
        $transfer = self::choice('cara', 'Cara pemindahtanganan', [
            'Penjualan', 'Tukar-menukar', 'Hibah', 'Penyertaan modal pemerintah daerah',
        ]);

        $definitions = [
            'RKBMD' => ['Rencana Kebutuhan Barang Milik Daerah (RKBMD)', [
                self::choice('jenis_rkbmd', 'Jenis RKBMD', [
                    'Pengadaan', 'Pemeliharaan', 'Pemanfaatan', 'Pemindahtanganan', 'Penghapusan',
                ]),
                self::field('tahun_anggaran', 'Tahun anggaran', 'number'),
            ]],
            'KONTRAK' => ['Bukti Kontrak Pengadaan', [
                self::choice('bentuk_kontrak', 'Bentuk kontrak', [
                    'Bukti pembelian atau pembayaran', 'Kuitansi', 'Surat perintah kerja', 'Surat perjanjian', 'Surat pesanan',
                ]), $package, self::field('penyedia', 'Penyedia'), $value,
            ]],
            'BAST' => ['Berita Acara Serah Terima (BAST)', [
                self::choice('kegiatan', 'Kegiatan', [
                    'Pengadaan', 'Hibah masuk', 'Hibah keluar', 'Pengalihan status penggunaan', 'Pemanfaatan', 'Lainnya',
                ]),
                $object, self::field('penyerah', 'Pihak yang menyerahkan'), self::field('penerima', 'Pihak yang menerima'),
            ]],
            'PHO' => ['Serah Terima Pertama Pekerjaan Konstruksi (PHO)', [$package, self::field('nomor_kontrak', 'Nomor kontrak')]],
            'ASBUILT' => ['Gambar Terlaksana (As-Built Drawing)', [$package, self::field('lokasi', 'Lokasi pekerjaan')]],
            'LRA' => ['Laporan Realisasi Anggaran', [$period]],
            'SK-PSP' => ['SK Penetapan Status Penggunaan BMD', [$object, $nibar, self::field('pengguna', 'Pengguna barang')]],
            'ALIH' => ['Pengalihan Status Penggunaan BMD', [$object, $nibar, self::field('opd_tujuan', 'OPD tujuan')]],
            'MANFAAT' => ['Perjanjian Pemanfaatan BMD', [
                self::choice('bentuk', 'Bentuk pemanfaatan', [
                    'Sewa', 'Pinjam pakai', 'Kerja sama pemanfaatan', 'Bangun guna serah', 'Bangun serah guna',
                    'Kerja sama penyediaan infrastruktur',
                ]),
                $object, $party, self::field('mulai', 'Tanggal mulai', 'date'), self::field('akhir', 'Tanggal berakhir', 'date'),
            ]],
            'PBG' => ['Persetujuan Bangunan Gedung (PBG)', [$object, $nibar, self::field('alamat', 'Alamat bangunan')]],
            'PELIHARA' => ['Kartu Pemeliharaan Barang', [$object, $nibar, self::field('pekerjaan', 'Jenis pemeliharaan'), $value]],
            'NILAI' => ['Laporan Penilaian BMD', [$object, $nibar, self::field('penilai', 'Penilai'), $value]],
            'PINDAHTANGAN' => ['Dokumen Pemindahtanganan BMD', [$transfer, $object, $party, $value]],
            'LELANG' => ['Risalah Lelang', [$object, self::field('pelaksana', 'Pelaksana lelang'), $value]],
            'MUSNAH' => ['Berita Acara Pemusnahan BMD', [$object, self::field('cara', 'Cara pemusnahan')]],
            'USUL-HAPUS' => ['Usulan Penghapusan BMD', [$object, self::field('alasan', 'Alasan penghapusan', 'textarea')]],
            'SK-HAPUS' => ['SK Penghapusan BMD', [$object, $nibar, self::field('nomor_usulan', 'Nomor usulan'), $value]],
            'KIBAR' => ['Kartu Identitas Barang (KIBAR)', [$object, $nibar, self::field('kode_barang', 'Kode barang')]],
            'KIR' => ['Kartu Inventaris Ruangan (KIR)', [self::field('ruangan', 'Nama ruangan'), self::field('lokasi', 'Lokasi')]],
            'KOREKSI' => ['Dokumen Koreksi Pembukuan BMD', [$object, $nibar, self::field('alasan', 'Dasar koreksi', 'textarea')]],
            'INVENTARISASI' => ['Laporan Hasil Inventarisasi BMD', [$period, $object, self::field('lokasi', 'Lokasi inventarisasi')]],
            'REKON' => ['Berita Acara Rekonsiliasi BMD', [
                $period, self::choice('pasangan', 'Pihak yang melakukan rekonsiliasi', [
                    'Pengurus Barang Pengguna dan Pengurus Barang Pembantu',
                    'Pengurus Barang Pengguna dan Pengurus Barang Pengelola',
                    'Pengurus Barang Pengguna dan fungsi akuntansi Pengguna Barang',
                    'Pengurus Barang Pengelola dan fungsi akuntansi pemerintah daerah',
                ]),
            ]],
            'LAPORAN' => ['Laporan Barang Milik Daerah', [
                $period, self::choice('tingkat', 'Tingkat laporan', [
                    'Kuasa Pengguna Barang', 'Pengguna Barang', 'Pengelola Barang', 'Pemerintah Daerah',
                ]),
            ]],
            'WASDAL' => ['Laporan Pengawasan dan Pengendalian BMD', [$period, self::field('lingkup', 'Lingkup pengawasan')]],
            'PENDUKUNG' => ['Dokumen Pendukung Kegiatan BMD', [
                self::choice('bentuk', 'Bentuk dokumen', [
                    'Permohonan', 'Surat tugas', 'Keputusan', 'Persetujuan', 'Rencana kerja', 'Lembar kerja',
                    'Daftar barang', 'Bukti pembayaran', 'Laporan', 'Dokumentasi', 'Lainnya',
                ]), self::field('kegiatan', 'Nama kegiatan'),
            ]],
        ];

        $types = [];
        foreach ($definitions as $code => [$name, $fields]) {
            $types[] = [
                'kode' => 'BMD-'.$code,
                'nama' => $name,
                'schema_fields' => [$date, $opd, ...$fields],
            ];
        }

        return $types;
    }

    public static function templates(): array
    {
        $procurement = [
            'Salinan bukti kontrak sesuai bentuk transaksi',
            'Salinan berita acara serah terima (BAST)',
            'Salinan laporan realisasi anggaran',
        ];
        $extra = ['Dokumen sumber lain sesuai kebutuhan'];
        $psp = 'Permohonan penetapan status penggunaan';
        $decision = 'Keputusan penetapan status penggunaan';
        $handover = 'Berita acara serah terima barang';

        // Setiap baris berisi nama, persyaratan inti dan bukti tambahan bila relevan.
        $definitions = [
            'RKBMD' => ['Perencanaan kebutuhan BMD', ['RKBMD sesuai jenis perencanaan'], ['Usulan kebutuhan', 'Hasil penelaahan']],
            'APBD' => ['Pengadaan APBD nonkonstruksi', $procurement, $extra],
            'KONSTRUKSI' => ['Pengadaan APBD konstruksi', [
                ...$procurement, 'Salinan serah terima pertama pekerjaan (PHO)', 'Gambar terlaksana (as-built drawing)',
            ], $extra],
            'HIBAH-MASUK' => ['Penerimaan hibah BMD', ['BAST hibah atau dokumen penerimaan lain yang sesuai'], ['Naskah hibah', 'Rincian barang']],
            'PSP-TANAH' => ['Penetapan status penggunaan tanah', [
                $psp, 'Bukti hak atau bukti pengganti yang sesuai Pasal 50', $decision,
            ], ['Rincian bidang tanah']],
            'PSP-GEDUNG' => ['Penetapan status penggunaan bangunan dari APBD', [
                $psp, 'Salinan PBG atau dokumen pengganti yang sesuai Pasal 50', 'Salinan dokumen perolehan', $decision,
            ], []],
            'PSP-GABUNGAN' => ['Penetapan status penggunaan tanah dan bangunan dari APBD', [
                $psp, 'Bukti hak, PBG dan dokumen perolehan atau pengganti yang sesuai Pasal 50', $decision,
            ], []],
            'PSP-LAIN' => ['Penetapan status penggunaan bangunan dengan atau tanpa tanah dari perolehan lain yang sah', [
                $psp, $handover, $decision,
            ], $extra],
            'PSP-BARANG' => ['Penetapan status penggunaan selain tanah dan bangunan', [
                $psp, 'Bukti kepemilikan atau perolehan atau pengganti yang sesuai Pasal 50', $decision,
            ], $extra],
            'ALIH' => ['Pengalihan status penggunaan BMD', ['Keputusan pengalihan status penggunaan', $handover], ['Usulan pengalihan', 'Daftar barang']],
            'MANFAAT' => ['Pemanfaatan BMD', ['Persetujuan pemanfaatan', 'Perjanjian pemanfaatan'], [$handover, 'Bukti pembayaran', 'Dokumen pengembalian']],
            'PELIHARA' => ['Pemeliharaan BMD', ['Kartu pemeliharaan'], ['Bukti pekerjaan', 'Laporan pemeliharaan']],
            'NILAI' => ['Penilaian BMD', ['Laporan penilaian'], ['Permohonan penilaian', 'Surat tugas', 'Data objek penilaian']],
            'HIBAH-KELUAR' => ['Hibah keluar BMD', ['Persetujuan hibah', 'Naskah hibah', $handover], ['Usulan hibah', 'Daftar barang']],
            'LELANG' => ['Penjualan BMD melalui lelang', ['Persetujuan penjualan', 'Risalah lelang'], ['Laporan penilaian', 'Bukti pelunasan', $handover]],
            'MUSNAH' => ['Pemusnahan BMD', ['Persetujuan pemusnahan', 'Berita acara pemusnahan'], ['Daftar barang', 'Dokumentasi pelaksanaan']],
            'HAPUS' => ['Penghapusan BMD', ['Dokumen dasar sesuai alasan penghapusan', 'Keputusan penghapusan'], ['Usulan penghapusan', 'Hasil penelitian', 'Rincian barang']],
            'KOREKSI' => ['Koreksi pembukuan BMD', ['Dokumen dasar koreksi', 'Rincian koreksi'], ['Berita acara rekonsiliasi']],
            'INVENTARISASI' => ['Inventarisasi BMD', [
                'Penetapan tim', 'Rencana kerja', 'Data awal', 'Lembar kerja inventarisasi', 'Laporan hasil inventarisasi', 'Rencana tindak lanjut',
            ], ['Bukti pelaksanaan tindak lanjut']],
            'REKON' => ['Rekonsiliasi BMD', ['Berita acara hasil rekonsiliasi'], ['Rincian selisih', 'Bukti tindak lanjut']],
            'LAPORAN' => ['Pelaporan BMD', ['Laporan barang sesuai tingkat dan periode'], ['Lampiran laporan', 'Bukti penyampaian']],
            'WASDAL' => ['Pengawasan dan pengendalian BMD', ['Laporan pemantauan', 'Laporan penertiban'], ['Laporan monitoring dan evaluasi bagi Pengguna Barang', 'Bukti tindak lanjut']],
        ];

        $templates = [];
        foreach ($definitions as $code => [$name, $required, $optional]) {
            $items = [];
            foreach ([true => $required, false => $optional] as $mandatory => $labels) {
                foreach ($labels as $label) {
                    $items[] = ['expected_label' => $label, 'required' => (bool) $mandatory];
                }
            }
            $templates[] = [
                'kode' => 'TMP-BMD-'.$code,
                'nama' => $name,
                'items' => $items,
            ];
        }

        return $templates;
    }

    private static function field(string $name, string $label, string $type = 'text'): array
    {
        return compact('name', 'label', 'type');
    }

    private static function choice(string $name, string $label, array $options): array
    {
        return self::field($name, $label, 'select') + ['options' => $options];
    }
}
