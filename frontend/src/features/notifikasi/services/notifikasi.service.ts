/**
 * Klien F-08 Pusat Notifikasi (MAKE-085). `api` sudah membuka amplop `{status, data}` (interceptor), jadi service membaca
 * `res.data` langsung — BUKAN `res.data.data` (CR-059). Nilai dinormalkan di sini; halaman menerima nilai bertipe.
 *   GET    notifikasi/ringkasan                         kontrak lonceng
 *   GET    notifikasi?status=&page=&per_page=           daftar gabungan
 *   POST   notifikasi/baca                              `{ ids }` | `{ semua: true }` → `{ diubah }`
 *   DELETE notifikasi/{sumber}/{id}                     hapus dari daftar (riwayat saja)
 *   GET    notifikasi/butuh-approval?page=&per_page=    grup antrean + item riwayat (role 1/3)
 *   GET    notifikasi/butuh-approval/antrean?jenis=&unit=|satker=&search=&page=&per_page=  antrean terpadu (CR-240, role 1/3)
 *   GET    notifikasi/butuh-approval/antrean/xlsx?…    ekspor XLSX antrean (CR-240)
 *   GET    notifikasi/histori-approval?bulan=&page=     histori per bulan
 */
import { api } from '@/lib/axios'
import { ambilBerkas, type BerkasUnduhan } from '@/features/kepegawaian/services/berkasUnduhan'

import type {
  AntreanApproval,
  ButuhApproval,
  DaftarNotifikasi,
  GrupApproval,
  HistoriApproval,
  ItemAntrean,
  ItemApproval,
  ItemNotifikasi,
  OpsiLingkupAntrean,
  QueryAntrean,
  RingkasanNotifikasi,
  StatusDaftar,
} from '../types'

type Raw = Record<string, unknown>

const angka = (v: unknown): number => (typeof v === 'number' && Number.isFinite(v) ? v : Number(v ?? 0) || 0)
const angkaAtauNull = (v: unknown): number | null => (v === null || v === undefined ? null : angka(v))
const teks = (v: unknown): string => (v === null || v === undefined ? '' : String(v))
const teksAtauNull = (v: unknown): string | null => (v === null || v === undefined || v === '' ? null : String(v))
const daftar = (v: unknown): Raw[] => (Array.isArray(v) ? (v as Raw[]) : [])

export function normalisasiRingkasan(raw: Raw): RingkasanNotifikasi {
  return {
    notifikasi_belum_dibaca: angka(raw.notifikasi_belum_dibaca),
    butuh_approval: angka(raw.butuh_approval),
    akses_approval: raw.akses_approval === true,
    berita_belum_dibaca: angkaAtauNull(raw.berita_belum_dibaca),
    tiket_belum_dibaca: angkaAtauNull(raw.tiket_belum_dibaca),
    diperbarui_at: teks(raw.diperbarui_at),
  }
}

export function normalisasiItem(raw: Raw): ItemNotifikasi {
  return {
    id: teks(raw.id),
    sumber: teks(raw.sumber),
    judul: teks(raw.judul),
    keterangan: teks(raw.keterangan),
    status_label: teksAtauNull(raw.status_label),
    reason_note: teksAtauNull(raw.reason_note),
    url_fe: teks(raw.url_fe),
    dibaca: raw.dibaca === true,
    waktu: teksAtauNull(raw.waktu),
    dapat_dihapus: raw.dapat_dihapus === true,
  }
}

function normalisasiApproval(raw: Raw): ItemApproval {
  return {
    id: teks(raw.id),
    sumber: teks(raw.sumber),
    judul: teks(raw.judul),
    keterangan: teks(raw.keterangan),
    status_label: teksAtauNull(raw.status_label),
    nip: teksAtauNull(raw.nip),
    nama: teksAtauNull(raw.nama),
    url_fe: teks(raw.url_fe),
    waktu: teksAtauNull(raw.waktu),
  }
}

function normalisasiGrup(raw: Raw): GrupApproval {
  return { kode: teks(raw.kode), label: teks(raw.label), jumlah: angka(raw.jumlah), url_fe: teksAtauNull(raw.url_fe) }
}

function normalisasiItemAntrean(raw: Raw): ItemAntrean {
  const t = (raw.tautan ?? {}) as Raw
  return {
    ref: teks(raw.ref),
    jenis: teks(raw.jenis),
    label_jenis: teks(raw.label_jenis),
    id: angka(raw.id),
    nip: teks(raw.nip),
    nama: teks(raw.nama),
    satker: teksAtauNull(raw.satker),
    id_unit: angkaAtauNull(raw.id_unit),
    id_satker: angkaAtauNull(raw.id_satker),
    keterangan: teks(raw.keterangan),
    status: angka(raw.status),
    status_label: teks(raw.status_label),
    waktu: teksAtauNull(raw.waktu),
    versi: teksAtauNull(raw.versi),
    milik_sendiri: raw.milik_sendiri === true,
    tautan: { fe: teksAtauNull(t.fe), api_detail: teksAtauNull(t.api_detail), api_proses: teksAtauNull(t.api_proses) },
  }
}

function normalisasiLingkup(raw: Raw): OpsiLingkupAntrean {
  return {
    tipe: 'unit',
    id: angka(raw.id),
    label: teks(raw.label),
    satker: daftar(raw.satker).map((s) => ({ id: angka(s.id), label: teks(s.label) })),
  }
}

/** Buang parameter kosong supaya query bersih (`search=` kosong tidak dikirim). */
function paramAntrean(query: QueryAntrean): Record<string, string | number> {
  const p: Record<string, string | number> = {}
  if (query.jenis) p.jenis = query.jenis
  if (query.unit) p.unit = query.unit
  else if (query.satker) p.satker = query.satker
  if (query.search) p.search = query.search
  if (query.page) p.page = query.page
  if (query.per_page) p.per_page = query.per_page
  return p
}

export const notifikasiService = {
  async ringkasan(): Promise<RingkasanNotifikasi> {
    const res = await api.get<Raw>('/notifikasi/ringkasan')
    return normalisasiRingkasan(res.data ?? {})
  },

  async daftar(query: { status?: StatusDaftar; page?: number; per_page?: number } = {}): Promise<DaftarNotifikasi> {
    const res = await api.get<Raw>('/notifikasi', { params: query })
    const d = res.data ?? {}
    return {
      items: daftar(d.items).map(normalisasiItem),
      total: angka(d.total),
      belum_dibaca: angka(d.belum_dibaca),
      page: angka(d.page) || 1,
      per_page: angka(d.per_page) || 20,
    }
  },

  async baca(target: { ids: string[] } | { semua: true }): Promise<number> {
    const res = await api.post<Raw>('/notifikasi/baca', target)
    return angka(res.data?.diubah)
  },

  async hapus(id: string): Promise<void> {
    const [sumber, nomor] = id.split(':')
    await api.delete(`/notifikasi/${encodeURIComponent(sumber ?? '')}/${encodeURIComponent(nomor ?? '')}`)
  },

  async butuhApproval(query: { page?: number; per_page?: number } = {}): Promise<ButuhApproval> {
    const res = await api.get<Raw>('/notifikasi/butuh-approval', { params: query })
    const d = res.data ?? {}
    const r = d.riwayat as Raw | null | undefined
    return {
      total: angka(d.total),
      grup: daftar(d.grup).map(normalisasiGrup),
      riwayat: r
        ? { items: daftar(r.items).map(normalisasiApproval), total: angka(r.total), page: angka(r.page) || 1, per_page: angka(r.per_page) || 20 }
        : null,
    }
  },

  async antrean(query: QueryAntrean = {}): Promise<AntreanApproval> {
    const res = await api.get<Raw>('/notifikasi/butuh-approval/antrean', { params: paramAntrean(query) })
    const d = res.data ?? {}
    const jumlah: Record<string, number> = {}
    for (const [k, v] of Object.entries((d.jumlah_per_jenis ?? {}) as Raw)) jumlah[k] = angka(v)
    return {
      items: daftar(d.items).map(normalisasiItemAntrean),
      total: angka(d.total),
      page: angka(d.page) || 1,
      per_page: angka(d.per_page) || 20,
      jumlah_per_jenis: jumlah,
      opsi_jenis: daftar(d.opsi_jenis).map((o) => ({ kode: teks(o.kode), label: teks(o.label) })),
      opsi_lingkup: daftar(d.opsi_lingkup).map(normalisasiLingkup),
    }
  },

  /** Ekspor XLSX antrean (filter sama, tanpa paginasi); galat 422/429 diurai dari body blob (`ambilBerkas`). */
  async unduhAntrean(query: QueryAntrean = {}): Promise<BerkasUnduhan> {
    // Tanpa paginasi: `page`/`per_page` tidak ikut dikirim.
    return ambilBerkas('/notifikasi/butuh-approval/antrean/xlsx', 'butuh_approval', paramAntrean({ ...query, page: undefined, per_page: undefined }))
  },

  async historiApproval(query: { bulan?: string; page?: number; per_page?: number } = {}): Promise<HistoriApproval> {
    const res = await api.get<Raw>('/notifikasi/histori-approval', { params: query })
    const d = res.data ?? {}
    return {
      bulan: teks(d.bulan),
      pilihan_bulan: Array.isArray(d.pilihan_bulan) ? d.pilihan_bulan.map(String) : [],
      items: daftar(d.items).map(normalisasiApproval),
      total: angka(d.total),
      page: angka(d.page) || 1,
      per_page: angka(d.per_page) || 20,
    }
  },
}
