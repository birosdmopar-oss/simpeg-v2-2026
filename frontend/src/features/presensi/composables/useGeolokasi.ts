/**
 * Geolokasi perangkat untuk Presensi Saya (PRD Fase 5A §7.8.3): `navigator.geolocation.getCurrentPosition`
 * (`enableHighAccuracy: true`, `timeout: 10000`, `maximumAge: 0`) diulang tiap 10 detik selama komponen aktif.
 * CR-324: timer berhenti saat tab tersembunyi (tanpa pembacaan GPS); saat terlihat lagi posisi langsung dibaca lalu timer
 * berjalan kembali.
 * Hanya membaca posisi; penilaian dalam/luar radius tetap dari server (`POST presensi/cek-lokasi`, ADR-025).
 * Butuh konteks aman (HTTPS) di produksi (◻ Q5A-22).
 */
import { onBeforeUnmount, ref } from 'vue'

export type StatusGeolokasi = 'memuat' | 'diizinkan' | 'ditolak' | 'tidak-tersedia' | 'galat'

export interface PosisiPerangkat {
  latitude: number
  longitude: number
  akurasi: number | null
  /** `Date.now()` saat posisi dibaca (untuk "diperbarui … detik lalu"). */
  waktu: number
}

export const INTERVAL_GEOLOKASI_MS = 10_000

/** CR-324: cek-lokasi diulang bila perangkat bergeser lebih dari ini (meter) dari posisi putusan terakhir. */
export const GESER_CEK_M = 15
/** CR-324: cek-lokasi diulang bila akurasi GPS berubah lebih dari ini (meter). */
export const AKURASI_BERUBAH_M = 15
/** CR-324: putusan cek-lokasi diperbarui paling lama tiap 60 detik walau perangkat diam. */
export const UMUR_PUTUSAN_MS = 60_000

/** Jarak dua titik (meter, haversine) — hanya untuk mengukur pergeseran perangkat, bukan menilai radius (ADR-025). */
export function jarakMeter(a: { latitude: number; longitude: number }, b: { latitude: number; longitude: number }): number {
  const R = 6_371_000
  const rad = (d: number): number => (d * Math.PI) / 180
  const dLat = rad(b.latitude - a.latitude)
  const dLon = rad(b.longitude - a.longitude)
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.latitude)) * Math.cos(rad(b.latitude)) * Math.sin(dLon / 2) ** 2
  return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)))
}

export function useGeolokasi(intervalMs = INTERVAL_GEOLOKASI_MS) {
  const status = ref<StatusGeolokasi>('memuat')
  const posisi = ref<PosisiPerangkat | null>(null)
  const pesan = ref('')
  let timer: ReturnType<typeof setInterval> | undefined
  let aktif = false

  function baca(): void {
    const geo = typeof navigator !== 'undefined' ? navigator.geolocation : undefined
    if (!geo) {
      status.value = 'tidak-tersedia'
      pesan.value = 'Perangkat atau browser ini tidak mendukung pembacaan lokasi.'
      return
    }
    geo.getCurrentPosition(
      (p) => {
        if (!aktif) return
        status.value = 'diizinkan'
        pesan.value = ''
        posisi.value = {
          latitude: p.coords.latitude,
          longitude: p.coords.longitude,
          akurasi: Number.isFinite(p.coords.accuracy) ? p.coords.accuracy : null,
          waktu: Date.now(),
        }
      },
      (e) => {
        if (!aktif) return
        if (e.code === 1) {
          status.value = 'ditolak'
          pesan.value = 'Akses lokasi ditolak. Izinkan akses lokasi untuk situs ini di pengaturan browser, lalu muat ulang halaman.'
        } else if (e.code === 2) {
          status.value = 'tidak-tersedia'
          pesan.value = 'Lokasi perangkat tidak tersedia. Aktifkan GPS/layanan lokasi.'
        } else {
          status.value = posisi.value ? 'diizinkan' : 'galat'
          pesan.value = 'Pembacaan lokasi melebihi batas waktu. Mencoba lagi…'
        }
      },
      { enableHighAccuracy: true, timeout: 10_000, maximumAge: 0 },
    )
  }

  const tersembunyi = (): boolean => typeof document !== 'undefined' && document.visibilityState === 'hidden'

  function pasangTimer(): void {
    clearInterval(timer)
    timer = setInterval(() => {
      // Izin ditolak tidak akan berubah tanpa interaksi pengguna; tidak perlu meminta berulang.
      if (status.value !== 'ditolak') baca()
    }, intervalMs)
  }

  function lepasTimer(): void {
    clearInterval(timer)
    timer = undefined
  }

  function saatVisibilitas(): void {
    if (!aktif) return
    if (tersembunyi()) {
      lepasTimer()
      return
    }
    if (timer !== undefined) return
    if (status.value !== 'ditolak') baca()
    pasangTimer()
  }

  function mulai(): void {
    if (aktif) return
    aktif = true
    document.addEventListener('visibilitychange', saatVisibilitas)
    if (tersembunyi()) return
    baca()
    pasangTimer()
  }

  function berhenti(): void {
    aktif = false
    document.removeEventListener('visibilitychange', saatVisibilitas)
    lepasTimer()
  }

  onBeforeUnmount(berhenti)

  return { status, posisi, pesan, mulai, berhenti, bacaSekarang: baca }
}
