/**
 * CR-228 (kunci pengajuan per field): pemetaan KELOMPOK isian backend (`KelompokBiodata`) → nama isian form Data Umum,
 * dipakai untuk (a) mengunci isian yang sedang ditinjau admin (`kolom_terkunci` dari `GET pegawai/{nip}`) dan
 * (b) menampilkan galat 422 per kelompok (`errors.<kelompok>`) pada isian form yang sesuai. Kelompok yang tidak ada di
 * peta memakai namanya sendiri sebagai nama isian (mis. `npwp`, `nik`, `email`).
 */
import { isApiError } from '@/lib/axios'

export const KETERANGAN_DITINJAU = 'Sedang ditinjau admin'
export const KETERANGAN_DIAJUKAN = 'Sedang diajukan pegawai'

export function teksKolomDiajukan(kolomDiajukan?: readonly string[] | null, labelKolom?: readonly string[]): string {
  if (kolomDiajukan === null) return 'Semua kolom (pengajuan lama)'
  return labelKolom?.join(', ') || '—'
}

/** Kelompok backend → isian form (hanya yang namanya berbeda atau berisi lebih dari satu isian). */
export const ISIAN_KELOMPOK: Record<string, readonly string[]> = {
  tempat_lahir: ['id_provinsi_lahir', 'provinsi_lahir_lain', 'id_kabupaten_kota_lahir', 'kabupaten_kota_lahir_lain'],
  agama: ['id_agama'],
  jenis_pegawai: ['id_jenis_pegawai'],
  jenis_kerabat: ['jenis_kerabat', 'jenis_kerabat_lain'],
  status_pegawai: ['status', 'id_jenis_status', 'tmt_status'],
}

/** Isian form milik satu kelompok. */
export const isianKelompok = (kelompok: string): readonly string[] => ISIAN_KELOMPOK[kelompok] ?? [kelompok]

/** Himpunan nama isian form yang terkunci untuk daftar kelompok `kolom_terkunci`. */
export function isianTerkunci(kolomTerkunci: readonly string[] | undefined | null): Set<string> {
  return new Set((kolomTerkunci ?? []).flatMap((k) => isianKelompok(k)))
}

/** Isian form → keterangan kunci, hanya untuk isian yang ada di `namaIsian`. */
export function petaKunci(
  kolomTerkunci: readonly string[] | undefined | null,
  namaIsian: readonly string[],
  keterangan = KETERANGAN_DITINJAU,
): Record<string, string> {
  const kunci = isianTerkunci(kolomTerkunci)
  return Object.fromEntries(namaIsian.filter((n) => kunci.has(n)).map((n) => [n, keterangan]))
}

/**
 * Pecah `errors` 422 (kunci = isian ATAU kelompok backend) menjadi galat per isian form dan galat umum. Kelompok berisi
 * beberapa isian (mis. `tempat_lahir`) ditampilkan di isian pertama miliknya yang ada di form; kunci yang bukan isian
 * maupun kelompok di form (mis. `biodata` untuk `tanpa_perubahan`) masuk galat umum.
 */
export function pecahGalatKelompok(errors: Record<string, string>, namaIsian: readonly string[]): { fields: Record<string, string>; general: string[] } {
  const fields: Record<string, string> = {}
  const general: string[] = []
  for (const [kunci, pesan] of Object.entries(errors)) {
    const sasaran = namaIsian.includes(kunci) ? kunci : isianKelompok(kunci).find((n) => namaIsian.includes(n) && ISIAN_KELOMPOK[kunci] !== undefined)
    // Pesan kedua untuk isian yang sama (atau tanpa isian di form) tidak dibuang: masuk galat umum.
    if (sasaran && !(sasaran in fields)) fields[sasaran] = pesan
    else general.push(pesan)
  }
  return { fields, general }
}

/** Galat 409 (pengajuan sudah diproses / berubah) atau 404 (ditarik) saat memproses → pesan server atau baku. */
export function galatKonflikProses(error: unknown): { jenis: 'konflik' | 'hilang'; pesan: string } | null {
  if (!isApiError(error)) return null
  if (error.status === 409) return { jenis: 'konflik', pesan: error.message || 'Pengajuan ini sudah diproses atau berubah. Muat ulang.' }
  if (error.status === 404) return { jenis: 'hilang', pesan: error.message || 'Data tidak ditemukan.' }
  return null
}
