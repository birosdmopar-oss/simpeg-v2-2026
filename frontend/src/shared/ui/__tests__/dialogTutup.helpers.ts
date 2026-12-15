/**
 * Pembantu test CR-295: konfirmasi "Tutup formulir?" yang muncul saat modal berisi isian diminta tutup (×, Batal, Esc).
 */
import { flushPromises } from '@vue/test-utils'

import { TEKS_TUTUP_FORMULIR } from '../dialogTutup'

/** Dialog konfirmasi tutup yang sedang terbuka, atau null. */
export function konfirmasiTutup(): HTMLElement | null {
  return (
    [...document.querySelectorAll<HTMLElement>('[role="alertdialog"]')].find((d) => d.textContent?.includes(TEKS_TUTUP_FORMULIR.judul)) ?? null
  )
}

function klikTombol(teks: string): void {
  const dialog = konfirmasiTutup()
  if (!dialog) throw new Error('Konfirmasi "Tutup formulir?" tidak terbuka')
  const tombol = [...dialog.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === teks)
  if (!tombol) throw new Error(`Tombol "${teks}" tidak ada di konfirmasi tutup`)
  tombol.click()
}

/** Klik "Tutup" pada konfirmasi (modal ditutup, isian dibuang). */
export async function setujuTutupFormulir(): Promise<void> {
  klikTombol(TEKS_TUTUP_FORMULIR.tutup)
  await flushPromises()
}

/** Klik "Lanjut mengisi" pada konfirmasi (kembali ke formulir). */
export async function lanjutMengisi(): Promise<void> {
  klikTombol(TEKS_TUTUP_FORMULIR.lanjut)
  await flushPromises()
}
