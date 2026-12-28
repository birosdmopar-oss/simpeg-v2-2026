/**
 * Penyaring menu grup "Disiplin Terintegrasi" sesudah `buildNav` (FD-30, AC-D04.1; pola `saringAksesApproval`
 * `shared/layouts/navBadge.ts`): item petugas hanya tampil untuk peran aktif dari `GET disiplin/saya`; item pegawai (Beranda,
 * Keputusan Saya, Koreksi Data — MAKE-509; Dashboard — MAKE-511) hanya bila `saya.menu_pegawai`; item Super Admin (Pengaturan,
 * Jejak Audit — MAKE-511) hanya bila `saya.menu_pengaturan`. Sebelum `saya` termuat atau galat = tanpa peran dan tanpa menu
 * pegawai (fail-closed); grup yang kosong dibuang. Badge Tugas Saya = `saya.jumlah_tugas` (PIC).
 * Urutan (AC-D08.8, AC-D10.6, [P `MENU`] v31): per peran persis v31 (Biro Keuangan: Kasus Berdampak Keuangan pertama); akun
 * berperan ganda → PIC, Biro Keuangan, pegawai, Super Admin tanpa item ganda [I]. Fungsi murni; dipakai `RedesignShell.vue`.
 */
import type { NavGroup } from '@/shared/layouts/nav.config'
import { sisipBadgeMenu } from '@/shared/layouts/navBadge'

import type { PeranPetugas } from './types'

export const KUNCI_GRUP_DISIPLIN = 'disiplin'
export const KUNCI_MENU_TUGAS_DISIPLIN = 'disiplin-tugas'

/** Urutan item per peran ([P `MENU`] v31; Notifikasi = menu lonceng SIMPEG yang ada, bukan item grup ini). */
export const MENU_PERAN_DISIPLIN: Record<PeranPetugas, readonly string[]> = {
  pic: ['disiplin-tugas', 'disiplin-kasus', 'disiplin-registrasi', 'disiplin-validasi', 'disiplin-dashboard', 'disiplin-laporan-semester'],
  keuangan: ['disiplin-keuangan', 'disiplin-kasus', 'disiplin-dashboard'],
}

/** Item menu pegawai (`saya/*`, MAKE-516), urut [P `MENU`] terlapor v31 (Dashboard = versi anonim, MAKE-511). */
export const MENU_PEGAWAI_DISIPLIN: readonly string[] = ['disiplin-beranda', 'disiplin-keputusan', 'disiplin-koreksi-data', 'disiplin-dashboard']

/** Item Super Admin (role 1, `saya.menu_pengaturan`): Pengaturan, Jejak Audit. */
export const MENU_PENGATURAN_DISIPLIN: readonly string[] = ['disiplin-pengaturan', 'disiplin-audit']

type SayaMenu = {
  readonly peran: readonly PeranPetugas[]
  readonly jumlah_tugas: number
  readonly menu_pegawai?: boolean
  readonly menu_pengaturan?: boolean
}

/**
 * Kunci item yang tampil, berurutan: peran PIC, lalu Biro Keuangan, lalu pegawai, lalu Super Admin; item yang sudah muncul
 * (mis. Daftar Kasus, Dashboard) tidak diulang [I]. Akun satu peran mendapat urutan persis [P `MENU`] v31 (AC-D10.6).
 */
export function urutanMenuDisiplin(saya: SayaMenu | null | undefined): string[] {
  const kunci: string[] = []
  const tambah = (daftar: readonly string[]) => daftar.forEach((k) => kunci.includes(k) || kunci.push(k))
  const peran = saya?.peran ?? []
  if (peran.includes('pic')) tambah(MENU_PERAN_DISIPLIN.pic)
  if (peran.includes('keuangan')) tambah(MENU_PERAN_DISIPLIN.keuangan)
  if (saya?.menu_pegawai === true) tambah(MENU_PEGAWAI_DISIPLIN)
  if (saya?.menu_pengaturan === true) tambah(MENU_PENGATURAN_DISIPLIN)
  return kunci
}

export function saringMenuDisiplin(groups: NavGroup[], saya: SayaMenu | null | undefined): NavGroup[] {
  const peran = saya?.peran ?? []
  const urutan = urutanMenuDisiplin(saya)
  const tersaring = groups
    .map((g) => {
      if (g.key !== KUNCI_GRUP_DISIPLIN) return g
      const items = urutan.map((k) => g.items.find((i) => i.key === k)).filter((i): i is NonNullable<typeof i> => i !== undefined)
      return { ...g, items }
    })
    .filter((g) => g.key !== KUNCI_GRUP_DISIPLIN || g.items.length > 0)
  return sisipBadgeMenu(tersaring, KUNCI_MENU_TUGAS_DISIPLIN, peran.includes('pic') ? saya?.jumlah_tugas : undefined)
}
