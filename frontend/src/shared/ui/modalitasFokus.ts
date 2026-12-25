/**
 * CR-388: tahu apakah fokus berpindah karena pengguna menavigasi dengan keyboard. Setelah dialog ditutup, fokus dikembalikan
 * oleh program ke tombol pemicunya; `:focus-visible` tidak cukup untuk membedakannya (tetap cocok bila sebelumnya pengguna
 * mengetik di dialog), sehingga keterangan "Aksi untuk …" muncul sendiri. Yang dicatat hanya interaksi TERAKHIR: tombol
 * navigasi (Tab, panah, Home/End, PageUp/PageDown) = navigasi; klik/sentuh dan tombol lain (Enter, Spasi, Esc, huruf) = bukan.
 * Tombol pengubah (Shift, Ctrl, …) diabaikan. Sebelum ada interaksi dianggap navigasi.
 */
const NAVIGASI = new Set(['Tab', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown'])
const PENGUBAH = new Set(['Shift', 'Control', 'Alt', 'Meta', 'CapsLock'])

let navigasi = true

if (typeof document !== 'undefined') {
  document.addEventListener(
    'keydown',
    (e) => {
      if (!PENGUBAH.has(e.key)) navigasi = NAVIGASI.has(e.key)
    },
    true,
  )
  document.addEventListener('pointerdown', () => (navigasi = false), true)
}

export const fokusDariNavigasi = (): boolean => navigasi
