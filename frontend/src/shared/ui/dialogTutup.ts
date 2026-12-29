import { inject, type InjectionKey } from 'vue'

/**
 * CR-295 — konteks penjaga tutup modal/drawer, disediakan `UiDialogRoot` untuk `UiDialogContent` dan isi dialog.
 * - `tandai()`      isi formulir disentuh pengguna (dipanggil otomatis oleh `UiDialogContent` pada `input`/`change`).
 * - `mintaTutup()`  permintaan tutup dari pengguna (×, Batal, Esc): langsung menutup bila formulir bersih; bila terisi/diubah
 *                   menampilkan konfirmasi "Tutup formulir?".
 */
export interface KonteksDialogTutup {
  tandai: () => void
  mintaTutup: () => void
}

export const KUNCI_DIALOG_TUTUP: InjectionKey<KonteksDialogTutup> = Symbol('dialog-tutup')

/** Teks konfirmasi tutup formulir (disetujui Horii, CR-295). */
export const TEKS_TUTUP_FORMULIR = {
  judul: 'Tutup formulir?',
  isi: 'Isian yang belum disimpan akan hilang.',
  lanjut: 'Lanjut mengisi',
  tutup: 'Tutup',
} as const

/**
 * Untuk kontrol isian bersama yang nilainya berubah tanpa peristiwa `input`/`change` asli (pilihan daftar, kalender, seret
 * berkas): panggil fungsi hasilnya tepat saat pengguna mengubah nilai. Di luar `UiDialogRoot` tidak berbuat apa-apa.
 */
export function useTandaiIsian(): () => void {
  const konteks = inject(KUNCI_DIALOG_TUTUP, null)
  return () => konteks?.tandai()
}
