/**
 * Cache object URL gambar konten per path (CR-117 lanjutan, T-08). Endpoint gambar sengaja `Cache-Control: private, no-store`
 * (privasi), jadi tanpa cache ini setiap pergantian slide / pemasangan ulang komponen mengunduh ulang berkas (bisa 5 MB).
 *
 * Dua lingkup:
 * - **Komponen** (`sediakanCacheGambar()`): cache hidup selama komponen penyedia hidup (dialog popup, halaman Kelola Popup/
 *   Banner) dan semua object URL di-revoke saat penyedia dilepas.
 * - **Sesi** (`sediakanCacheGambar({ sesi: true })`, CR-330): satu cache tingkat modul untuk banner Beranda — membuka Beranda
 *   berkali-kali dalam satu sesi mengunduh tiap gambar sekali. Dikosongkan (object URL di-revoke) saat sesi berakhir
 *   (`clearSession()` → `lupakanSemuaSimpanan()`) dan saat konten diubah dari halaman kelola (`kelola.service`).
 *
 * Kunci cache = `gambar_url` lengkap termasuk penanda versi `?v=…` dari server (CR-330 R1): berkas diganti → alamat baru →
 * unduhan baru, tanpa menunggu sesi berakhir. Object URL versi lama dilepas saat cache dikosongkan.
 *
 * `maks` (CR-403): hanya sejumlah gambar yang terakhir dipakai yang disimpan; yang paling lama tidak dipakai di-revoke. Batasnya
 * harus lebih besar daripada jumlah gambar yang bisa tampil bersamaan. Tanpa `maks`, tidak dibatasi.
 *
 * `GambarKonten` anak memakai cache lewat inject; tanpa penyedia ia memuat dan melepas object URL sendiri seperti sebelumnya.
 */
import { type InjectionKey, inject, onBeforeUnmount, provide } from 'vue'

import { saatLupakanSemuaSimpanan } from '@/shared/services/masterOptionsCache'

import { kontenService } from './services/konten.service'

export interface CacheGambar {
  /** Object URL gambar `path`; diunduh sekali per path (permintaan yang sedang jalan dipakai bersama). */
  ambil(path: string): Promise<string>
  /**
   * Revoke semua object URL dan tolak pemuatan yang belum selesai; cache tetap bisa dipakai lagi (unduhan berikutnya baru).
   * Dipakai saat isi gambar mungkin berubah (konten disimpan) atau sesi berakhir.
   */
  kosongkan(): void
  /** Seperti `kosongkan()`, untuk penyedia yang dilepas (nama lama dipertahankan). */
  lepasSemua(): void
}

const KUNCI: InjectionKey<CacheGambar> = Symbol('cacheGambarKonten')

/** Revoke yang tidak pernah melempar (lingkungan tanpa `URL.revokeObjectURL` tidak boleh menggagalkan pembersihan sesi). */
function cabut(url: string): void {
  try {
    URL.revokeObjectURL(url)
  } catch {
    /* tidak tersedia → tidak ada yang perlu dicabut */
  }
}

export function buatCacheGambar(muat: (path: string) => Promise<Blob> = (p) => kontenService.gambarBlob(p), maks = Infinity): CacheGambar {
  /** Urutan Map = urutan pemakaian, yang paling lama tidak dipakai di depan. */
  const peta = new Map<string, Promise<string>>()
  /** Naik setiap dikosongkan: unduhan yang dimulai pada generasi lama tidak boleh menghasilkan object URL yang hidup. */
  let generasi = 0

  function kosongkan(): void {
    generasi++
    for (const p of peta.values()) void p.then(cabut, () => undefined)
    peta.clear()
  }

  return {
    ambil(path) {
      const ada = peta.get(path)
      if (ada) {
        peta.delete(path)
        peta.set(path, ada)
        return ada
      }

      const milik = generasi
      const p = muat(path).then((blob) => {
        const url = URL.createObjectURL(blob)
        if (milik !== generasi) {
          cabut(url) // cache sudah dikosongkan/dilepas saat unduhan selesai
          throw new Error('cache gambar dilepas')
        }

        return url
      })
      // Gagal → buang dari cache supaya percobaan berikutnya mengunduh lagi.
      p.catch(() => {
        if (peta.get(path) === p) peta.delete(path)
      })
      peta.set(path, p)
      for (const [lama, janji] of peta) {
        if (peta.size <= maks) break
        peta.delete(lama)
        void janji.then(cabut, () => undefined)
      }

      return p
    },
    kosongkan,
    lepasSemua: kosongkan,
  }
}

/** CR-330: cache gambar tingkat sesi (banner Beranda). */
const cacheSesi = buatCacheGambar()

/** Kosongkan cache gambar tingkat sesi dan revoke semua object URL-nya (sesi berakhir / konten banner diubah). */
export function kosongkanCacheGambarSesi(): void {
  cacheSesi.kosongkan()
}

// Ikut semua jalur "lupakan simpanan sesi": `clearSession()` (CR-325) dan pembersihan sebelum tiap test.
saatLupakanSemuaSimpanan(kosongkanCacheGambarSesi)

/**
 * Dipanggil di setup komponen penyedia. Bawaan: cache milik komponen, dilepas saat unmount. `sesi: true` (CR-330): membagikan
 * cache tingkat sesi — TIDAK dilepas saat komponen dilepas.
 */
export function sediakanCacheGambar(opsi: { sesi?: boolean; maks?: number } = {}): CacheGambar {
  if (opsi.sesi) {
    provide(KUNCI, cacheSesi)

    return cacheSesi
  }

  const cache = buatCacheGambar(undefined, opsi.maks)
  provide(KUNCI, cache)
  onBeforeUnmount(() => cache.lepasSemua())

  return cache
}

export function pakaiCacheGambar(): CacheGambar | null {
  return inject(KUNCI, null)
}
