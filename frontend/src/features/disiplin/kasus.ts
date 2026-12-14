/** Fungsi murni modul Disiplin: teks kelengkapan, validasi berkas klien, langkah 1–9, tenggat. */
import type { Step } from '@/shared/ui'

import { BERKAS_EKSTENSI, BERKAS_MAKS_MB, LABEL_ISIAN, NAMA_TAHAP } from './constants'
import type { IsianRegistrasi, Kasus, Keadaan, Kurang, KasusItem, Terlapor } from './types'

export const kurangKosong = (k: Kurang | null | undefined): boolean => !k || (k.isian.length === 0 && k.dokumen.length === 0)

/** Butir "Lengkapi: …" (prototipe `stagePanel`): dokumen lebih dulu, lalu isian berlabel. */
export function butirLengkapi(k: Kurang | null | undefined): string[] {
  if (!k) return []
  const butir: string[] = []
  if (k.dokumen.length > 0) butir.push(`dokumen ${k.dokumen.join(', ')}`)
  for (const isian of k.isian) butir.push(LABEL_ISIAN[isian] ?? isian)
  return butir
}

/** Validasi klien sebelum unggah (AC-D04.3): ekstensi pdf/jpg/jpeg/png, ≤ 10 MB, alasan versi saat mengganti. */
export function galatBerkas(berkas: File | null, mengganti: boolean, alasanVersi: string): Record<string, string> {
  const galat: Record<string, string> = {}
  if (!berkas) {
    galat.berkas = 'Pilih berkas yang akan diunggah.'
  } else {
    const ext = berkas.name.includes('.') ? (berkas.name.split('.').pop() ?? '').toLowerCase() : ''
    if (!BERKAS_EKSTENSI.includes(ext)) galat.berkas = `Jenis berkas tidak diizinkan (hanya ${BERKAS_EKSTENSI.join(', ')}).`
    else if (berkas.size > BERKAS_MAKS_MB * 1024 * 1024) galat.berkas = `Ukuran berkas melebihi ${BERKAS_MAKS_MB} MB.`
    else if (berkas.size === 0) galat.berkas = 'Berkas kosong.'
  }
  if (mengganti && alasanVersi === '') galat.alasan_versi = 'Alasan versi baru wajib dipilih.'
  return galat
}

/** Langkah 1–9 (prototipe `steps`): kasus tidak dilanjutkan berhenti di tahap terakhirnya. */
export function langkahKasus(tahap: number, keadaan: Keadaan): Step[] {
  return Object.entries(NAMA_TAHAP).map(([n, nama]) => {
    const i = Number(n)
    let state: Step['state'] = 'todo'
    if (keadaan === 'selesai' || i < tahap) state = 'done'
    else if (i === tahap) state = keadaan === 'berjalan' ? 'current' : 'done'
    return { label: `${i} ${nama}`, state }
  })
}

/**
 * Teks tenggat (CR-262): tanggal batas + sisa hari kerja, mis. "18 Des 2026 · sisa 5 HK"; bila lewat
 * "18 Des 2026 · Lewat 3 HK" (tanda, bukan penghalang — FD-19). Tanpa angka dari server, hanya tanggal.
 */
export function teksTenggat(
  batas: string | null | undefined,
  lewatHari: number | null | undefined,
  sisaHariKerja?: number | null,
): string {
  if (!batas) return '—'
  const tanggal = formatTanggal(batas)
  if (lewatHari && lewatHari > 0) return `${tanggal} · Lewat ${lewatHari} HK`
  if (sisaHariKerja !== null && sisaHariKerja !== undefined) return `${tanggal} · sisa ${sisaHariKerja} HK`
  return tanggal
}

/**
 * Dokumen Tahap 2 sesuai hasil verifikasi (CR-262, sama dengan `AlurKasus` dan prototipe `req()`): selalu D2.1;
 * lanjut + D2.2; hentikan/alihkan/gabung + D2.3. Tahap lain tidak disaring.
 */
export function dokumenSesuaiHasil(tahap: number, kode: string, hasil: string | null | undefined): boolean {
  if (tahap !== 2 || !/^D2\.[23]$/.test(kode)) return true
  if (kode === 'D2.2') return hasil === 'lanjut'
  return !!hasil && hasil !== 'lanjut'
}

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']

/** `YYYY-MM-DD` → "5 Jan 2026" tanpa konversi zona waktu. */
export function formatTanggal(tgl: string | null | undefined): string {
  if (!tgl) return '—'
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(tgl)
  if (!m) return tgl
  return `${Number(m[3])} ${BULAN[Number(m[2]) - 1] ?? m[2]} ${m[1]}`
}

/** Waktu ISO UTC → "5 Jan 2026 14.03" waktu lokal peramban. */
export function formatWaktu(iso: string | null | undefined): string {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getDate()} ${BULAN[d.getMonth()]} ${d.getFullYear()} ${pad(d.getHours())}.${pad(d.getMinutes())}`
}

/** Ukuran berkas manusiawi. */
export function formatUkuran(bytes: number): string {
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`
}

/** Tanggal hari ini (kalender lokal peramban) `YYYY-MM-DD`, tanpa `toISOString()`. */
export function hariIniLokal(d: Date = new Date()): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/** Pemeriksaan klien ringan isian Tahap 1 (wajib isi); aturan mengikat tetap di backend (AC-D03.1). */
export function periksaRegistrasi(isian: IsianRegistrasi, hariIni: string, pelaporTersimpan = false): Record<string, string> {
  const g: Record<string, string> = {}
  if (isian.sumber === null) g.sumber = 'Jenis sumber wajib dipilih.'
  if (isian.tgl_diterima === '') g.tgl_diterima = 'Tanggal informasi diterima wajib diisi.'
  else if (isian.tgl_diterima > hariIni) g.tgl_diterima = 'Tanggal tidak boleh melewati hari ini.'
  if (!pelaporTersimpan && isian.pelapor_jenis === 'pegawai' && isian.nip_pelapor.trim() === '') g.nip_pelapor = 'Pelapor wajib dipilih dari pencarian pegawai.'
  if (!pelaporTersimpan && isian.pelapor_jenis === 'manual' && isian.pelapor_nama.trim() === '') g.pelapor_nama = 'Nama pelapor wajib diisi.'
  if (isian.pelapor_jenis === 'anonim' && isian.asal_bukti.trim() === '') g.asal_bukti = 'Asal-usul bukti wajib diisi untuk laporan anonim.'
  if (isian.nip_terlapor.trim() === '') g.nip_terlapor = 'Terlapor wajib dipilih dari pencarian pegawai.'
  if (isian.uraian.trim() === '') g.uraian = 'Uraian singkat wajib diisi.'
  return g
}

/** Isian Tahap 1 dari kasus tersimpan (mode ubah, K-36); identitas pelapor tidak ada di detail (K-10). */
export function isianDariKasus(k: Kasus): IsianRegistrasi {
  return {
    sumber: k.sumber ?? null,
    nomor_sumber: k.nomor_sumber ?? '',
    tgl_diterima: k.tgl_diterima ?? '',
    pelapor_jenis: k.pelapor_jenis ?? 'anonim',
    nip_pelapor: '',
    pelapor_nama: '',
    pelapor_kontak: '',
    asal_bukti: k.asal_bukti ?? '',
    nip_terlapor: k.terlapor.nip,
    uraian: k.uraian ?? '',
  }
}

/**
 * Body PATCH Tahap 1 (K-36): hanya kolom yang berubah. Kolom pelapor hanya dikirim bila pelapor diganti, karena identitas
 * lama tidak dimuat (K-10) dan backend menggabungkan kolom yang tidak dikirim dengan nilai tersimpan.
 */
export function patchRegistrasi(awal: IsianRegistrasi, isian: IsianRegistrasi, pelaporDiganti: boolean): Record<string, unknown> {
  const patch: Record<string, unknown> = {}
  const teks = ['nomor_sumber', 'tgl_diterima', 'asal_bukti', 'nip_terlapor', 'uraian'] as const
  if (isian.sumber !== awal.sumber) patch.sumber = isian.sumber
  for (const k of teks) if (isian[k].trim() !== awal[k].trim()) patch[k] = isian[k].trim()
  if (pelaporDiganti) {
    patch.pelapor_jenis = isian.pelapor_jenis
    patch.nip_pelapor = isian.pelapor_jenis === 'pegawai' ? isian.nip_pelapor.trim() : null
    patch.pelapor_nama = isian.pelapor_jenis === 'manual' ? isian.pelapor_nama.trim() : null
    patch.pelapor_kontak = isian.pelapor_jenis === 'manual' ? isian.pelapor_kontak.trim() : null
  }
  return patch
}

/**
 * Kandidat kasus induk (K-37): kasus berjalan lain, kasus dengan terlapor yang sama di atas, lalu urutan daftar asal;
 * label "nomor · nama terlapor".
 */
export function opsiKasusInduk(kandidat: KasusItem[], kasus: Pick<Kasus, 'id' | 'terlapor'>): { value: string; label: string }[] {
  const lain = kandidat.filter((k) => k.id !== kasus.id)
  const sama = lain.filter((k) => k.terlapor.nip === kasus.terlapor.nip)
  const beda = lain.filter((k) => k.terlapor.nip !== kasus.terlapor.nip)
  return [...sama, ...beda].map((k) => ({ value: String(k.id), label: `${k.nomor} · ${k.terlapor.nama}` }))
}

/**
 * Status kepegawaian terlapor untuk kartu (K-41). Kartu Registrasi memakai `status_kepegawaian` dari server (CR-263: CPNS dari
 * master `pangkat.cpns`). Kartu Detail Kasus membaca snapshot kasus yang tidak menyimpan status: CPNS dikenali dari teks
 * pangkat/golongan snapshot yang memuat "CPNS" (golongan pangkat CPNS di master yang sama, mis. "Penata Muda (CPNS III/a)").
 */
export function statusKepegawaian(t: Pick<Terlapor, 'jenis_asn' | 'pangkat_gol' | 'status_kepegawaian'>): string {
  if (t.status_kepegawaian) return t.status_kepegawaian
  if (t.jenis_asn === 'PNS' && /\bCPNS\b/.test(t.pangkat_gol ?? '')) return 'CPNS'
  return t.jenis_asn
}
