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

/**
 * CR-240: salinan `groups` dengan `badge` di submenu `anakKey` milik item `indukKey` (angka ≤ 0 / bukan angka → badge dihapus).
 * Item/submenu tidak ada → `groups` apa adanya.
 */
export function sisipBadgeAnak(groups: NavGroup[], indukKey: string, anakKey: string, badge: number | null | undefined): NavGroup[] {
  const angka = typeof badge === 'number' && Number.isFinite(badge) && badge > 0 ? Math.floor(badge) : undefined
  return groups.map((g) => ({
    ...g,
    items: g.items.map((i) => {
      if (i.key !== indukKey || !i.children?.some((c) => c.key === anakKey)) return i
      return {
        ...i,
        children: i.children.map((c) => {
          if (c.key !== anakKey) return c
          const baru = { ...c, badge: angka }
          if (angka === undefined) delete baru.badge
          return baru
        }),
      }
    }),
  }))
}

/**
 * CR-240 (K-5): submenu Butuh Approval + Histori Approval hanya untuk yang punya akses — role 1/3 selalu (BE: true), role 2
 * hanya bila `ringkasan.akses_approval` (atasan LKH / petugas layanan; sebelum ringkasan termuat = belum tampil, fail-closed).
 * Induk yang semua anaknya hilang dibuang (grup kosong ikut).
 */
export function saringAksesApproval(groups: NavGroup[], role: number | null, akses: boolean | undefined): NavGroup[] {
  const boleh = role === 1 || role === 3 || akses === true
  if (boleh) return groups
  const KUNCI = new Set(['notifikasi-butuh-approval', 'notifikasi-histori-approval'])
  return groups
    .map((g) => ({
      ...g,
      items: g.items
        .map((i) => (i.key === 'notifikasi' && i.children ? { ...i, children: i.children.filter((c) => !KUNCI.has(c.key)) } : i))
        .filter((i) => !(i.key === 'notifikasi' && i.children?.length === 0)),
    }))
    .filter((g) => g.items.length > 0)
}
