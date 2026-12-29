/**
 * Perilaku galat formulir yang dipakai bersama (CR-389, U-24 & U-25):
 *
 * 1. Setelah Simpan ditolak (pemeriksaan di layar maupun 422 server), layar digulir ke isian galat pertama dan isian itu
 *    difokuskan, supaya tombol Simpan di bawah formulir panjang tidak tampak diam saja. Tanpa isian bertanda galat, layar
 *    digulir ke banner pesan umum.
 * 2. Tanda galat satu isian hilang begitu isian itu diubah; isian lain tetap bertanda sampai ikut diubah atau Simpan
 *    ditekan lagi. Pemeriksaan yang mengikat tetap saat Simpan.
 *
 * Kontrak pemanggil: setiap penolakan mengisi `galat.value` dengan objek BARU (pola `errors.value = {...}` yang sudah
 * dipakai semua form); identitas objek itulah penanda "baru saja ditolak". Penghapusan per isian mengubah objek di tempat.
 * Form VeeValidate (galatnya milik `useForm`) cukup memanggil `fokusGalat()`.
 */
import { nextTick, watch, type Ref } from 'vue'

// Tanpa `select`: satu-satunya select native di aplikasi adalah cermin tersembunyi UiSelect (aria-hidden), bukan isian terlihat.
const KONTROL = 'input:not([type="hidden"]), textarea, button[role="combobox"], [role="combobox"], [role="radiogroup"], [contenteditable="true"]'

/** Isian terkunci (termasuk lewat `<fieldset disabled>`) tidak bisa difokus dan bukan sumber galat. */
function nonaktif(el: Element): boolean {
  return el.matches(':disabled') || el.closest('fieldset[disabled]') !== null
}

/** Isian yang bertanda galat: kontrol ber-`aria-invalid`, atau kontrol di wadah yang sama dengan pesan `role="alert"`. */
function isianDari(tanda: Element): HTMLElement | null {
  if (tanda.getAttribute('aria-invalid') === 'true') {
    if (nonaktif(tanda)) return null
    return tanda.matches('[role="radiogroup"]') ? (tanda.querySelector<HTMLElement>('input:checked, input') ?? (tanda as HTMLElement)) : (tanda as HTMLElement)
  }
  const wadah = tanda.parentElement
  if (!wadah || wadah.matches('form, [role="dialog"]')) return null
  return [...wadah.querySelectorAll<HTMLElement>(KONTROL)].find((el) => !nonaktif(el)) ?? null
}

function wadahGalat(): ParentNode {
  const dialog = [...document.querySelectorAll('[role="dialog"], [role="alertdialog"]')].reverse()
  return dialog.find((d) => d.querySelector('[aria-invalid="true"], [role="alert"]')) ?? dialog[0] ?? document.querySelector('main') ?? document
}

function gulir(el: Element, block: ScrollLogicalPosition): void {
  el.scrollIntoView?.({ block })
}

/**
 * Gulir dan fokus ke isian galat pertama di `akar` (bawaan: dialog teratas yang memuat galat, atau isi halaman).
 * `false` bila tidak ada galat yang terlihat.
 */
export function fokusGalatPertama(akar?: ParentNode | null): boolean {
  const wadah = akar ?? wadahGalat()
  const tanda = [...wadah.querySelectorAll('[aria-invalid="true"], [role="alert"]')]
  for (const t of tanda) {
    const isian = isianDari(t)
    if (!isian) continue
    gulir(isian, 'center')
    isian.focus({ preventScroll: true })
    return true
  }
  if (!tanda[0]) return false
  gulir(tanda[0], 'nearest')
  return true
}

/** `fokusGalatPertama` setelah galat yang baru dipasang selesai dirender. */
export async function fokusGalat(akar?: () => ParentNode | null | undefined): Promise<void> {
  await nextTick()
  fokusGalatPertama(akar?.() ?? null)
}

/** Banner ringkas penolakan isian (server & layar): ikut hilang setelah isian bertanda terakhir dibetulkan. */
export const RINGKASAN_GALAT: readonly string[] = ['Validasi gagal.', 'Periksa kembali isian yang ditandai.']

export interface OpsiGalatForm {
  galat: Ref<Record<string, string>>
  /** Nilai isian per kolom galat (termasuk berkas); perubahan nilai menghapus galat kolom itu. */
  isian: () => Record<string, unknown>
  /** Pesan umum formulir (banner); digulir ke sana bila tidak ada isian yang bertanda. */
  umum?: Ref<string>
  /** Kolom galat lain yang ikut gugur saat sebuah isian berubah (mis. mengubah tanggal menggugurkan galat lama cuti). */
  ikut?: Record<string, readonly string[]>
  /** Wadah pencarian isian galat; bawaan dialog teratas. */
  akar?: () => ParentNode | null | undefined
}

export function useGalatForm(opsi: OpsiGalatForm): void {
  watch(
    () => ({ ...opsi.isian() }),
    (baru, lama) => {
      let dihapus = false
      for (const k of new Set([...Object.keys(baru), ...Object.keys(lama)])) {
        if (Object.is(baru[k], lama[k])) continue
        for (const kolom of [k, ...(opsi.ikut?.[k] ?? [])]) {
          if (!(kolom in opsi.galat.value)) continue
          delete opsi.galat.value[kolom]
          dihapus = true
        }
      }
      if (dihapus && opsi.umum && Object.keys(opsi.galat.value).length === 0 && RINGKASAN_GALAT.includes(opsi.umum.value)) opsi.umum.value = ''
    },
    // Sinkron: isian yang diubah lalu langsung disimpan tidak boleh menghapus galat hasil penyimpanan itu.
    { flush: 'sync' },
  )
  watch(
    () => [opsi.galat.value, opsi.umum?.value ?? ''] as const,
    ([galat, umum], [, umumLama]) => {
      if (Object.keys(galat).length > 0 || (umum !== '' && umum !== umumLama)) void fokusGalat(opsi.akar)
    },
  )
}
