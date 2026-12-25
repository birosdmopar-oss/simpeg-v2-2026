<script setup lang="ts">
/**
 * Kartu Presensi di kolom kanan Beranda pegawai (Q7-42; CR-343, Figma Opsi 4 `3176:290661`, putusan Horii 21-12 opsi a).
 *
 * HANYA-BACA: tanggal & jam setempat, status hari ini, dan riwayat terakhir diambil dari API yang sudah ada
 * (`presensi/saya/hari-ini`, `presensi/saya?bulan=`). Tombol besar adalah TAUTAN ke halaman "Presensi Saya" — perekaman
 * (geolokasi, cek radius) tetap hanya di `PresensiPage`; Beranda tidak merekam apa pun. Teks tombol mengikuti status hari
 * ini (Rekam Masuk → Rekam Pulang → Presensi Saya).
 *
 * "Kehadiran bulan ini" (Hadir/Terlambat/Cuti) di frame TIDAK ditampilkan: riwayat pribadi tidak memuat field status.
 * Data di-cache per sesi (pola CR-323) tetapi hanya 1 menit: modul presensi tidak boleh diubah jalur lain (PRD v2.0 §3),
 * jadi `PresensiPage` tidak membuang cache ini sesudah merekam — masa berlaku pendek menjaga status tidak lama basi.
 * Status gagal dimuat → kartu tetap menampilkan tautan (tanpa jam dan riwayat).
 */
import { CalendarCheck, ChevronRight, MousePointerClick } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { formatJam, formatTanggal, presensiService } from '@/features/presensi/services/presensi.service'
import type { BarisPresensi, PresensiHariIni } from '@/features/presensi/types'
import { simpanSementara } from '@/shared/services/masterOptionsCache'
import { UiContentSkeleton } from '@/shared/ui'

/** Jumlah baris riwayat yang ditampilkan (frame: 5 baris). */
const JUMLAH_RIWAYAT = 5
/** Masa berlaku cache presensi Beranda (lihat catatan di atas). */
const BERLAKU_PRESENSI_MS = 60 * 1000

const hariIni = ref<PresensiHariIni | null>(null)
const riwayat = ref<BarisPresensi[]>([])
const memuat = ref(true)

// Jam tampilan = jam server saat diambil + waktu berjalan (hanya tampilan; tidak menentukan apa pun).
let diambilPada = 0
const sekarang = ref(Date.now())
let tick: ReturnType<typeof setInterval> | undefined

const jamTampil = computed(() => {
  const m = /^(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(hariIni.value?.jam_lokal ?? '')
  if (!m) return null
  const lewat = Math.max(0, Math.floor((sekarang.value - diambilPada) / 1000))
  const total = (Number(m[1]) * 3600 + Number(m[2]) * 60 + Number(m[3] ?? 0) + lewat) % 86400
  const p = (n: number): string => String(n).padStart(2, '0')
  return `${p(Math.floor(total / 3600))}:${p(Math.floor((total % 3600) / 60))}`
})
const tanggalTampil = computed(() => {
  if (!hariIni.value) return null
  const t = formatTanggal(hariIni.value.tanggal_lokal)
  return t.hari ? `${t.hari}, ${t.tanggal}` : t.tanggal
})

const teksTombol = computed(() => {
  const p = hariIni.value?.presensi
  if (!hariIni.value) return 'Presensi Saya'
  if (!p?.jam_masuk) return 'Rekam Masuk'
  return p.jam_pulang ? 'Presensi Saya' : 'Rekam Pulang'
})

/** Keterangan jendela waktu (kalimat sama dengan halaman Presensi Saya). */
const keterangan = computed(() => {
  const h = hariIni.value
  if (!h) return 'Rekam masuk / pulang hari ini'
  const rentang = (j: [string, string]): string => `${formatJam(j[0])}–${formatJam(j[1])}`
  if (!h.presensi?.jam_masuk) return `Presensi masuk hanya dapat direkam pukul ${rentang(h.jendela.masuk)} waktu setempat.`
  if (!h.presensi.jam_pulang) return `Presensi pulang hanya dapat direkam pukul ${rentang(h.jendela.pulang)} waktu setempat.`
  return `Presensi masuk hari ini sudah terekam pukul ${formatJam(h.presensi.jam_masuk)}, pulang pukul ${formatJam(h.presensi.jam_pulang)}.`
})

onMounted(async () => {
  try {
    const hasil = await simpanSementara(
      'beranda:presensi:hari-ini',
      async () => ({ data: await presensiService.hariIni(), pada: Date.now() }),
      BERLAKU_PRESENSI_MS,
    )
    hariIni.value = hasil.data
    diambilPada = hasil.pada
    sekarang.value = Date.now()
    tick = setInterval(() => (sekarang.value = Date.now()), 15_000)
    const bulan = hasil.data.tanggal_lokal.slice(0, 7)
    const r = await simpanSementara(`beranda:presensi:riwayat:${bulan}`, () => presensiService.riwayatSaya(bulan, 1, 31), BERLAKU_PRESENSI_MS)
    riwayat.value = [...r.items].sort((a, b) => b.tgl.localeCompare(a.tgl)).slice(0, JUMLAH_RIWAYAT)
  } catch {
    // Diam: kartu tetap menautkan ke Presensi Saya (tanpa jam dan riwayat). Tanpa log supaya spec yang tidak me-mock
    // layanan presensi tidak menulis ke konsol sesudah test selesai (lihat src/test/setup.ts).
  } finally {
    memuat.value = false
  }
})

onBeforeUnmount(() => {
  if (tick !== undefined) clearInterval(tick)
})
</script>

<template>
  <section class="glass-regular flex flex-col gap-6 rounded-v5-xl p-6" aria-label="Presensi Saya" data-testid="beranda-presensi">
    <div class="flex flex-col items-center gap-6 text-center">
      <p v-if="tanggalTampil" class="text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px] text-v5-text-secondary" data-testid="beranda-presensi-tanggal">
        {{ tanggalTampil }}
      </p>
      <p v-if="jamTampil" class="flex items-center gap-2.5" data-testid="beranda-presensi-jam">
        <span class="text-[3rem] font-semibold leading-[3.625rem] tracking-[-1px] tabular-nums text-v5-text">{{ jamTampil }}</span>
        <span class="rounded-v5-sm bg-info-soft px-2 py-0.5 text-[0.8125rem] font-medium leading-5 text-info-strong">
          {{ hariIni && hariIni.zonasi_menit > 0 ? 'Waktu setempat' : 'WIB' }}
        </span>
      </p>

      <RouterLink
        :to="{ name: 'presensi-saya' }"
        class="flex h-[8.25rem] w-[8.25rem] flex-col items-center justify-center gap-2.5 rounded-v5-xl bg-brand-primary text-white shadow-v5-button transition hover:brightness-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2"
        aria-label="Presensi Saya — rekam masuk atau pulang"
        data-testid="beranda-presensi-saya"
      >
        <MousePointerClick class="h-8 w-8" aria-hidden="true" />
        <span class="text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px]">{{ teksTombol }}</span>
      </RouterLink>

      <p class="max-w-[19rem] text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary" data-testid="beranda-presensi-keterangan">{{ keterangan }}</p>
    </div>

    <UiContentSkeleton v-if="memuat" varian="daftar" label="Memuat presensi" />

    <div v-else-if="hariIni" class="flex flex-col gap-4 border-t border-v5-border-subtle pt-6" data-testid="beranda-presensi-riwayat">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h2 class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">Riwayat Kehadiran</h2>
          <p class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text-secondary">{{ JUMLAH_RIWAYAT }} rekaman terakhir bulan ini</p>
        </div>
        <RouterLink
          :to="{ name: 'presensi-saya' }"
          class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-v5-sm bg-v5-disabled text-v5-text-secondary transition hover:bg-v5-secondary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue"
          aria-label="Buka riwayat presensi lengkap"
          data-testid="beranda-presensi-riwayat-semua"
        >
          <ChevronRight class="h-4 w-4" aria-hidden="true" />
        </RouterLink>
      </div>

      <p v-if="riwayat.length === 0" class="text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="beranda-presensi-riwayat-kosong">Belum ada presensi bulan ini.</p>
      <ul v-else class="flex flex-col gap-3">
        <li v-for="b in riwayat" :key="b.tgl" class="flex items-center gap-3 max-sm:gap-2" :data-testid="`beranda-presensi-riwayat-${b.tgl}`">
          <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-v5-sm bg-info-soft text-info-strong" aria-hidden="true">
            <CalendarCheck class="h-[1.125rem] w-[1.125rem]" />
          </span>
          <span class="min-w-0 flex-1 text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px] text-v5-text">{{ formatTanggal(b.tgl).tanggal }}</span>
          <span
            class="rounded-v5-sm px-2 py-0.5 text-[0.8125rem] font-medium leading-5 tabular-nums max-sm:px-1.5"
            :class="b.jam_masuk ? 'bg-success-soft text-success-strong' : 'bg-v5-disabled text-v5-text-muted'"
            :aria-label="`Jam masuk ${formatJam(b.jam_masuk)}`"
            >{{ formatJam(b.jam_masuk) }}</span
          >
          <span
            class="rounded-v5-sm px-2 py-0.5 text-[0.8125rem] font-medium leading-5 tabular-nums max-sm:px-1.5"
            :class="b.jam_pulang ? 'bg-danger-soft text-danger-strong' : 'bg-v5-disabled text-v5-text-muted'"
            :aria-label="`Jam pulang ${formatJam(b.jam_pulang)}`"
            >{{ formatJam(b.jam_pulang) }}</span
          >
        </li>
      </ul>
    </div>
  </section>
</template>
