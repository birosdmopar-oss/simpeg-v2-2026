/**
 * Penyaring menu grup "Disiplin Terintegrasi" sesudah `buildNav` (FD-30, AC-D04.1; pola `saringAksesApproval`
 * `shared/layouts/navBadge.ts`): item petugas hanya tampil untuk peran aktif dari `GET disiplin/saya`. Sebelum `saya` termuat
 * atau galat = tanpa peran (fail-closed); grup yang kosong dibuang. Badge Tugas Saya = `saya.jumlah_tugas` (PIC).
 * Fungsi murni; dipakai computed menu `RedesignShell.vue`.
 */
import type { NavGroup } from '@/shared/layouts/nav.config'
import { sisipBadgeMenu } from '@/shared/layouts/navBadge'

import type { PeranPetugas } from './types'

export const KUNCI_GRUP_DISIPLIN = 'disiplin'
export const KUNCI_MENU_TUGAS_DISIPLIN = 'disiplin-tugas'

/** Peran yang melihat tiap item menu modul (prototipe `MENU`: operator = PIC, keuangan). */
export const PERAN_MENU_DISIPLIN: Record<string, readonly PeranPetugas[]> = {
  'disiplin-tugas': ['pic'],
  'disiplin-kasus': ['pic', 'keuangan'],
  'disiplin-registrasi': ['pic'],
}

export function saringMenuDisiplin(groups: NavGroup[], saya: { readonly peran: readonly PeranPetugas[]; readonly jumlah_tugas: number } | null | undefined): NavGroup[] {
  const peran = saya?.peran ?? []
  const tersaring = groups
    .map((g) =>
      g.key !== KUNCI_GRUP_DISIPLIN
        ? g
        : { ...g, items: g.items.filter((i) => (PERAN_MENU_DISIPLIN[i.key] ?? []).some((p) => peran.includes(p))) },
    )
    .filter((g) => g.key !== KUNCI_GRUP_DISIPLIN || g.items.length > 0)
  return sisipBadgeMenu(tersaring, KUNCI_MENU_TUGAS_DISIPLIN, peran.includes('pic') ? saya?.jumlah_tugas : undefined)
}
