/**
 * Tata letak form admin redesign (CR-028 / MIG-001b, ISSUE-007): label di atas field (FormField → UiTextField/UiSelect)
 * dan dua field per baris pada layar lebar (>= md), satu kolom di layar sempit. Dipakai bersama oleh dialog form
 * Master Data, Hari Libur, dan Manajemen Akun supaya semua form admin seragam.
 *
 * - FORM_GRID_CLASS dipasang pada <form>; setiap FormField menjadi satu sel grid.
 * - FORM_WIDE_CLASS untuk elemen yang memakai dua kolom penuh (textarea/html, banner error, baris tombol).
 */
export const FORM_GRID_CLASS = 'grid grid-cols-1 items-start gap-x-5 gap-y-4 md:grid-cols-2'

export const FORM_WIDE_CLASS = 'md:col-span-2'

/** Banner error di atas form (pesan 4xx/5xx backend), dua kolom penuh. */
export const FORM_ALERT_CLASS = `${FORM_WIDE_CLASS} rounded-xl border border-danger/30 bg-danger-soft px-3 py-2 text-body2 text-danger-strong`

/** Baris tombol Batal/Simpan di kanan bawah, dua kolom penuh. */
export const FORM_ACTIONS_CLASS = `${FORM_WIDE_CLASS} flex justify-end gap-2 pt-2`

/**
 * CR-195: tata letak form modal V5 (spesifikasi §4.3) — satu kolom; tiap FormField memakai `layout="inline"` (label kiri
 * 180 px, kontrol kanan pada >= 640 px, bertumpuk di bawahnya). Aditif: FORM_GRID_CLASS di atas tetap untuk dialog lama.
 */
export const FORM_INLINE_CLASS = 'grid grid-cols-1 items-start gap-y-4'

/** Banner galat form inline: lebar penuh satu kolom (tanpa col-span). */
export const FORM_INLINE_ALERT_CLASS = 'rounded-v5-md border border-danger/30 bg-danger-soft px-3 py-2 text-[0.8125rem] leading-5 text-danger-strong'
