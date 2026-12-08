/**
 * Klien endpoint statistik F-03 (MAKE-036, CR-224/CR-225) lewat `api` (`@/lib/axios`, ADR-022):
 *   GET statistik/lingkup         lingkup yang boleh dipilih akun
 *   GET statistik/{jenis}         data statistik (`lingkup`, `id`); `detail-jf` berbentuk pohon
 *   GET statistik/{jenis}/xlsx    unduh XLSX (blob; nama dari Content-Disposition)
 *   GET statistik/{jenis}/pdf     unduh PDF (hanya 8 jenis `LAPORAN_PDF`, K-1)
 *   GET statistik/semua/xlsx      unduh semua: satu XLSX 11 sheet untuk lingkup yang sama
 *   GET statistik/kop             kop halaman cetak (CR-238; kop seragam CR-191) untuk lingkup yang sama
 * Tidak ada data contoh di runtime — fixture hanya di `__tests__/`.
 */
import { api } from '@/lib/axios'

import { ambilBerkas, type BerkasUnduhan } from '@/features/kepegawaian/services/berkasUnduhan'

import {
  LAPORAN_CETAK,
  LAPORAN_PDF,
  LAPORAN_TIPE,
  type DetailJfData,
  type KopLaporan,
  type KopResponse,
  type LaporanData,
  type LaporanTipe,
  type LaporanTipeCetak,
  type LingkupPilihan,
  type LingkupQuery,
  type LingkupTersedia,
  type StatistikData,
} from './types'

export const isLaporanTipe = (v: unknown): v is LaporanTipe => (LAPORAN_TIPE as readonly unknown[]).includes(v)
export const punyaPdf = (t: LaporanTipe): boolean => LAPORAN_PDF.includes(t)
export const isLaporanCetak = (v: unknown): v is LaporanTipeCetak => (LAPORAN_CETAK as readonly unknown[]).includes(v)

/** Nilai pemilih lingkup → query endpoint ('' = bawaan server: kementerian atau satker/unit akun). */
export function lingkupKeQuery(pilihan: LingkupPilihan): LingkupQuery {
  if (pilihan === '') return {}
  if (pilihan === 'kementerian') return { lingkup: 'kementerian' }
  const [tipe, id] = pilihan.split(':') as ['unit' | 'satker', string]
  return { lingkup: tipe, id }
}

/** Query → parameter string (tanpa kunci kosong) untuk unduhan blob. */
function paramUnduh(pilihan: LingkupPilihan): Record<string, string> {
  const q = lingkupKeQuery(pilihan)
  const params: Record<string, string> = {}
  if (q.lingkup) params.lingkup = q.lingkup
  if (q.id) params.id = q.id
  return params
}

const angka = (v: unknown): number => (v === null || v === undefined || v === '' ? 0 : Number(v))

/** MySQLi mengirim angka sebagai string; normalkan nilai/subtotal/total/persentase supaya aritmetika di halaman benar. */
function normalisasi(data: StatistikData): StatistikData {
  return {
    ...data,
    baris: data.baris.map((b) => ({ ...b, nilai: b.nilai.map(angka), total: angka(b.total) })),
    subtotal: data.subtotal.map(angka),
    total: angka(data.total),
    ...(data.persentase ? { persentase: data.persentase.map(angka) } : {}),
  }
}

function normalisasiPohon(data: DetailJfData): DetailJfData {
  const n = <T extends { pns: unknown; pppk: unknown; total: unknown }>(x: T) => ({ ...x, pns: angka(x.pns), pppk: angka(x.pppk), total: angka(x.total) })
  return { ...data, kelompok: data.kelompok.map((k) => ({ ...n(k), jabatan: k.jabatan.map(n) })), grand_total: n(data.grand_total) }
}

export const laporanService = {
  async lingkup(): Promise<LingkupTersedia> {
    // Interceptor `@/lib/axios` sudah membuka amplop {status, data}: `response.data` = payload (CR-059).
    const { data } = await api.get<LingkupTersedia>('/statistik/lingkup')
    return data
  },

  async statistik(tipe: LaporanTipe, pilihan: LingkupPilihan = ''): Promise<LaporanData> {
    const { data } = await api.get<LaporanData>(`/statistik/${tipe}`, { params: lingkupKeQuery(pilihan) })
    return data.jenis === 'detail-jf' ? normalisasiPohon(data) : normalisasi(data)
  },

  xlsx(tipe: LaporanTipe, pilihan: LingkupPilihan = ''): Promise<BerkasUnduhan> {
    return ambilBerkas(`/statistik/${tipe}/xlsx`, `statistik_${tipe}`, paramUnduh(pilihan))
  },

  pdf(tipe: LaporanTipe, pilihan: LingkupPilihan = ''): Promise<BerkasUnduhan> {
    return ambilBerkas(`/statistik/${tipe}/pdf`, `statistik_${tipe}`, paramUnduh(pilihan))
  },

  semuaXlsx(pilihan: LingkupPilihan = ''): Promise<BerkasUnduhan> {
    return ambilBerkas('/statistik/semua/xlsx', 'statistik_semua', paramUnduh(pilihan))
  },

  /** CR-238: kop halaman cetak untuk lingkup yang sama dengan statistiknya (galat ditangani pemanggil → tanpa kop). */
  async kop(pilihan: LingkupPilihan = ''): Promise<KopLaporan> {
    const { data } = await api.get<KopResponse>('/statistik/kop', { params: lingkupKeQuery(pilihan) })
    return data.kop
  },
}
