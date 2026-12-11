/**
 * State modul Disiplin tingkat sesi (pola `halo-simpeg/stores/haloSimpeg.ts`, bukan Pinia): hanya di memori.
 * - `saya` (`GET disiplin/saya`) = sumber menu petugas, gerbang route petugas (AC-D04.1, FD-30), dan badge Tugas Saya.
 *   Sebelum termuat / galat = bukan petugas (fail-closed).
 * - `referensi` (`GET disiplin/referensi`) = opsi sumber, pola, kewenangan, kode alasan, jenis dokumen (cache per sesi).
 * `resetDisiplin()` dipanggil dari `auth.store.ts` `clearSession()` (AC-D04.7): semua state dikosongkan; respons yang tiba
 * sesudah reset dibuang lewat penjaga generasi.
 */
import { computed, reactive, readonly } from 'vue'

import { disiplinService } from '../services/disiplin.service'
import type { PeranPetugas, ReferensiDisiplin, SayaDisiplin } from '../types'

export type StatusMuat = 'awal' | 'memuat' | 'siap' | 'galat'

interface StateDisiplin {
  saya: SayaDisiplin | null
  statusSaya: StatusMuat
  referensi: ReferensiDisiplin | null
}

const awal = (): StateDisiplin => ({ saya: null, statusSaya: 'awal', referensi: null })

const state = reactive<StateDisiplin>(awal())

let generasi = 0
let urutanSaya = 0
let janjiSaya: Promise<void> | null = null
let janjiReferensi: Promise<ReferensiDisiplin | null> | null = null

export const disiplinState = readonly(state)

export const punyaPeran = (peran: PeranPetugas): boolean => state.saya?.peran.includes(peran) === true

export const petugasPic = computed(() => punyaPeran('pic'))
export const petugasKeuangan = computed(() => punyaPeran('keuangan'))
export const jumlahTugas = computed(() => (punyaPeran('pic') ? (state.saya?.jumlah_tugas ?? 0) : 0))

/**
 * `GET saya` sekali per sesi (cache); `paksa` memuat ulang (mis. sesudah registrasi/selesaikan tahap → badge). Pemanggil
 * yang datang saat muat berjalan menunggu janji yang sama. Galat tidak dilempar.
 */
export function muatSaya(paksa = false): Promise<void> {
  if (!paksa && state.statusSaya === 'siap') return Promise.resolve()
  if (!paksa && janjiSaya) return janjiSaya
  const gen = generasi
  const urutan = ++urutanSaya
  if (state.statusSaya !== 'siap') state.statusSaya = 'memuat'
  const janji = Promise.resolve()
    .then(() => disiplinService.saya())
    .then((hasil) => {
      if (gen !== generasi || urutan !== urutanSaya) return
      state.saya = hasil
      state.statusSaya = 'siap'
    })
    .catch(() => {
      if (gen !== generasi || urutan !== urutanSaya) return
      if (state.saya === null) state.statusSaya = 'galat'
    })
    .finally(() => {
      if (janjiSaya === janji) janjiSaya = null
    })
  janjiSaya = janji
  return janji
}

/** `GET referensi` sekali per sesi; galat → null (pemanggil menampilkan pesan) dan percobaan berikutnya memuat ulang. */
export function muatReferensi(): Promise<ReferensiDisiplin | null> {
  if (state.referensi) return Promise.resolve(state.referensi as ReferensiDisiplin)
  if (janjiReferensi) return janjiReferensi
  const gen = generasi
  const janji = disiplinService
    .referensi()
    .then((hasil) => {
      if (gen !== generasi) return null
      state.referensi = hasil
      return hasil
    })
    .catch(() => null)
    .finally(() => {
      if (janjiReferensi === janji) janjiReferensi = null
    })
  janjiReferensi = janji
  return janji
}

/** Dipanggil dari `clearSession()` (logout / sesi berganti): kosongkan semua state modul. */
export function resetDisiplin(): void {
  generasi += 1
  urutanSaya += 1
  janjiSaya = null
  janjiReferensi = null
  Object.assign(state, awal())
}
