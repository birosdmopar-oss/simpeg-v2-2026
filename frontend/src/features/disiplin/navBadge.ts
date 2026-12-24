/**
 * Penyaring menu grup "Disiplin Terintegrasi" sesudah `buildNav` (FD-30, AC-D04.1; pola `saringAksesApproval`
 * `shared/layouts/navBadge.ts`): item petugas hanya tampil untuk peran aktif dari `GET disiplin/saya`; item pegawai (Beranda,
 * Keputusan Saya, Koreksi Data — MAKE-509) hanya bila `saya.menu_pegawai`. Sebelum `saya` termuat atau galat = tanpa peran dan
 * tanpa menu pegawai (fail-closed); grup yang kosong dibuang. Badge Tugas Saya = `saya.jumlah_tugas` (PIC).
 * Urutan (AC-D08.8, [P `MENU`] v31): pegawai tanpa peran petugas → Beranda pertama; akun yang juga petugas → item petugas
 * dulu, lalu item pegawai [I]. Fungsi murni; dipakai computed menu `RedesignShell.vue`.
 */
import type { NavGroup } from '@/shared/layouts/nav.config'
import { sisipBadgeMenu } from '@/shared/layouts/navBadge'

import type { PeranPetugas } from './types'

export const KUNCI_GRUP_DISIPLIN = 'disiplin'
export const KUNCI_MENU_TUGAS_DISIPLIN = 'disiplin-tugas'

/** Peran yang melihat tiap item menu petugas (prototipe `MENU`: operator = PIC, keuangan). */
export const PERAN_MENU_DISIPLIN: Record<string, readonly PeranPetugas[]> = {
  'disiplin-tugas': ['pic'],
  'disiplin-kasus': ['pic', 'keuangan'],
  'disiplin-registrasi': ['pic'],
}

/** Item menu pegawai (`saya/*`, MAKE-516), urut [P `MENU`] terlapor v31. */
export const MENU_PEGAWAI_DISIPLIN: readonly string[] = ['disiplin-beranda', 'disiplin-keputusan', 'disiplin-koreksi-data']

type SayaMenu = { readonly peran: readonly PeranPetugas[]; readonly jumlah_tugas: number; readonly menu_pegawai?: boolean }

export function saringMenuDisiplin(groups: NavGroup[], saya: SayaMenu | null | undefined): NavGroup[] {
  const peran = saya?.peran ?? []
  const pegawai = saya?.menu_pegawai === true
  const tersaring = groups
    .map((g) => {
      if (g.key !== KUNCI_GRUP_DISIPLIN) return g
      const petugas = g.items.filter((i) => (PERAN_MENU_DISIPLIN[i.key] ?? []).some((p) => peran.includes(p)))
      const milikPegawai = pegawai ? g.items.filter((i) => MENU_PEGAWAI_DISIPLIN.includes(i.key)) : []
      return { ...g, items: [...petugas, ...milikPegawai] }
    })
    .filter((g) => g.key !== KUNCI_GRUP_DISIPLIN || g.items.length > 0)
  return sisipBadgeMenu(tersaring, KUNCI_MENU_TUGAS_DISIPLIN, peran.includes('pic') ? saya?.jumlah_tugas : undefined)
}
