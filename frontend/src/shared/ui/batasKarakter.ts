/**
 * Batas keras jumlah karakter (CR-212, permintaan Horii 02-12): dihitung per **code point** seperti `mb_strlen` BE
 * (pola F8-41 `VanyaWidget`), bukan satuan UTF-16 `maxlength` native — emoji/aksara di luar BMP dihitung 1.
 *
 * Dipakai `FormField` (prop `maxChars`) untuk textarea; pemakai lain cukup memasang tiga handler di elemen input:
 * - `beforeinput` → `tolakSisipanLebih`: ketikan/sisipan yang membuat isi melebihi batas ditolak sebelum masuk
 *   (nilai dan kursor tetap);
 * - `paste` → `tempelDalamBatas`: tempelan yang melebihi sisa ruang dipotong di batas lalu disisipkan di posisi kursor
 *   (isi sesudah kursor tidak ikut terpotong);
 * - `input` → `rapikanKeBatas`: pengaman terakhir (seret-lepas, IME, autokoreksi) — isi dipangkas ke batas.
 * Direktif `vBatasKarakter` (di bawah) memasang ketiganya sekaligus.
 */
import type { Directive } from 'vue'

export function panjangKarakter(teks: string): number {
  return Array.from(teks).length
}

export function potongKarakter(teks: string, maks: number): string {
  if (panjangKarakter(teks) <= maks) return teks
  return [...teks].slice(0, Math.max(0, maks)).join('')
}

type ElTeks = HTMLInputElement | HTMLTextAreaElement

/** Panjang isi di luar seleksi aktif (yang akan diganti sisipan). */
function panjangDiLuarSeleksi(el: ElTeks): number {
  const awal = el.selectionStart ?? el.value.length
  const akhir = el.selectionEnd ?? awal
  return panjangKarakter(el.value.slice(0, awal)) + panjangKarakter(el.value.slice(akhir))
}

/** Handler `beforeinput`: tolak ketikan/sisipan teks yang membuat isi > `maks` (tempel ditangani `tempelDalamBatas`). */
export function tolakSisipanLebih(e: Event, maks: number): void {
  const ev = e as InputEvent
  const el = ev.target as ElTeks | null
  if (!el || !ev.inputType?.startsWith('insert')) return
  if (ev.inputType === 'insertFromPaste' || ev.inputType === 'insertCompositionText') return
  // Enter di textarea = "insertLineBreak"/"insertParagraph" tanpa `data`; dihitung 1 karakter.
  const sisip = ev.data ?? (ev.inputType === 'insertLineBreak' || ev.inputType === 'insertParagraph' ? '\n' : '')
  if (sisip === '') return
  if (panjangDiLuarSeleksi(el) + panjangKarakter(sisip) > maks) ev.preventDefault()
}

/**
 * Handler `paste`: bila teks tempelan melebihi sisa ruang, sisipkan hanya bagian yang muat (dipotong di batas) di posisi
 * kursor. Mengembalikan nilai baru bila tempelan dipotong (pemanggil memancarkan `update:modelValue`), `null` bila
 * tempelan dibiarkan berjalan normal.
 */
export function tempelDalamBatas(e: ClipboardEvent, maks: number): string | null {
  const el = e.target as ElTeks | null
  const teks = e.clipboardData?.getData('text/plain') ?? ''
  if (!el || teks === '') return null
  const ruang = Math.max(0, maks - panjangDiLuarSeleksi(el))
  if (panjangKarakter(teks) <= ruang) return null
  e.preventDefault()
  const awal = el.selectionStart ?? el.value.length
  const akhir = el.selectionEnd ?? awal
  el.setRangeText(potongKarakter(teks, ruang), awal, akhir, 'end')
  return el.value
}

/** Handler `input` (pengaman): pangkas isi elemen ke `maks`; mengembalikan nilai akhir. */
export function rapikanKeBatas(el: ElTeks, maks: number): string {
  if (panjangKarakter(el.value) <= maks) return el.value
  const kursor = el.selectionStart
  el.value = potongKarakter(el.value, maks)
  if (kursor !== null) {
    const pos = Math.min(kursor, el.value.length)
    el.setSelectionRange(pos, pos)
  }
  return el.value
}

/** Teks penghitung "n/5.000" (angka berformat id-ID). */
export function teksHitung(n: number, maks: number): string {
  return `${n.toLocaleString('id-ID')}/${maks.toLocaleString('id-ID')}`
}

/* ------------------------------------------------------------------------------------------------------------------ */
/**
 * CR-212 R2 (U2 disetujui Horii): direktif \`v-batas-karakter="n"\` — batas keras code point untuk \`<input>\`/\`<textarea>\`
 * mana pun (dipakai \`UiTextField\`, \`UiSearchInput\`, \`FormField\`, dan elemen native di fitur) menggantikan \`maxlength\`
 * native (UTF-16). Nilai \`undefined\`/0 = tanpa batas. Sesudah memotong, direktif memancarkan ulang event \`input\` supaya
 * \`v-model\` / handler pemakai menerima nilai yang sudah dipotong.
 */

interface StatusBatas {
  maks: number | undefined
  lepas: () => void
}
const STATUS_BATAS = new WeakMap<ElTeks, StatusBatas>()

function pancarUlang(el: ElTeks): void {
  el.dispatchEvent(new Event('input', { bubbles: true }))
}

export const vBatasKarakter: Directive<ElTeks, number | null | undefined> = {
  mounted(el, binding) {
    const st: StatusBatas = { maks: binding.value ?? undefined, lepas: () => {} }
    const maks = (): number | null => (typeof st.maks === 'number' && st.maks > 0 ? st.maks : null)
    const sebelum = (e: Event): void => {
      const m = maks()
      if (m !== null) tolakSisipanLebih(e, m)
    }
    const tempel = (e: Event): void => {
      const m = maks()
      if (m !== null && tempelDalamBatas(e as ClipboardEvent, m) !== null) pancarUlang(el)
    }
    const rapikan = (): void => {
      const m = maks()
      if (m !== null && panjangKarakter(el.value) > m) {
        rapikanKeBatas(el, m)
        pancarUlang(el)
      }
    }
    // IME: jangan memangkas di tengah komposisi; dirapikan saat `compositionend`.
    const masuk = (e: Event): void => {
      if (!(e as InputEvent).isComposing) rapikan()
    }
    el.addEventListener('beforeinput', sebelum)
    el.addEventListener('paste', tempel)
    el.addEventListener('input', masuk)
    el.addEventListener('compositionend', rapikan)
    st.lepas = () => {
      el.removeEventListener('beforeinput', sebelum)
      el.removeEventListener('paste', tempel)
      el.removeEventListener('input', masuk)
      el.removeEventListener('compositionend', rapikan)
    }
    STATUS_BATAS.set(el, st)
  },
  updated(el, binding) {
    const st = STATUS_BATAS.get(el)
    if (st) st.maks = binding.value ?? undefined
  },
  beforeUnmount(el) {
    STATUS_BATAS.get(el)?.lepas()
    STATUS_BATAS.delete(el)
  },
}
