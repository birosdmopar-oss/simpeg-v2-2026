/**
 * Konstanta modul Disiplin Terintegrasi (PRD v1.2 §6.2, §7.3–7.4; prototipe v28 `ST`, `HOW`, `KEW`, `bkHtml`).
 * Opsi yang datang dari server (sumber, pola, kewenangan, kode alasan, jenis dokumen) dibaca dari `GET referensi`.
 */
import { Role, UL_PEGAWAI, type RoleCode } from '@/features/auth/types'

import type {
  CekPenutupan,
  DataKoreksi,
  HasilKoreksi,
  HasilVerifikasi,
  Keadaan,
  PelaporJenis,
  Peraturan,
  Putusan,
  Saring,
  StatusKeputusanSaya,
  StatusKoreksiData,
  TingkatHukuman,
  UsulanTingkat,
} from './types'

/** Role akun petugas (backend `Config\Disiplin::$rolePetugas`, K-19 = A). Gerbang kasar; peran dicek lewat `GET saya`. */
export const DISIPLIN_PETUGAS_ROLES: readonly RoleCode[] = [Role.PEGAWAI]

/** Role menu pegawai `saya/*` (MAKE-516, backend `Role::UL_PEGAWAI` 2/6/7; NIP pegawai dicek server, `saya.menu_pegawai`). */
export const DISIPLIN_PEGAWAI_ROLES: readonly RoleCode[] = UL_PEGAWAI

/** Role Pengaturan & Jejak Audit (Super Admin, PRD §6.2; backend filter `role:1`, `saya.menu_pengaturan`). */
export const DISIPLIN_ADMIN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN]

export const NAMA_TAHAP: Record<number, string> = {
  1: 'Registrasi',
  2: 'Verifikasi',
  3: 'Pemeriksaan',
  4: 'Analisis Kepegawaian dan Hukum',
  5: 'Keputusan',
  6: 'Penyampaian',
  7: 'Eksekusi SDM',
  8: 'Eksekusi Keuangan',
  9: 'Penutupan',
}

/** Kotak "Cara mengisi tahap ini" (prototipe `HOW`). */
export const CARA_MENGISI: Record<number, string> = {
  1: 'Unggah D1.2 (dokumen sumber, misalnya laporan, nota, atau LHP) dan D1.3 (bukti awal), lalu pilih “Registrasi selesai, lanjut ke verifikasi”.',
  2: 'Catat hasil verifikasi yang sudah dilakukan: pilih hasil, isi jalur dan kewenangan, nyatakan benturan kepentingan, lalu unggah dokumen yang diwajibkan untuk hasil tersebut.',
  3: 'Bila susunan tim pemeriksa berubah, ganti D2.2 dengan surat tugas perubahan (alasan K04). Catat pelaksanaan pemeriksaan dan indikasi pidana, unggah dokumen pemeriksaan (D3.1–D3.5; BAP tidak diwajibkan bila terlapor tidak hadir pada panggilan kedua), lalu isi hasil pemeriksaan dan ketentuan yang dilanggar.',
  4: 'Catat usulan tingkat hukuman dan pejabat yang berwenang menetapkan, lalu isi catatan hasil telaah kepegawaian (Biro SDMO) dan telaah hukum (Biro Umum dan Hukum) bila ada. Dokumen hasil analisis (D4.1) dapat diunggah bila ada; tidak wajib.',
  5: 'Unggah keputusan bertanda tangan (D5.1) dan salin isinya, termasuk pasal yang dilanggar. Daftar hukuman menyesuaikan status terlapor (PNS/CPNS atau PPPK). Tanggal berlaku tidak diisi di sini; dihitung dari tanggal diterima di Tahap 6.',
  7: 'Periksa data riwayat hukuman disiplin dan pemblokiran di tabel ini, lalu selesaikan tahap. Riwayat hukdis dicatat otomatis ke SIMPEG oleh sistem.',
  8: 'Teruskan keputusan ke Biro Keuangan (D8.1); setelah potongan/penyesuaian dijalankan, unggah bukti realisasi (D8.2) dan catat periodenya.',
  9: 'Periksa hasil pencocokan otomatis, centang daftar periksa rekonsiliasi, lalu tutup kasus.',
}

// ------------------------------------------------------------------ Tahap 6–9 + koreksi (MAKE-509, PRD §7.8; prototipe v31)

/** Prototipe v31 `HOW` 61/62/K. */
export const CARA_MENGISI_BA = 'Catat tanggal penyampaian; bila terlapor tidak hadir, catat tanggal keputusan diterima. Unggah berita acaranya (D6.1).'
export const CARA_MENGISI_MASA =
  'Terlapor dapat mencatat pengajuan keberatan/banding yang ia ajukan langsung kepada pejabat atau BPASN. Bila ada, catat hasil putusan dan unggah D6.3; bila tidak, sebaiknya tunggu masa pengajuan berakhir. Lalu tetapkan tanggal efektif sesuai dokumen (terisi hasil hitungan).'
export const CARA_MENGISI_KOREKSI = 'Unggah keputusan pengganti (DK.1), selesaikan butir pemulihan, unggah bukti pemulihan (DK.2), lalu ajukan.'

export const OPSI_HADIR = [
  { value: '1', label: 'Hadir (diserahkan langsung)' },
  { value: '0', label: 'Tidak hadir (dikirim ke alamat)' },
]
export const LABEL_JENIS_UPAYA: Record<string, string> = { keberatan: 'Keberatan', banding: 'Banding administratif' }
export const LABEL_PUTUSAN: Record<Putusan, string> = {
  memperkuat: 'Memperkuat',
  memperingan: 'Memperingan',
  memperberat: 'Memperberat',
  mengubah: 'Mengubah',
  mencabut: 'Mencabut',
  membatalkan: 'Membatalkan',
  tidak_diterima: 'Tidak dapat diterima (lewat waktu)',
}
/** Putusan yang memerlukan hukuman pengganti / tanpa tanggal berlaku (BE `PUTUSAN_PENGGANTI`, `PUTUSAN_TANPA_BERLAKU`). */
export const PUTUSAN_PENGGANTI: Putusan[] = ['memperingan', 'memperberat', 'mengubah']
export const PUTUSAN_BATAL: Putusan[] = ['mencabut', 'membatalkan']
export const PUTUSAN_TANPA_BERLAKU: Putusan[] = ['mencabut', 'membatalkan', 'tidak_diterima']
export const PEMUTUS_BANDING = 'Badan Pertimbangan Aparatur Sipil Negara (BPASN)'
export const CATATAN_BA =
  'Setelah diselesaikan, keputusan tampil di Keputusan Saya. Masa pengajuan upaya administratif dan tanggal berlaku dihitung dari tanggal keputusan diterima terlapor (PP 79/2021).'
export const CATATAN_UPAYA_BERJALAN = 'Selama upaya administratif berjalan, keputusan belum berlaku (PP 94/2021 Ps 38 ayat 2).'

/** Label daftar periksa Tahap 9 (prototipe v31 `chkF` k1–k5; review MAKE-508: label butir keuangan). */
export const LABEL_CEK_PENUTUPAN: Record<CekPenutupan, string> = {
  cek_riwayat: 'Isi keputusan sesuai riwayat disiplin di SIMPEG',
  cek_keuangan: 'Realisasi keuangan sesuai keputusan (atau tidak ada dampak)',
  cek_dokumen: 'Semua dokumen wajib lengkap',
  cek_blokir: 'Pemblokiran sesuai keputusan',
  cek_pemulihan_nama_baik:
    'Pemulihan data, status kepegawaian, dan nama baik secara kedinasan telah dilakukan (SK Sesmen 116/2026 Lampiran huruf C angka 4 huruf g)',
}
export const URUTAN_CEK_PENUTUPAN: CekPenutupan[] = ['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir', 'cek_pemulihan_nama_baik']

/** Koreksi/pemulihan FD-21 (BE `KoreksiKasus::DASAR`, prototipe `fieldsHtml` mode koreksi). */
export const OPSI_DASAR_KOREKSI = [
  'Putusan keberatan mengubah keputusan',
  'Putusan banding administratif',
  'Putusan pengadilan',
  'Pembatalan oleh pejabat yang berwenang',
].map((d) => ({ value: d, label: d }))
export const OPSI_HASIL_KOREKSI: { value: HasilKoreksi; label: string }[] = [
  { value: 'ubah', label: 'Jenis hukuman diubah' },
  { value: 'tanggal', label: 'Tanggal mulai berlaku dikoreksi' },
  { value: 'batal', label: 'Keputusan dibatalkan' },
]
export const LABEL_CEK_KOREKSI: Record<'cek_riwayat' | 'cek_blokir' | 'cek_keuangan', string> = {
  cek_riwayat: 'Riwayat hukuman disiplin diperbarui sesuai keputusan pengganti (otomatis saat disimpan)',
  cek_blokir: 'Blokir layanan dibuka atau disesuaikan (otomatis saat disimpan)',
  cek_keuangan: 'Penyesuaian/pengembalian potongan tunjangan diminta ke Biro Keuangan (bila ada)',
}
export const KODE_DK1 = 'DK.1'
export const KODE_DK2 = 'DK.2'
export const CATATAN_DK1_RIWAYAT =
  'Wajib bernomor dan bertanggal. Maks. 5 MB (jpg, jpeg, png, gif, pdf): berkas ini menjadi lampiran SK riwayat hukuman disiplin pegawai.'
export const CATATAN_KOREKSI_BATAL = 'Keputusan semula ditandai tidak berlaku, seluruh blokir dibuka, dan kasus ditutup tanpa hukuman.'

// ------------------------------------------------------------------ Menu pegawai (MAKE-509, PRD §6.2/§7.8)

export const LABEL_STATUS_KEPUTUSAN: Record<StatusKeputusanSaya, string> = {
  dibatalkan_koreksi: 'Dibatalkan',
  dicabut: 'Dicabut',
  dibatalkan: 'Dibatalkan',
  tidak_terbukti: 'Tidak terbukti',
  koreksi: 'Sedang dikoreksi',
  berakhir: 'Masa hukuman berakhir',
  efektif: 'Efektif',
  menunggu_putusan: 'Menunggu putusan',
  upaya_diputus: 'Upaya administratif diputus',
  masa_upaya: 'Masa upaya administratif',
  menunggu_efektif: 'Menunggu tanggal efektif',
}
export const NADA_STATUS_KEPUTUSAN: Record<StatusKeputusanSaya, 'success' | 'info' | 'warning' | 'neutral'> = {
  dibatalkan_koreksi: 'neutral',
  dicabut: 'neutral',
  dibatalkan: 'neutral',
  tidak_terbukti: 'success',
  koreksi: 'warning',
  berakhir: 'neutral',
  efektif: 'success',
  menunggu_putusan: 'info',
  upaya_diputus: 'info',
  masa_upaya: 'warning',
  menunggu_efektif: 'info',
}
export const TENTANG_LAYANAN =
  'Setiap laporan dan temuan dicatat, diverifikasi, diperiksa, dan diputus oleh pejabat yang berwenang. Pegawai yang dijatuhi keputusan dapat melihat keputusannya, mengajukan upaya administratif, dan meminta koreksi data di sini.'
export const DASAR_LAYANAN =
  'Dasar: SK Sesmen 116/2026 tentang Kepatuhan Integritas · PP 94/2021 · Permenparekraf 10/2024 (PPPK) · PP 79/2021 (upaya administratif).'
export const AJAKAN_WBS =
  'Sampaikan laporan melalui kanal pelaporan pelanggaran WBS Kemenpar. Identitas pelapor dilindungi, dan laporan anonim tetap ditindaklanjuti sepanjang informasinya cukup untuk diverifikasi (SK Sesmen 116/2026 Lampiran huruf C angka 1 huruf c).'
export const ALASAN_WBS_KOSONG = 'Tautan kanal WBS Kemenpar segera tersedia.'
export const PERNYATAAN_UPAYA = 'Saya menyatakan dokumen yang saya unggah adalah salinan pengajuan yang benar.'
export const OPSI_DATA_KOREKSI: { value: DataKoreksi; label: string }[] = [
  { value: 'potongan_tunkin', label: 'Potongan tunjangan kinerja' },
  { value: 'riwayat_disiplin', label: 'Riwayat disiplin' },
  { value: 'pemblokiran', label: 'Pemblokiran layanan' },
  { value: 'tanggal_masa', label: 'Tanggal masa hukuman' },
]
export const LABEL_STATUS_KOREKSI: Record<StatusKoreksiData, string> = { diajukan: 'Diproses', selesai: 'Selesai', ditolak: 'Ditolak' }
export const NADA_STATUS_KOREKSI: Record<StatusKoreksiData, 'info' | 'success' | 'danger'> = { diajukan: 'info', selesai: 'success', ditolak: 'danger' }
export const MAKS_PENJELASAN_KOREKSI = 2000
export const MAKS_TANGGAPAN_KOREKSI = 2000
export const MAKS_ALASAN_UPAYA = 5000
export const MAKS_ALASAN_BATAL_KOREKSI = 500
/** Unggahan terlapor (BE `ValidasiBerkas`): salinan surat PDF; tanda terima & bukti koreksi PDF/JPG/PNG, ≤ 10 MB. */
export const EKSTENSI_SALINAN = ['pdf']
export const EKSTENSI_BUKTI = ['pdf', 'jpg', 'jpeg', 'png']

export const LABEL_KEADAAN: Record<Keadaan, string> = {
  berjalan: 'Berjalan',
  selesai: 'Selesai',
  tidak_dilanjutkan: 'Tidak dilanjutkan',
}

export const SARING_CEPAT: { value: Saring; label: string }[] = [
  { value: 'aktif', label: 'Kasus aktif' },
  { value: 'lewat', label: 'Lewat tenggat' },
  { value: 'selesai', label: 'Selesai dan arsip' },
  { value: 'tidak', label: 'Tidak dilanjutkan' },
  { value: 'semua', label: 'Semua' },
]

export const OPSI_PELAPOR: { value: PelaporJenis; label: string }[] = [
  { value: 'pegawai', label: 'Pegawai Kemenpar (dari SIMPEG)' },
  { value: 'manual', label: 'Bukan pegawai (isi manual)' },
  { value: 'anonim', label: 'Anonim' },
]

export const LABEL_PELAPOR: Record<PelaporJenis, string> = {
  pegawai: 'Pegawai Kemenpar',
  manual: 'Bukan pegawai',
  anonim: 'Anonim',
}

export const OPSI_HASIL: { value: HasilVerifikasi; label: string }[] = [
  { value: 'lanjut', label: 'Dilanjutkan ke pemeriksaan' },
  { value: 'hentikan', label: 'Dihentikan' },
  { value: 'alihkan', label: 'Dialihkan ke unit/instansi lain' },
  { value: 'gabung', label: 'Digabung dengan kasus lain' },
]

/** Jalur penanganan: Kode Etik tampil disabled sampai arahan pimpinan (K-3 = B, FD-01). */
export const ALASAN_KODE_ETIK = 'Menunggu arahan pimpinan'
export const OPSI_JALUR = [
  { value: 'disiplin', label: 'Disiplin ASN' },
  { value: 'kode_etik', label: 'Kode Etik dan Kode Perilaku', disabled: true, disabledReason: ALASAN_KODE_ETIK },
]

export const OPSI_BENTURAN = [
  { value: 'tidak', label: 'Tidak ada' },
  { value: 'ada', label: 'Ada' },
]
export const OPSI_BENTURAN_PIHAK = [
  { value: 'pic', label: 'PIC Disiplin' },
  { value: 'calon_pemeriksa', label: 'Calon pemeriksa' },
  { value: 'pejabat', label: 'Pejabat yang berwenang' },
  { value: 'lainnya', label: 'Lainnya' },
]
export const OPSI_BENTURAN_TINDAK = [
  { value: 'diganti', label: 'Diganti — ditetapkan pejabat yang berwenang' },
  { value: 'mundur', label: 'Mengundurkan diri dari penanganan' },
  { value: 'dicatat', label: 'Dicatat; tidak ikut menilai atau memutus' },
]

/** K-32: kelompok gabung hanya G01, diisi otomatis tanpa pilihan. */
export const KODE_GABUNG = 'G01'
export const CATATAN_GABUNG = 'Bukti dan pelapor akan ditautkan ke kasus induk.'

/** CR-269 (K-53 butir 2, prototipe v31 `itkFields`): pengganti isian itikad buruk bila pelapor anonim (Tahap 2 dan 5). */
export const CATATAN_PELAPOR_ANONIM = 'Pelapor anonim: penilaian itikad buruk tidak dapat dicatat.'

/** Catatan dasar hukum Tahap 2 (CR-262; teks sama dengan prototipe v28). */
export const DASAR_JALUR = 'SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf c'
export const DASAR_KEWENANGAN =
  'PNS: PP 94/2021 Ps 27–29 · PPPK: Permenparekraf 10/2024 Ps 24 (tata cara mengikuti ketentuan PNS)'
export const DASAR_BENTURAN =
  'Acuan: SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf b dan e, serta huruf A angka 2 huruf c.'

// ------------------------------------------------------------------ Tahap 3–5 (MAKE-507, PRD §7.6; prototipe v28 `fieldsHtml`)

export const OPSI_PELAKSANAAN = [
  { value: 'bap', label: 'Terlapor diperiksa; hasil dituangkan dalam BAP' },
  { value: 'tanpa', label: 'Terlapor tidak hadir pada panggilan kedua; tanpa pemeriksaan' },
]
/** K-42: indikasi pidana wajib dijawab eksplisit, tanpa pilihan bawaan. */
export const OPSI_INDIKASI_PIDANA = [
  { value: 'tidak', label: 'Tidak ada' },
  { value: 'ada', label: 'Ada; koordinasi APIP dan penerusan kepada aparat berwenang' },
]
export const OPSI_REKOMENDASI = [
  { value: 'terbukti', label: 'Terbukti' },
  { value: 'tidak_terbukti', label: 'Tidak terbukti' },
]
export const OPSI_DAMPAK = [
  { value: 'unit', label: 'Unit kerja' },
  { value: 'instansi', label: 'Instansi' },
  { value: 'negara', label: 'Negara' },
]
/** Cadangan bila `referensi.keterkaitan` belum ada. */
export const OPSI_KETERKAITAN = [
  { value: 'sangat_kuat', label: 'Sangat kuat' },
  { value: 'kuat', label: 'Kuat' },
  { value: 'pendukung', label: 'Pendukung' },
  { value: 'tidak_terkait', label: 'Tidak terkait Tabel 1' },
]
/** K-46 (DBV-505): kode pola "Di luar Tabel 1 (lainnya)", keterkaitannya, dan batas uraian perbuatan. */
export const POLA_LAINNYA = 0
export const KETERKAITAN_TIDAK_TERKAIT = 'tidak_terkait'
export const MAKS_URAIAN_POLA = 200
export const LABEL_POLA_LAINNYA = 'Di luar Tabel 1 (lainnya)'
export const DASAR_POLA_LAINNYA = 'Tabel 1 hanya alat bantu identifikasi awal (SK 116 Lamp. huruf B dan C angka 2 huruf a–b).'
export const CATATAN_POLA_LAINNYA =
  'Ketentuan diisi manual (SK 116 Lamp. huruf B dan C angka 2 huruf a–b: Tabel 1 hanya alat bantu identifikasi awal).'
export const DASAR_PELAKSANAAN = 'SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf g'
export const DASAR_INDIKASI = 'Arah tindak lanjut Tabel 1 SK Sesmen 116/2026'
export const CATATAN_TANPA_PERIKSA =
  'Hukuman dijatuhkan berdasarkan alat bukti dan keterangan yang ada. BAP (D3.3) tidak diwajibkan; lampirkan berita acara ketidakhadiran pada daftar bukti (D3.4).'
export const CATATAN_SURAT_TUGAS =
  'Ganti dengan surat tugas perubahan bila susunan tim pemeriksa berubah (alasan K04). Alasan lain tetap dapat dicatat sesuai dokumen, dengan peringatan.'
export const KODE_SURAT_TUGAS = 'D2.2'
/** Penyisiran 4 (CR-412): sama dengan BE `KasusDisiplin::PESAN_SURAT_TUGAS`. */
export const PESAN_SURAT_TUGAS =
  'Surat tugas pemeriksaan (D2.2) diganti di Tahap 3 dengan alasan selain K04 (perubahan susunan tim pemeriksa); pastikan sesuai dokumen.'

/** CR-266: D5.1 (keputusan) disalin ke lampiran riwayat hukdis di Tahap 7; batas = aturan lampiran `Hukdis` (BE satu sumber). */
export const KODE_SK = 'D5.1'
export const CATATAN_SK_RIWAYAT = 'Maks. 5 MB (jpg, jpeg, png, gif, pdf): berkas ini dilampirkan ke riwayat hukuman disiplin pegawai.'

export const PERATURAN: Peraturan[] = ['PP 94/2021', 'Permenparekraf 10/2024']
/** Nama lengkap peraturan untuk diktum (prototipe `PERN`, BE `ketDiktum()`). */
export const NAMA_PERATURAN: Record<Peraturan, string> = {
  'PP 94/2021': 'Peraturan Pemerintah Nomor 94 Tahun 2021',
  'Permenparekraf 10/2024':
    'Peraturan Menteri Pariwisata dan Ekonomi Kreatif/Kepala Badan Pariwisata dan Ekonomi Kreatif Nomor 10 Tahun 2024',
}
export const MAKS_KETENTUAN = 20
export const CATATAN_SARAN_PNS = 'Padanan PP 94/2021. Pilih hanya ketentuan yang terbukti dalam pemeriksaan.'
export const CATATAN_SARAN_PPPK =
  'Tabel 1 memetakan ke PP 94/2021. Untuk PPPK ditampilkan larangan yang setara pada Permenparekraf 10/2024 Ps 4 (huruf sama dengan PP 94/2021 Ps 5); pasal kewajiban dan tingkat hukuman ditambahkan manual.'
export const CATATAN_BEBERAPA_KETENTUAN =
  'Bila ketentuan di atas merupakan beberapa pelanggaran yang berbeda, hanya satu hukuman terberat yang dijatuhkan.'

export const OPSI_USULAN: { value: UsulanTingkat; label: string }[] = [
  { value: 'ringan', label: 'Ringan' },
  { value: 'sedang', label: 'Sedang' },
  { value: 'berat', label: 'Berat' },
  { value: 'tidak_terbukti', label: 'Tidak terbukti' },
]
export const DASAR_PEJABAT = 'Aspek kepegawaian, kewenangan, dan dasar hukum ditelaah Biro SDMO dan Biro Umum dan Hukum'

export const OPSI_HASIL_KEPUTUSAN = [
  { value: 'terbukti', label: 'Terbukti — dijatuhi hukuman' },
  { value: 'tidak_terbukti', label: 'Tidak terbukti' },
]
export const OPSI_SEBAGAI = [
  { value: 'plt', label: 'Plt (Pelaksana Tugas)' },
  { value: 'plh', label: 'Plh (Pelaksana Harian)' },
  // CR-412 (K-58 butir J, DBV-512): pejabat definitif selain pejabat penetap; tanpa peringatan SE BKN.
  { value: 'definitif', label: 'Pejabat definitif lain' },
]
export const LABEL_TINGKAT: Record<TingkatHukuman, string> = { ringan: 'Ringan', sedang: 'Sedang', berat: 'Berat', sanksi_moral: 'Sanksi moral' }
export const LABEL_UPAYA: Record<string, string> = {
  keberatan: 'keberatan',
  banding: 'banding administratif',
  tidak_ada: 'tidak ada',
  belum_ditetapkan: 'belum ditetapkan',
}
/** K-44 (diputuskan Sahisnu 28-12-2026, CR-409): peringatan, bukan penolakan — teks sama dengan BE `PemeriksaanKeputusan::PESAN_PLT`. */
/** CR-410 (butir E, [P v31 t=5]): isian per kasus "Berdampak keuangan?". */
export const OPSI_BERDAMPAK_KEUANGAN = [
  { value: 'ya', label: 'Ya' },
  { value: 'tidak', label: 'Tidak' },
]
export const PESAN_PLT = 'Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan.'
/** CR-412 (K-58 butir K): terlapor berstatus tidak aktif — sama dengan BE `RegistrasiKasus::PESAN_TERLAPOR_TIDAK_AKTIF`. */
export const PESAN_TERLAPOR_TIDAK_AKTIF = 'Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin.'
export const LABEL_TIDAK_AKTIF = 'Tidak aktif di SIMPEG'

/** CR-409 (butir G): pencatatan upaya untuk jenis tanpa hak upaya (sama dengan BE `PenyampaianPenutupan::PESAN_TANPA_HAK_UPAYA`). */
export const PESAN_TANPA_HAK_UPAYA = 'Jenis hukuman ini tidak memberi hak upaya administratif; pemutus dapat menetapkan tidak dapat diterima.'
/** CR-409: judul ringkasan peringatan panel tahap (prinsip peringatan: tidak menghalangi penyelesaian tahap). */
export const JUDUL_PERINGATAN = 'Peringatan — periksa kembali kesesuaian dengan dokumen (tidak menghalangi penyelesaian tahap)'

/** CR-411 (K-58 butir F): sama dengan BE `PenyampaianPenutupan::PESAN_EFEKTIF_BERBEDA` (`%s` = tanggal hitungan). */
export const PESAN_EFEKTIF_BERBEDA = 'Tanggal efektif berbeda dari hitungan (%s); pastikan sesuai dokumen.'
export const MAKS_ALASAN_EFEKTIF = 500

/** CR-411 (K-58 butir H): sama dengan BE `PenyampaianPenutupan::PESAN_REALISASI_SEBELUM_EFEKTIF`. */
export const PESAN_REALISASI_SEBELUM_EFEKTIF =
  'Periode realisasi lebih awal dari bulan tanggal efektif; pastikan sesuai bukti realisasi (D8.2) dan isi alasan selisih periode.'
export const TINGKAT_BUKAN_PLT: string[] = ['sedang', 'berat']
export const CATATAN_PENANDATANGAN =
  'Isi hanya bila keputusan ditandatangani pejabat lain dari pejabat penetap: Plt, Plh, atau pejabat definitif lain. Menurut SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f, Plt/Plh hanya dapat menjatuhkan hukuman tingkat ringan; catat sesuai dokumen, aplikasi menampilkan peringatan.'
export const CATATAN_DITUNDA =
  'Belum berlaku. Jenis hukuman ini berlaku setelah PP Gaji dan Tunjangan (PP 94/2021 Ps 42). Saat ini gunakan padanannya: 6 bulan → penundaan KGB 1 tahun, 9 bulan → penundaan kenaikan pangkat 1 tahun, 12 bulan → penurunan pangkat 1 tahun (PerBKN 6/2022 Ps 62).'
export const CATATAN_TIDAK_TERBUKTI =
  'Terlapor dinyatakan tidak terbukti. Setelah keputusan disampaikan, Biro SDMO memulihkan data, status kepegawaian, dan nama baik secara kedinasan (SK Sesmen 116/2026 Lampiran huruf C angka 4 huruf g).'
export const CATATAN_ITIKAD =
  'Laporan yang tidak terbukti tidak dengan sendirinya menjadi dasar tindakan terhadap pelapor. Tandai hanya bila ada bukti laporan sengaja memuat keterangan palsu atau direkayasa untuk merugikan pihak lain (SK Sesmen 116/2026 Lampiran huruf C angka 4 huruf d dan f).'

/** Nama isian untuk daftar "Lengkapi: …" (`kurang.isian`). */
export const LABEL_ISIAN: Record<string, string> = {
  hasil: 'hasil verifikasi',
  kewenangan: 'kewenangan menangani',
  kode_alasan: 'kode alasan',
  tujuan_pengalihan: 'unit/instansi tujuan',
  id_kasus_induk: 'kasus induk',
  benturan: 'pernyataan benturan kepentingan',
  benturan_pihak: 'pihak yang terkena benturan',
  benturan_uraian: 'uraian benturan',
  benturan_tindak: 'tindak lanjut benturan',
  itikad_buruk_catatan: 'bukti dan dasar penilaian itikad buruk',
  pelaksanaan: 'pelaksanaan pemeriksaan',
  indikasi_pidana: 'indikasi pidana',
  pola_utama: 'pola perbuatan utama',
  pola_lainnya_uraian: 'uraian perbuatan (di luar Tabel 1)',
  keterkaitan: 'kategori keterkaitan',
  rekomendasi: 'rekomendasi',
  dampak: 'dampak',
  ketentuan: 'ketentuan yang dilanggar',
  usulan_tingkat: 'usulan tingkat hukuman',
  id_matriks: 'pejabat yang berwenang menetapkan',
  nomor: 'nomor keputusan',
  tanggal: 'tanggal keputusan',
  id_jenis_hukuman: 'jenis hukuman',
  pelanggaran: 'pelanggaran yang dilakukan',
  dampak_keuangan: 'dampak keuangan',
  berdampak_keuangan: 'berdampak keuangan (Ya/Tidak)',
  penandatangan: 'nama/jabatan penandatangan',
  penandatangan_sebagai: 'penandatangan sebagai (Plt/Plh/definitif)',
}

/** Label isian yang berbeda per tahap (kunci `kurang.isian` sama, mis. `hasil` Tahap 2 vs Tahap 5). */
export const LABEL_ISIAN_TAHAP: Record<number, Record<string, string>> = {
  5: { hasil: 'hasil keputusan' },
  6: {
    tgl_penyampaian: 'tanggal penyampaian',
    hadir: 'kehadiran terlapor',
    tgl_diterima: 'tanggal diterima terlapor',
    putusan: 'hasil putusan',
    nomor_putusan: 'nomor putusan',
    tgl_putusan: 'tanggal putusan',
    id_jenis_hukuman_pengganti: 'hukuman pengganti',
    tgl_berlaku: 'tanggal berlaku menurut putusan',
  },
  8: { periode_realisasi: 'periode realisasi pertama', nilai_potongan: 'nilai potongan/penyesuaian sesuai D8.2', alasan_terlambat: 'alasan selisih periode' },
  9: {
    cek_riwayat: 'daftar periksa: riwayat disiplin',
    cek_keuangan: 'daftar periksa: keuangan',
    cek_dokumen: 'daftar periksa: dokumen',
    cek_blokir: 'daftar periksa: pemblokiran',
    cek_pemulihan_nama_baik: 'pemulihan nama baik',
  },
}

/** Label `kurang.isian` mode koreksi/pemulihan (prototipe v31 `needs()` koreksi). */
export const LABEL_ISIAN_KOREKSI: Record<string, string> = {
  dasar: 'dasar koreksi',
  hasil: 'hasil koreksi',
  id_jenis_hukuman_pengganti: 'hukuman pengganti',
  tgl_mulai_benar: 'tanggal mulai yang benar',
  cek_riwayat: 'butir pemulihan riwayat',
  cek_blokir: 'butir pemulihan blokir',
  cek_keuangan: 'butir pemulihan keuangan',
}

/** Unggahan dokumen kasus (BE `DokumenKasus`, AC-D04.3). */
export const BERKAS_EKSTENSI = ['pdf', 'jpg', 'jpeg', 'png']
export const BERKAS_MAKS_MB = 10

/** Kelompok kode alasan untuk mengganti versi dokumen (K02–K04). */
export const KELOMPOK_VERSI = 'versi'

/**
 * CR-268 (K-48): KPI Tugas Saya "Mendekati tenggat" = sisa 0..n hari kerja. Salinan `KasusDisiplin::BATAS_MENDEKATI_TENGGAT_HK`
 * (konstanta kode, bukan parameter); hitungannya dari server (`kpi.mendekati_tenggat`), di sini hanya untuk label.
 */
export const BATAS_MENDEKATI_TENGGAT_HK = 2

// ------------------------------------------------------------------ irisan 4 (MAKE-511, PRD §7.10; prototipe v31)

/** Tahun pertama saringan periode (kontrak MAKE-510 asumsi 1: 2020..tahun berjalan). */
export const TAHUN_PERIODE_AWAL = 2020

export const CATATAN_ANONIM =
  'Angka di bawah 5 ditampilkan sebagai “<5” agar tidak dapat dikaitkan dengan orang tertentu. Kasus dihitung menurut tanggal registrasi.'

export const DESKRIPSI_DASHBOARD_ANONIM =
  'Statistik anonim penanganan disiplin di Kementerian Pariwisata. Hanya angka agregat, tanpa nama, NIP, unit, atau nomor kasus (SK Sesmen 116/2026 Lampiran huruf F angka 6).'

export const DESKRIPSI_DASHBOARD_PIC = 'Dashboard operasional untuk PIC Disiplin. Dihitung otomatis dari status dan tanggal dokumen di data kasus.'

export const DESKRIPSI_LAPORAN_ANONIM =
  'Pratinjau isi laporan statistik anonim: hanya angka agregat, tanpa nama, NIP, atau nomor kasus. SK Sesmen 116/2026 Lampiran huruf F angka 6 membolehkan hasil penanganan dikomunikasikan dalam bentuk statistik atau ringkasan anonim, dengan tetap menjaga kerahasiaan, asas praduga tidak bersalah, dan pelindungan data pribadi.'

export const CATATAN_LAPORAN_ANONIM = 'Kasus dihitung pada tanggal registrasi; keputusan pada tanggal penetapan; tahap pada tanggal selesai; keberatan/banding pada tanggal pengajuan.'

export const DESKRIPSI_LAPORAN_SEMESTER =
  'Indikator yang dihitung otomatis dari data sistem sebagai bahan laporan pelaksanaan yang disusun Biro SDMO paling sedikit setiap semester (SK Sesmen 116/2026 Lampiran huruf F angka 1). Indikator yang datanya berasal dari luar sistem dilengkapi manual oleh Biro SDMO.'

export const CATATAN_LAPORAN_SEMESTER =
  'Laporan semester ini disusun untuk monitoring dan evaluasi (F.1, F.5). Bila hasil penanganan dikomunikasikan ke luar, gunakan Unduh Laporan di Dashboard yang berisi statistik anonim (F.6).'

export const DESKRIPSI_VALIDASI =
  'Cek kelayakan administratif saat pengusulan promosi, mutasi, atau penugasan berisiko (SK Sesmen 116/2026 Lampiran huruf E angka 2).'

export const OPSI_JENIS_USULAN: { value: 'promosi' | 'mutasi' | 'penugasan_berisiko'; label: string }[] = [
  { value: 'promosi', label: 'Promosi' },
  { value: 'mutasi', label: 'Mutasi' },
  { value: 'penugasan_berisiko', label: 'Penugasan berisiko' },
]


export const LABEL_HASIL_VALIDASI: Record<string, { label: string; tone: 'success' | 'warning' | 'danger' }> = {
  dapat_diproses: { label: 'Dapat diproses', tone: 'success' },
  dapat_diproses_dengan_catatan: { label: 'Dapat diproses dengan catatan', tone: 'warning' },
  tidak_dapat_diproses: { label: 'Tidak dapat diproses lebih lanjut', tone: 'danger' },
}

export const LABEL_STATUS_BUTIR: Record<string, { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral' | 'info' }> = {
  diblokir: { label: 'Diblokir', tone: 'danger' },
  tidak_ada: { label: 'Tidak ada', tone: 'success' },
  peringatan: { label: 'Peringatan', tone: 'warning' },
  data_belum_tersedia: { label: 'Data belum tersedia', tone: 'neutral' },
  kebijakan_internal: { label: 'Mengikuti kebijakan internal yang berlaku', tone: 'neutral' },
}

export const DESKRIPSI_KEUANGAN =
  'Ringkasan dan daftar keputusan disiplin yang perlu ditindaklanjuti dalam pembayaran gaji atau tunjangan. Data minimum sesuai matriks hak akses; identitas pelapor dan dokumen pemeriksaan tidak ditampilkan.'

export const TUGAS_BIRO_KEUANGAN =
  'Jalankan potongan, penyesuaian, atau penghentian di aplikasi pembayaran mulai periode yang tercantum, lalu serahkan bukti realisasi (D8.2) kepada Biro SDMO.'

export const TONE_STATUS_KEUANGAN: Record<string, 'success' | 'warning' | 'info' | 'neutral' | 'danger'> = {
  perlu_tindak_lanjut: 'warning',
  potongan_berjalan: 'info',
  penyesuaian_berjalan: 'info',
  menunggu_tanggal_efektif: 'neutral',
  gaji_dihentikan: 'neutral',
  selesai: 'success',
  dibatalkan: 'danger',
}

export const PERAN_PETUGAS_LABEL: Record<'pic' | 'keuangan', string> = { pic: 'PIC Disiplin (Biro SDMO)', keuangan: 'Petugas Biro Keuangan' }

export const CATATAN_PETUGAS =
  'Petugas memakai akun pegawai SIMPEG biasa (UserLevel 2). Super Admin menugaskan pegawai sebagai PIC Disiplin atau Petugas Biro Keuangan; menu penanganan muncul bagi petugas yang terdaftar dan aktif. Penugasan ini terpisah dari petugas Halo Simpeg.'

export const CATATAN_PARAMETER =
  'Parameter berlabel “Kebijakan internal” tidak diatur SK Sesmen 116/2026; nilainya dipakai sementara agar tenggat dapat berjalan dan perlu ditetapkan Biro SDMO. Semua tenggat dihitung dalam hari kerja dan tidak menghitung hari libur nasional maupun cuti bersama (Master Data › Hari Libur). Perubahan langsung memengaruhi tanda lewat tenggat dan dashboard, dan tercatat di Jejak Audit.'

export const CATATAN_JENIS_HUKUMAN =
  'Daftar ini dipakai di Tahap 5 (pilihan jenis hukuman), dampak keputusan, upaya administratif yang tersedia bagi terlapor, dan pemblokiran layanan. Jenis yang sudah dipakai kasus tidak dapat diubah nama, masa, dan persentasenya agar keputusan lama tetap sesuai; nonaktifkan lalu tambah jenis baru. Setiap perubahan tercatat di Jejak Audit.'

export const CATATAN_MATRIKS =
  'Matriks ini menentukan kepada siapa keberatan diteruskan: pejabat yang menetapkan keputusan (dipilih di Tahap 4) dipasangkan dengan pejabat yang memutus keberatan. Banding administratif selalu diteruskan ke BPASN. Baris berstatus “Contoh” perlu ditetapkan Biro Hukum sebelum dapat dipilih di Tahap 4.'

export const ACUAN_MATRIKS =
  'Acuan: keberatan atas keputusan PPK diajukan kepada PPK; keberatan atas keputusan pejabat lain diajukan kepada atasan pejabat tersebut; banding administratif atas pemberhentian/pemutusan hubungan kerja diajukan kepada BPASN (PP 79/2021 Ps 3 dan Ps 10). Setiap perubahan tercatat di Jejak Audit.'

export const LABEL_UNTUK_HUKUMAN: Record<string, string> = { PNS: 'PNS', PPPK: 'PPPK', KE: 'Kode etik' }
export const LABEL_TINGKAT_HUKUMAN: Record<string, string> = { ringan: 'Ringan', sedang: 'Sedang', berat: 'Berat', sanksi_moral: 'Sanksi moral' }
export const LABEL_KELOMPOK_HUKUMAN: Record<string, string> = { berlaku: 'Berlaku saat ini', ditunda: 'Menunggu peraturan pelaksana' }
export const LABEL_UPAYA_HUKUMAN: Record<string, string> = {
  keberatan: 'Keberatan',
  banding: 'Banding administratif',
  tidak_ada: 'Tidak ada',
  belum_ditetapkan: 'Belum ditetapkan Biro Hukum',
}
export const LABEL_LEVEL_PENETAP: Record<string, string> = {
  ppk: 'PPK',
  jptm: 'JPT Madya',
  jptp: 'JPT Pratama',
  adm: 'Administrator',
  pgw: 'Pengawas',
  dir: 'Direktur Politeknik',
}
export const LABEL_PENETAPAN: Record<string, string> = { contoh: 'Contoh', ditetapkan: 'Ditetapkan Biro Hukum' }
export const LABEL_KELOMPOK_ALASAN: Record<string, string> = {
  hentikan: 'Dihentikan',
  alihkan: 'Dialihkan',
  gabung: 'Digabung',
  versi: 'Ganti versi dokumen',
}

/** Kolom jenis hukuman yang terkunci bila sudah dipakai kasus (K-5 = A; backend `JenisHukumanDisiplin::KUNCI`). */
export const ALASAN_KOLOM_TERKUNCI = 'Sudah dipakai kasus'

