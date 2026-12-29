/**
 * Beranda (F-13, MAKE-087) — `GET api/v1/dashboard/ringkasan`. Interceptor `@/lib/axios` sudah membuka amplop, jadi
 * `data` di sini adalah isi `data` backend (pelajaran amplop CR-059: jangan `res.data.data`).
 */
import { api } from '@/lib/axios'

import type { DirekturPoliteknik, HariUlangTahun, RingkasanBeranda, RingkasanSkl, UlangTahunItem } from '../types'

/**
 * CR-313: data ulang tahun hanya berubah sekali sehari, jadi daftar (per hari ini/besok) dan foto (blob) disimpan di tingkat
 * modul selama `TTL_ULANG_TAHUN_MS`; kembali ke Beranda dalam rentang itu tidak mengulang ±30 request. Janji yang gagal tidak
 * disimpan. Entri juga gugur bila tanggal lokal berganti.
 */
export const TTL_ULANG_TAHUN_MS = 5 * 60_000

interface Entri<T> {
  tanggal: string
  sampai: number
  nilai: Promise<T>
}

const cacheDaftar = new Map<string, Entri<UlangTahunItem[]>>()
const cacheFoto = new Map<string, Entri<Blob>>()

function tanggalLokal(): string {
  const d = new Date()
  return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`
}

function ingat<T>(peta: Map<string, Entri<T>>, kunci: string, ambil: () => Promise<T>): Promise<T> {
  const tanggal = tanggalLokal()
  const ada = peta.get(kunci)
  if (ada && ada.tanggal === tanggal && ada.sampai > Date.now()) return ada.nilai
  const nilai = ambil()
  const entri: Entri<T> = { tanggal, sampai: Date.now() + TTL_ULANG_TAHUN_MS, nilai }
  peta.set(kunci, entri)
  nilai.catch(() => {
    if (peta.get(kunci) === entri) peta.delete(kunci)
  })
  return nilai
}

/** Mengosongkan cache ulang tahun (dipakai test; juga bila perlu muat paksa). */
export function kosongkanCacheUlangTahun(): void {
  cacheDaftar.clear()
  cacheFoto.clear()
}

export const berandaService = {
  async ringkasan(): Promise<RingkasanBeranda> {
    const { data } = await api.get<RingkasanBeranda>('/dashboard/ringkasan')
    return data
  },

  async direktur(): Promise<DirekturPoliteknik[]> {
    const { data } = await api.get<{ items: DirekturPoliteknik[] }>('/dashboard/direktur')
    return data.items
  },

  ulangTahun(hari: HariUlangTahun): Promise<UlangTahunItem[]> {
    return ingat(cacheDaftar, hari, async () => {
      const { data } = await api.get<{ hari: HariUlangTahun; items: UlangTahunItem[] }>('/dashboard/ulang-tahun', { params: { hari } })
      return data.items
    })
  },

  /** Foto hanya untuk pegawai di daftar ulang tahun hari ini/besok (selain itu 404). */
  fotoUlangTahun(kunci: string): Promise<Blob> {
    return ingat(cacheFoto, kunci, async () => {
      const { data } = await api.get<Blob>(`/dashboard/ulang-tahun/${encodeURIComponent(kunci)}/foto`, { responseType: 'blob' })
      return data
    })
  },

  /** Ringkasan SKL (Q7-26, endpoint F-11 Jalur B; role 1). Tanpa parameter = bawaan BE 12 bulan terakhir. */
  async ringkasanSkl(): Promise<RingkasanSkl> {
    const { data } = await api.get<RingkasanSkl>('/survei-layanan/ringkasan')
    return data
  },
}
