/**
 * Klien API modul Disiplin Terintegrasi (`api/v1/disiplin`, README kontrak MAKE-503/MAKE-504). Interceptor `@/lib/axios`
 * sudah membuka amplop, jadi `data` di sini = isi `data` backend. Galat dinormalisasi `ApiError`; kode galat (`code`) dan
 * `errors.kurang` dibaca lewat `kodeGalat` / `kurangDariGalat`.
 */
import { ambilBerkas, type BerkasUnduhan } from '@/features/kepegawaian/services/berkasUnduhan'
import { api, isApiError } from '@/lib/axios'

import type {
  DetailKasus,
  Dokumen,
  Halaman,
  IsianRegistrasi,
  KasusItem,
  Kurang,
  PegawaiRingkas,
  Pelapor,
  ReferensiDisiplin,
  RiwayatKasus,
  Saring,
  SayaDisiplin,
  Terlapor,
  Tugas,
  UnggahDokumen,
} from '../types'

export const BASIS_DISIPLIN = '/disiplin'

export interface FilterKasus {
  q?: string
  tahap?: number | null
  saring?: Saring
  page?: number
  per_page?: number
}

/** Parameter kosong tidak dikirim; teks di-trim. */
function params(filter: object): Record<string, string | number> {
  const hasil: Record<string, string | number> = {}
  for (const [k, v] of Object.entries(filter)) {
    if (v === undefined || v === null) continue
    if (typeof v === 'string' && v.trim() === '') continue
    hasil[k] = typeof v === 'string' ? v.trim() : (v as number)
  }
  return hasil
}

/** Body registrasi: kolom pelapor yang tidak sesuai jenisnya tidak dikirim (AC-D03.11). */
export function bodyRegistrasi(isian: IsianRegistrasi): Record<string, unknown> {
  const body: Record<string, unknown> = {
    sumber: isian.sumber,
    nomor_sumber: isian.nomor_sumber.trim(),
    tgl_diterima: isian.tgl_diterima,
    pelapor_jenis: isian.pelapor_jenis,
    asal_bukti: isian.asal_bukti.trim(),
    nip_terlapor: isian.nip_terlapor.trim(),
    uraian: isian.uraian.trim(),
  }
  if (isian.pelapor_jenis === 'pegawai') body.nip_pelapor = isian.nip_pelapor.trim()
  if (isian.pelapor_jenis === 'manual') {
    body.pelapor_nama = isian.pelapor_nama.trim()
    body.pelapor_kontak = isian.pelapor_kontak.trim()
  }
  return body
}

export const disiplinService = {
  async saya(): Promise<SayaDisiplin> {
    const { data } = await api.get<SayaDisiplin>(`${BASIS_DISIPLIN}/saya`)
    return data
  },

  async referensi(): Promise<ReferensiDisiplin> {
    const { data } = await api.get<ReferensiDisiplin>(`${BASIS_DISIPLIN}/referensi`)
    return data
  },

  async tugas(page = 1, perPage = 20): Promise<Tugas> {
    const { data } = await api.get<Tugas>(`${BASIS_DISIPLIN}/tugas`, { params: { page, per_page: perPage } })
    return data
  },

  async daftar(filter: FilterKasus): Promise<Halaman<KasusItem>> {
    const { data } = await api.get<Halaman<KasusItem>>(`${BASIS_DISIPLIN}/kasus`, { params: params(filter) })
    return data
  },

  /**
   * K-35: pencarian pegawai aktif (PIC; min. 3 huruf, maks 6). CR-261: hanya terlapor yang disaring (`untuk=terlapor`, PNS
   * termasuk CPNS / PPPK); pelapor dicari tanpa `untuk` (semua pegawai aktif).
   */
  async cariPegawai(q: string, untuk: 'terlapor' | 'pelapor'): Promise<PegawaiRingkas[]> {
    const params = untuk === 'terlapor' ? { q: q.trim(), untuk } : { q: q.trim() }
    const { data } = await api.get<{ items: PegawaiRingkas[] }>(`${BASIS_DISIPLIN}/pegawai`, { params })
    return data.items
  },

  /** CR-262 (K-41): kartu terlapor dari snapshot registrasi (status kepegawaian, pangkat/golongan, atasan langsung). */
  async kartuTerlapor(nip: string): Promise<Terlapor> {
    const { data } = await api.get<Terlapor>(`${BASIS_DISIPLIN}/pegawai/${encodeURIComponent(nip)}`)
    return data
  },

  async registrasi(isian: IsianRegistrasi): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus`, bodyRegistrasi(isian))
    return data
  },

  async detail(id: number): Promise<DetailKasus> {
    const { data } = await api.get<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}`)
    return data
  },

  /** K-10: identitas pelapor hanya lewat endpoint terpisah yang dicatat di audit. */
  async pelapor(id: number): Promise<Pelapor> {
    const { data } = await api.get<Pelapor>(`${BASIS_DISIPLIN}/kasus/${id}/pelapor`)
    return data
  },

  async isian(id: number, tahap: number, isian: Record<string, unknown>): Promise<DetailKasus> {
    const { data } = await api.patch<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/isian`, { ...isian, tahap })
    return data
  },

  async selesaikan(id: number, tahap: number): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/selesaikan`, { tahap })
    return data
  },

  async bukaKembali(id: number, alasan: string): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/buka-kembali`, { alasan: alasan.trim() })
    return data
  },

  async unggahDokumen(id: number, isian: UnggahDokumen): Promise<Dokumen> {
    const form = new FormData()
    form.append('kode', isian.kode)
    if (isian.nomor.trim() !== '') form.append('nomor', isian.nomor.trim())
    if (isian.tanggal !== '') form.append('tanggal', isian.tanggal)
    if (isian.penandatangan.trim() !== '') form.append('penandatangan', isian.penandatangan.trim())
    if (isian.alasan_versi !== '') form.append('alasan_versi', isian.alasan_versi)
    form.append('berkas', isian.berkas)
    const { data } = await api.post<Dokumen>(`${BASIS_DISIPLIN}/kasus/${id}/dokumen`, form)
    return data
  },

  /** Berkas dokumen (audit unduh di backend); nama dari `Content-Disposition`, cadangan `nama_berkas` DTO. */
  unduhBerkas(id: number, dok: Pick<Dokumen, 'id' | 'nama_berkas'>): Promise<BerkasUnduhan> {
    return ambilBerkas(`${BASIS_DISIPLIN}/kasus/${id}/dokumen/${dok.id}/berkas`, dok.nama_berkas.replace(/\.[^.]+$/, ''))
  },

  async riwayat(id: number): Promise<RiwayatKasus> {
    const { data } = await api.get<RiwayatKasus>(`${BASIS_DISIPLIN}/kasus/${id}/riwayat`)
    return data
  },
}

function badanGalat(err: unknown): { code?: unknown; errors?: unknown } | undefined {
  if (!isApiError(err)) return undefined
  const data = err.original.response?.data as unknown
  return data !== null && typeof data === 'object' ? (data as { code?: unknown; errors?: unknown }) : undefined
}

/** Kode galat snake_case dari badan respons (mis. `tahap_berubah`, `tahap_belum_lengkap`), atau null. */
export function kodeGalat(err: unknown): string | null {
  const code = badanGalat(err)?.code
  return typeof code === 'string' ? code : null
}

const daftarTeks = (v: unknown): string[] => (Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string') : [])

/** `errors.kurang` dari 422 `tahap_belum_lengkap`, atau null. */
export function kurangDariGalat(err: unknown): Kurang | null {
  const errors = badanGalat(err)?.errors
  if (errors === null || typeof errors !== 'object' || !('kurang' in errors)) return null
  const kurang = (errors as { kurang: unknown }).kurang
  if (kurang === null || typeof kurang !== 'object') return null
  return { isian: daftarTeks((kurang as Kurang).isian), dokumen: daftarTeks((kurang as Kurang).dokumen) }
}

/** Galat per kolom (`errors.<kolom>` berupa teks atau daftar teks) → teks pertama per kolom. */
export function galatKolom(err: unknown): Record<string, string> {
  const errors = badanGalat(err)?.errors
  const hasil: Record<string, string> = {}
  if (errors === null || typeof errors !== 'object') return hasil
  for (const [k, v] of Object.entries(errors as Record<string, unknown>)) {
    if (typeof v === 'string') hasil[k] = v
    else if (Array.isArray(v) && typeof v[0] === 'string') hasil[k] = v[0]
  }
  return hasil
}

export function pesanGalat(err: unknown, cadangan: string): string {
  return isApiError(err) && err.message !== '' ? err.message : cadangan
}
