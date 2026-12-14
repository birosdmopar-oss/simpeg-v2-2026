/**
 * Konstanta modul Disiplin Terintegrasi (PRD v1.2 §6.2, §7.3–7.4; prototipe v28 `ST`, `HOW`, `KEW`, `bkHtml`).
 * Opsi yang datang dari server (sumber, pola, kewenangan, kode alasan, jenis dokumen) dibaca dari `GET referensi`.
 */
import { Role, type RoleCode } from '@/features/auth/types'

import type { HasilVerifikasi, Keadaan, PelaporJenis, Saring } from './types'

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

/** Catatan dasar hukum Tahap 2 (CR-262; teks sama dengan prototipe v28). */
export const DASAR_JALUR = 'SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf c'
export const DASAR_KEWENANGAN =
  'PNS: PP 94/2021 Ps 27–29 · PPPK: Permenparekraf 10/2024 Ps 24 (tata cara mengikuti ketentuan PNS)'
export const DASAR_BENTURAN =
  'Acuan: SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf b dan e, serta huruf A angka 2 huruf c.'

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
}

/** Unggahan dokumen kasus (BE `DokumenKasus`, AC-D04.3). */
export const BERKAS_EKSTENSI = ['pdf', 'jpg', 'jpeg', 'png']
export const BERKAS_MAKS_MB = 10

/** Kelompok kode alasan untuk mengganti versi dokumen (K02–K04). */
export const KELOMPOK_VERSI = 'versi'
