/**
 * CR-317 (audit `frontend.md` #4, Filter Daftar Pegawai 6 request/buka): cache per sesi untuk data pilihan yang jarang
 * berubah (opsi master `GET master/{entity}/options`, daftar periode SKP). Kunci → Promise, berlaku ±10 menit, sehingga
 * panel/halaman yang dibuka berulang tidak meminta ulang dan permintaan yang sedang berjalan dipakai bersama.
 *
 * - Respons gagal tidak disimpan (permintaan berikutnya mencoba lagi).
 * - `lupakanOpsiMaster(entity)` dipanggil `masterService` setelah create/update/setStatus/reorder/remove entitas itu.
 * - `lupakanSemuaSimpanan()` dipanggil saat keluar (sesi berakhir) dan sebelum tiap test.
 *
 * Modul ini sengaja tanpa impor ke service mana pun supaya `masterService` bisa memakainya tanpa impor melingkar.
 */
const BERLAKU_MS = 10 * 60 * 1000

/** CR-323 (audit #9): data Beranda jarang berubah dalam satu sesi — disimpan 5 menit (kembali ke Beranda tanpa request ulang). */
export const BERLAKU_BERANDA_MS = 5 * 60 * 1000

const simpanan = new Map<string, { sejak: number; janji: Promise<unknown> }>()

/** Ambil dari cache bila masih berlaku (`berlakuMs`, bawaan ±10 menit); selain itu panggil `ambil` dan simpan Promise-nya. */
export function simpanSementara<T>(kunci: string, ambil: () => Promise<T>, berlakuMs = BERLAKU_MS): Promise<T> {
  const ada = simpanan.get(kunci)
  if (ada && Date.now() - ada.sejak < berlakuMs) return ada.janji as Promise<T>
  const janji = ambil()
  simpanan.set(kunci, { sejak: Date.now(), janji })
  janji.catch(() => {
    if (simpanan.get(kunci)?.janji === janji) simpanan.delete(kunci)
  })
  return janji
}

/** Kunci opsi master: entitas + induk + filter (urut kunci). */
export function kunciOpsiMaster(entity: string, parent?: string | null, filters?: Record<string, string>): string {
  const f = filters ? Object.keys(filters).sort().map((k) => `${k}=${filters[k]}`).join('&') : ''
  return `master:${entity}|${parent ?? ''}|${f}`
}

/** Buang semua opsi master entitas ini (semua induk/filter). */
export function lupakanOpsiMaster(entity: string): void {
  const awalan = `master:${entity}|`
  for (const kunci of [...simpanan.keys()]) if (kunci.startsWith(awalan)) simpanan.delete(kunci)
}

/** Buang semua entri yang kuncinya berawalan `awalan` (mis. `beranda:konten:` saat konten diubah admin). */
export function lupakanSimpanan(awalan: string): void {
  for (const kunci of [...simpanan.keys()]) if (kunci.startsWith(awalan)) simpanan.delete(kunci)
}

/** CR-330: pembersih cache sesi lain (mis. object URL gambar banner) yang ikut dijalankan `lupakanSemuaSimpanan()`. */
const pembersihSesi: Array<() => void> = []

export function saatLupakanSemuaSimpanan(bersihkan: () => void): void {
  pembersihSesi.push(bersihkan)
}

export function lupakanSemuaSimpanan(): void {
  simpanan.clear()
  for (const bersihkan of pembersihSesi) bersihkan()
}
