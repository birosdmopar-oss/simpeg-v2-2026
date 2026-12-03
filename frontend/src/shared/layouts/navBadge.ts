/**
 * Penyisip angka badge ke item menu sidebar (fungsi murni; `buildNav` tidak diubah). Dipakai `RedesignShell.vue` untuk
 * Halo Simpeg (`sisipBadgeHalo`, MAKE-073) dan Notifikasi (CR-212, angka = total lonceng `useRingkasanNotifikasi`).
 */
import type { NavGroup } from './nav.config'

/**
 * Salinan `groups` dengan `badge` di item ber-`key` itu. `badge` ≤ 0 / bukan angka → badge dihapus; item tidak ada
 * (role/fase tidak melihatnya) → `groups` dikembalikan apa adanya.
 */
export function sisipBadgeMenu(groups: NavGroup[], key: string, badge: number | null | undefined): NavGroup[] {
  const ada = groups.some((g) => g.items.some((i) => i.key === key))
  if (!ada) return groups
  const angka = typeof badge === 'number' && Number.isFinite(badge) && badge > 0 ? Math.floor(badge) : undefined
  return groups.map((g) =>
    g.items.some((i) => i.key === key)
      ? {
          ...g,
          items: g.items.map((i) => {
            if (i.key !== key) return i
            const baru = { ...i, badge: angka }
            if (angka === undefined) delete baru.badge
            return baru
          }),
        }
      : g,
  )
}
