/**
 * Badge menu Halo Simpeg (AC-E08.12, ✔ Horii D8 (a)): angka = `Ringkasan.badge` (distinct belum dibaca ∪ `perlu_tindak`),
 * bukan `total` (angka lonceng). Fungsi murni; `buildNav` tidak diubah.
 * Dipakai computed `groups` `RedesignShell.vue` dengan angka dari `useRingkasanHalo` (`GET tiket/ringkasan`, README MAKE-071,
 * bergerbang AC-E08.11). Item `halo` dirender sejak CR-135 (`to`/`roles`); badge diuji pada NAV asli (`HaloShellNavAsli.spec.ts`)
 * dan gerbangnya lewat `buildNav` tiruan (`HaloShell.spec.ts`).
 */
import type { NavGroup } from '@/shared/layouts/nav.config'
import { sisipBadgeMenu } from '@/shared/layouts/navBadge'

export const KUNCI_MENU_HALO = 'halo'

/**
 * Salinan `groups` dengan `badge` di item `halo`. `badge` ≤ 0 / bukan angka → badge dihapus; item tidak ada (role/fase
 * tidak melihatnya) → `groups` dikembalikan apa adanya. Logikanya bersama `sisipBadgeMenu` (CR-212).
 */
export function sisipBadgeHalo(groups: NavGroup[], badge: number | null | undefined): NavGroup[] {
  return sisipBadgeMenu(groups, KUNCI_MENU_HALO, badge)
}
