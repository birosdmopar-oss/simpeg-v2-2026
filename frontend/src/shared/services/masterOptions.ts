/**
 * Re-export pengambil opsi master (`GET master/{entity}/options`, UL_ALL) untuk modul selain Master Data.
 * Implementasi tetap `masterService.options` di `features/master-data/services/master.service.ts`.
 */
import { masterService } from '@/features/master-data/services/master.service'

import { kunciOpsiMaster, simpanSementara } from './masterOptionsCache'

export type { MasterOption } from '@/features/master-data/types'

export const masterOptions: typeof masterService.options = (...args) => masterService.options(...args)

/**
 * CR-317: opsi master lewat cache per sesi (±10 menit, invalidasi saat entitas diubah di Master Data). Dipakai filter
 * yang dibuka berulang (Filter Daftar Pegawai, filter laporan Presensi, Status Layanan, Data Presensi).
 */
export const masterOptionsTersimpan: typeof masterService.options = (...args) =>
  simpanSementara(kunciOpsiMaster(...args), () => masterService.options(...args))
