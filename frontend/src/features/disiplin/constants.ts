/**
 * Konstanta modul Disiplin Terintegrasi (PRD v1.2 §6.2, §7.3–7.4; prototipe v28 `ST`, `HOW`, `KEW`, `bkHtml`).
 * Opsi yang datang dari server (sumber, pola, kewenangan, kode alasan, jenis dokumen) dibaca dari `GET referensi`.
 */
import { Role, type RoleCode } from '@/features/auth/types'

import type { HasilVerifikasi, Keadaan, PelaporJenis, Peraturan, Saring, TingkatHukuman, UsulanTingkat } from './types'

/** Role akun petugas (backend `Config\Disiplin::$rolePetugas`, K-19 = A). Gerbang kasar; peran dicek lewat `GET saya`. */
export const DISIPLIN_PETUGAS_ROLES: readonly RoleCode[] = [Role.PEGAWAI]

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
}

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
export const CATATAN_SURAT_TUGAS = 'Ganti dengan surat tugas perubahan bila susunan tim pemeriksa berubah (alasan K04).'
export const KODE_SURAT_TUGAS = 'D2.2'
export const ALASAN_SURAT_TUGAS = 'K04'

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
]
export const LABEL_TINGKAT: Record<TingkatHukuman, string> = { ringan: 'Ringan', sedang: 'Sedang', berat: 'Berat', sanksi_moral: 'Sanksi moral' }
export const LABEL_UPAYA: Record<string, string> = {
  keberatan: 'keberatan',
  banding: 'banding administratif',
  tidak_ada: 'tidak ada',
  belum_ditetapkan: 'belum ditetapkan',
}
/** K-44 (CR-265): SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f — teks sama dengan pesan 422 backend. */
export const PESAN_PLT = 'Plt/Plh hanya dapat menjatuhkan hukuman disiplin tingkat ringan (SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f).'
export const TINGKAT_BUKAN_PLT: string[] = ['sedang', 'berat']
export const CATATAN_PENANDATANGAN =
  'Isi hanya bila keputusan ditandatangani pejabat lain dari pejabat penetap (Plt/Plh). Plt/Plh hanya dapat menjatuhkan hukuman tingkat ringan (SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f).'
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
  penandatangan: 'nama/jabatan penandatangan',
  penandatangan_sebagai: 'penandatangan sebagai Plt/Plh',
}

/** Label isian yang berbeda per tahap (kunci `kurang.isian` sama, mis. `hasil` Tahap 2 vs Tahap 5). */
export const LABEL_ISIAN_TAHAP: Record<number, Record<string, string>> = {
  5: { hasil: 'hasil keputusan' },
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
