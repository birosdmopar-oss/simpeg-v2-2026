/**
 * CR-200 (E): panel gulir mandiri `.pane-scroll` (lg ke atas) selalu muat di layar.
 *
 * Masalah: `max-height` bawaan `.pane-scroll` = viewport − `--sticky-top` − `--shell-gap`, yaitu tinggi yang benar HANYA
 * bila panel sudah menempel di `--sticky-top`. Selama halaman belum digulir, panel berada lebih rendah (di bawah kartu
 * judul), sehingga bagian bawahnya terpotong di luar layar. Karena `.pane-scroll` memakai `overscroll-behavior: contain`,
 * roda di atas panel yang sudah mentok tidak meneruskan gulir ke halaman, sehingga isi bawah panel tidak pernah terlihat.
 *
 * Perbaikan: tinggi maksimum dihitung dari posisi atas panel yang sebenarnya (`max(top, sticky-top)`) setiap kali halaman
 * digulir / ukuran layar berubah, lewat CSS var `--pane-max-h` (fallback CSS tetap rumus lama). Di bawah lg aturan
 * `.pane-scroll` tidak berlaku (halaman menggulir normal) dan var ini tidak dipakai.
 *
 * `gulirKeAktif()` menggulir PANEL saja (bukan halaman) seperlunya sampai item `[aria-current="page"]` terlihat; tidak
 * berbuat apa-apa bila panel tidak bisa digulir (< lg) atau item sudah terlihat. Perubahan `scrollTop` langsung (tanpa
 * animasi), jadi aman untuk `prefers-reduced-motion`.
 */
import { onBeforeUnmount, onMounted, type Ref } from 'vue'

/** Tinggi minimum panel agar tetap berguna di layar pendek (sisa halaman bisa digulir untuk memperbesarnya). */
const MIN_TINGGI = 160

function px(nilai: string): number {
  const angka = parseFloat(nilai)
  if (Number.isNaN(angka)) return 0
  if (nilai.trim().endsWith('rem')) return angka * (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16)
  return angka
}

export function usePanelMuatLayar(panel: Ref<HTMLElement | null>): { perbarui: () => void; gulirKeAktif: () => void } {
  let bingkai = 0

  function perbarui(): void {
    const el = panel.value
    if (!el || typeof window === 'undefined') return
    const gaya = getComputedStyle(el)
    if (gaya.position !== 'sticky') {
      el.style.removeProperty('--pane-max-h')
      return
    }
    const atasTempel = px(gaya.top)
    const jarak = px(getComputedStyle(document.documentElement).getPropertyValue('--shell-gap') || '16px')
    const atas = Math.max(el.getBoundingClientRect().top, atasTempel)
    const tinggi = Math.max(MIN_TINGGI, Math.floor(window.innerHeight - atas - jarak))
    el.style.setProperty('--pane-max-h', `${tinggi}px`)
  }

  function jadwalkan(): void {
    if (bingkai) return
    bingkai = requestAnimationFrame(() => {
      bingkai = 0
      perbarui()
    })
  }

  function gulirKeAktif(): void {
    const el = panel.value
    const aktif = el?.querySelector<HTMLElement>('[aria-current="page"]')
    if (!el || !aktif || el.scrollHeight <= el.clientHeight) return
    const p = el.getBoundingClientRect()
    const a = aktif.getBoundingClientRect()
    const ruang = 12
    if (a.top < p.top) el.scrollTop += a.top - p.top - ruang
    else if (a.bottom > p.bottom) el.scrollTop += a.bottom - p.bottom + ruang
  }

  onMounted(() => {
    perbarui()
    window.addEventListener('scroll', jadwalkan, { passive: true })
    window.addEventListener('resize', jadwalkan, { passive: true })
  })
  onBeforeUnmount(() => {
    window.removeEventListener('scroll', jadwalkan)
    window.removeEventListener('resize', jadwalkan)
    if (bingkai) cancelAnimationFrame(bingkai)
  })

  return { perbarui, gulirKeAktif }
}
