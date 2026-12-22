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
 *   GET    notifikasi/pengajuan?jenis=&status=&q=&page=&per_page=   History Pengajuan pegawai (CR-242, role 2/6/7)
 *   GET    notifikasi/pengajuan/{jenis}/{id}            Detail Pengajuan (CR-242)
 *   GET    notifikasi/approval/{jenis}/{id}             Detail Review / Detail History (CR-241, role 1/3)
 *   GET    notifikasi/approval/{jenis}/{id}/berkas/{kunci}  unduh berkas lingkup proses (CR-241, K-10)
 */
import { api } from '@/lib/axios'
import { ambilBerkas, type BerkasUnduhan } from '@/features/kepegawaian/services/berkasUnduhan'

import { pathAman } from '../pengajuan'

import type {
  AntreanApproval,
  BerkasApproval,
  BerkasPengajuan,
  ButuhApproval,
  DaftarNotifikasi,
  DaftarPengajuan,
  DetailApproval,
  DetailPengajuan,
  GrupApproval,
  HistoriApproval,
  QueryHistori,
  ItemAntrean,
  ItemApproval,
  ItemNotifikasi,
  ItemPengajuan,
  OpsiLingkupAntrean,
  QueryAntrean,
  QueryPengajuan,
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
    pengajuan_belum_dibaca: angkaAtauNull(raw.pengajuan_belum_dibaca),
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

function namaApprover(v: unknown): { nama: string } | null {
  const ap = v as Raw | null | undefined
  return ap && teks(ap.nama) !== '' ? { nama: teks(ap.nama) } : null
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
    jenis: teksAtauNull(raw.jenis),
    id_baris: raw.id_baris === null || raw.id_baris === undefined ? null : angka(raw.id_baris),
    approver: namaApprover(raw.approver),
    reason_note: teksAtauNull(raw.reason_note),
    url_detail_fe: teksAtauNull(raw.url_detail_fe),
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

export function normalisasiPengajuan(raw: Raw): ItemPengajuan {
  const st = angka(raw.status)
  return {
    id: teks(raw.id),
    jenis: teks(raw.jenis),
    kelompok: teks(raw.kelompok),
    label_jenis: teks(raw.label_jenis),
    ringkasan: teksAtauNull(raw.ringkasan),
    status: (st === 1 || st === 2 || st === 3 ? st : 0) as ItemPengajuan['status'],
    status_label: teks(raw.status_label),
    tanggal_pengajuan: teksAtauNull(raw.tanggal_pengajuan),
    tanggal_diproses: teksAtauNull(raw.tanggal_diproses),
    reason_note: teksAtauNull(raw.reason_note),
    dibaca: raw.dibaca === true ? true : raw.dibaca === false ? false : null,
    url_fe: teks(raw.url_fe),
  }
}

function normalisasiDetailPengajuan(raw: Raw): DetailPengajuan {
  const ap = raw.approver as Raw | null | undefined
  const perubahan = Array.isArray(raw.perubahan) ? (raw.perubahan as Raw[]) : null
  return {
    ...normalisasiPengajuan(raw),
    approver: ap && teks(ap.nama) !== '' ? { nama: teks(ap.nama) } : null,
    nilai_diajukan: daftar(raw.nilai_diajukan).map((n) => ({ field: teks(n.field), label: teks(n.label), nilai: n.nilai ?? null, nilai_tampil: teksAtauNull(n.nilai_tampil) })),
    perubahan: perubahan === null ? null : perubahan.map((p) => ({ field: teks(p.field), label: teks(p.label), lama: p.lama ?? null, baru: p.baru ?? null, lama_tampil: teksAtauNull(p.lama_tampil), baru_tampil: teksAtauNull(p.baru_tampil) })),
    berkas: daftar(raw.berkas).map((b): BerkasPengajuan => ({ label: teks(b.label), nama_berkas: teks(b.nama_berkas), format: teksAtauNull(b.format), url_unduh: teks(b.url_unduh) })),
    url_kelola_data: teks(raw.url_kelola_data),
  }
}

const STATE_TAHAP = ['done', 'current', 'todo', 'rejected'] as const

/** CR-241: detail seragam (bentuk datar sejajar CR-242). Status di luar 0–3 → 0; state tahap tak dikenal → `todo`. */
export function normalisasiDetailApproval(raw: Raw): DetailApproval {
  const dasar = normalisasiPengajuan(raw)
  const perubahan = Array.isArray(raw.perubahan) ? (raw.perubahan as Raw[]) : null
  const tautan = (raw.tautan ?? {}) as Raw
  return {
    id: dasar.id,
    id_baris: angka(raw.id_baris),
    jenis: dasar.jenis,
    kelompok: dasar.kelompok,
    label_jenis: dasar.label_jenis,
    ringkasan: dasar.ringkasan,
    status: dasar.status,
    status_label: dasar.status_label,
    tanggal_pengajuan: dasar.tanggal_pengajuan,
    tanggal_diproses: dasar.tanggal_diproses,
    reason_note: dasar.reason_note,
    approver: namaApprover(raw.approver),
    nip: teks(raw.nip),
    nama: teks(raw.nama),
    satker: teksAtauNull(raw.satker),
    milik_sendiri: raw.milik_sendiri === true,
    versi: teksAtauNull(raw.versi),
    nilai_diajukan: daftar(raw.nilai_diajukan).map((n) => ({ field: teks(n.field), label: teks(n.label), nilai: n.nilai ?? null, nilai_tampil: teksAtauNull(n.nilai_tampil) })),
    perubahan:
      perubahan === null
        ? null
        : perubahan.map((p) => ({
            field: teks(p.field),
            label: teks(p.label),
            lama: p.lama ?? null,
            baru: p.baru ?? null,
            lama_tampil: teksAtauNull(p.lama_tampil),
            baru_tampil: teksAtauNull(p.baru_tampil),
          })),
    berkas: daftar(raw.berkas).map((b): BerkasApproval => ({ label: teks(b.label), nama_berkas: teks(b.nama_berkas), format: teksAtauNull(b.format), url_unduh: teks(b.url_unduh) })),
    tahap: daftar(raw.tahap).map((t) => ({
      kode: teks(t.kode),
      label: teks(t.label),
      state: (STATE_TAHAP as readonly string[]).includes(teks(t.state)) ? (teks(t.state) as (typeof STATE_TAHAP)[number]) : 'todo',
      nama_petugas: teksAtauNull(t.nama_petugas),
      waktu: teksAtauNull(t.waktu),
    })),
    aksi: { proses: ((raw.aksi ?? {}) as Raw).proses === true },
    tautan: { api_proses: teksAtauNull(tautan.api_proses), fe_sumber: teksAtauNull(tautan.fe_sumber) },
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

  /** CR-242: daftar History Pengajuan milik pegawai; parameter kosong tidak dikirim. */
  async pengajuan(query: QueryPengajuan = {}): Promise<DaftarPengajuan> {
    const params: Record<string, string | number> = {}
    if (query.jenis && query.jenis !== 'semua') params.jenis = query.jenis
    if (query.status) params.status = query.status
    if (query.q && query.q.trim() !== '') params.q = query.q.trim()
    if (query.page) params.page = query.page
    if (query.per_page) params.per_page = query.per_page
    const res = await api.get<Raw>('/notifikasi/pengajuan', { params })
    const d = res.data ?? {}
    const j = (d.jumlah_per_status ?? {}) as Raw
    return {
      items: daftar(d.items).map(normalisasiPengajuan),
      total: angka(d.total),
      page: angka(d.page) || 1,
      per_page: angka(d.per_page) || 10,
      jumlah_per_status: { menunggu: angka(j.menunggu), disetujui: angka(j.disetujui), ditolak: angka(j.ditolak) },
    }
  },

  /** CR-242: Detail Pengajuan (404 bila bukan milik / bukan pengajuan). Tidak menandai dibaca. */
  async detailPengajuan(jenis: string, id: string | number): Promise<DetailPengajuan> {
    const res = await api.get<Raw>(`/notifikasi/pengajuan/${encodeURIComponent(jenis)}/${encodeURIComponent(String(id))}`)
    return normalisasiDetailPengajuan(res.data ?? {})
  },

  /** CR-242: unduh berkas pengajuan lewat endpoint yang sudah ada (`url_unduh` relatif baseURL api/v1). */
  async unduhBerkasPengajuan(berkas: BerkasPengajuan): Promise<BerkasUnduhan> {
    // CR-242 R1 (F-4): hanya path relatif aman — URL absolut/`//host` ditolak supaya request tidak keluar dari baseURL api/v1.
    const url = pathAman(berkas.url_unduh)
    if (url === null) throw new Error('Alamat berkas tidak valid.')
    return ambilBerkas(url, berkas.nama_berkas || 'berkas')
  },

  /** CR-241: Detail Review / Detail History (role 1/3, lingkup proses; 404 di luar lingkup). `id` = bagian id dari `jenis:id`. */
  async detailApproval(jenis: string, id: string | number): Promise<DetailApproval> {
    const res = await api.get<Raw>(`/notifikasi/approval/${encodeURIComponent(jenis)}/${encodeURIComponent(String(id))}`)
    return normalisasiDetailApproval(res.data ?? {})
  },

  /**
   * CR-241: proses lewat `tautan.api_proses` apa adanya (tanpa cabang per jenis): body `{aksi, reason_note, versi}` →
   * 409 `pengajuan_berubah`/`pengajuan_sudah_diproses`, 404 ditarik (CR-228). Path wajib relatif aman.
   */
  async prosesApproval(detail: DetailApproval, payload: { aksi: 'setujui' | 'tolak'; reason_note: string }): Promise<void> {
    const url = pathAman(detail.tautan.api_proses ? `/${detail.tautan.api_proses.replace(/^\/+/, '')}` : null)
    if (url === null) throw new Error('Alamat proses tidak valid.')
    await api.post(url, { ...payload, versi: detail.versi })
  },

  /** CR-241: unduh berkas lewat endpoint berlingkup proses (`url_unduh`, K-10). */
  async unduhBerkasApproval(berkas: BerkasApproval): Promise<BerkasUnduhan> {
    const url = pathAman(berkas.url_unduh)
    if (url === null) throw new Error('Alamat berkas tidak valid.')
    return ambilBerkas(url, berkas.nama_berkas || berkas.label || 'berkas')
  },

  async historiApproval(query: QueryHistori = {}): Promise<HistoriApproval> {
    const res = await api.get<Raw>('/notifikasi/histori-approval', { params: query })
    const d = res.data ?? {}
    return {
      bulan: teks(d.bulan),
      pilihan_bulan: Array.isArray(d.pilihan_bulan) ? d.pilihan_bulan.map(String) : [],
      items: daftar(d.items).map(normalisasiApproval),
      total: angka(d.total),
      page: angka(d.page) || 1,
      per_page: angka(d.per_page) || 20,
      jumlah_per_jenis: Object.fromEntries(Object.entries((d.jumlah_per_jenis ?? {}) as Raw).map(([k, v]) => [k, angka(v)])),
      opsi_jenis: daftar(d.opsi_jenis).map((o) => ({ kode: teks(o.kode), label: teks(o.label) })),
      opsi_lingkup: daftar(d.opsi_lingkup).map(normalisasiLingkup),
    }
  },
}
