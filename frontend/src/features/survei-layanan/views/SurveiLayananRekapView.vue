<script setup lang="ts">
/**
 * Rekap Survei Kepuasan Layanan (F-11, MAKE-084, role 1) — padanan legacy `hr/survey/layanan`: kartu ringkasan per jenis
 * (jumlah + rata-rata, Q7-26), tabel berhalaman dengan filter jenis/rating/periode/cari, unduh XLSX (audit di server).
 * Kritik/saran dirender sebagai TEKS (menutup XSS legacy). Rekap baca-saja: tanpa kolom Aksi ⋮.
 */
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import type { SelectOption } from '@/shared/ui'
import { UiBadge, UiButton, UiCard, UiExportMenu, UiSearchInput, UiSelect, UiStateMessage, UiTableSkeleton } from '@/shared/ui'
import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'

import { surveiLayananService } from '../services/surveiLayanan.service'
import { formatTanggalIndonesia, formatWaktuIndonesia } from '@/shared/utils/dateTime'
import { LABEL_RATING, type BarisSkl, type QuerySkl, type RingkasanSkl } from '../types'

const JENIS: SelectOption[] = [
  { value: '1', label: 'Cuti' },
  { value: '2', label: 'Karis/Karsu' },
  { value: '3', label: 'Kartu Pegawai' },
  { value: '4', label: 'Tugas Belajar' },
  { value: '5', label: 'Izin Belajar' },
]
/** CR-390: nama layanan sama dengan pilihan saringan (master menyimpan kode KARPEG/KARISKARSU). */
const namaJenis = (kode: number, cadangan: string): string => JENIS.find((j) => j.value === String(kode))?.label ?? cadangan
/** Nada lencana Rating (Figma E-05): 5 hijau, 4 biru, 3 kuning, 2–1 merah. */
const NADA_RATING: Record<number, 'success' | 'info' | 'warning' | 'danger'> = { 5: 'success', 4: 'info', 3: 'warning', 2: 'danger', 1: 'danger' }
const TILE = 'rounded-v5-lg border border-v5-border-subtle bg-white/70 p-3'
const TH = 'whitespace-nowrap px-6 py-2.5 text-[0.75rem] font-semibold leading-4 tracking-[0.1px] text-v5-text-muted'
const RATING: SelectOption[] = [5, 4, 3, 2, 1].map((n) => ({ value: String(n), label: `${n} — ${LABEL_RATING[n]}` }))

const ringkasan = ref<RingkasanSkl | null>(null)
const items = ref<BarisSkl[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 20
const jenis = ref('')
const rating = ref('')
const dari = ref('')
const sampai = ref('')
const cari = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const mengunduh = ref(false)
const error = ref('')

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
const pesan = (e: unknown, c: string): string => (isApiError(e) ? e.message : c)
const filterAktif = computed(() => [jenis.value, rating.value, dari.value, sampai.value, cari.value.trim()].some((v) => v !== ''))

function query(): QuerySkl {
  return {
    jenis_rwy: jenis.value ? Number(jenis.value) : undefined,
    rate: rating.value ? Number(rating.value) : undefined,
    dari: dari.value || undefined,
    sampai: sampai.value || undefined,
    q: pemuat.cariBerlaku.value || undefined,
  }
}

async function load(): Promise<void> {
  const saya = pemuat.mulai()
  loading.value = true
  error.value = ''
  try {
    const r = await surveiLayananService.rekap({ ...query(), page: page.value, per_page: perPage })
    if (!pemuat.terkini(saya)) return
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    dimuat.value = false
    error.value = pesan(e, 'Gagal memuat rekap survei.')
  } finally {
    if (pemuat.terkini(saya)) loading.value = false
  }
}

async function loadRingkasan(): Promise<void> {
  try {
    ringkasan.value = await surveiLayananService.ringkasan({ dari: dari.value || undefined, sampai: sampai.value || undefined })
  } catch (e) {
    error.value = pesan(e, 'Gagal memuat ringkasan survei.')
  }
}

// CR-323 (audit #13): Cari ditunda 300 ms (dulu 1 request per ketikan) + penanda respons basi; periode juga
// memuat ulang ringkasan.
const pemuat = useMuatDaftar({ page, filter: [jenis, rating, dari, sampai], cari, muat: load })
watch([dari, sampai], () => void loadRingkasan())

function goTo(n: number): void {
  // CR-323: perubahan halaman dimuat oleh pemantau `useMuatDaftar` (satu request).
  page.value = Math.min(Math.max(1, n), totalPages.value)
}

async function unduh(): Promise<void> {
  mengunduh.value = true
  error.value = ''
  try {
    const blob = await surveiLayananService.unduhXlsx(query())
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = 'survei-layanan.xlsx'
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = pesan(e, 'Gagal mengunduh XLSX.')
  } finally {
    mengunduh.value = false
  }
}

onMounted(() => {
  void load()
  void loadRingkasan()
})
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="skl-rekap">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">Survei Kepuasan Layanan</h1>
      </template>
      <template #actions>
        <!-- CR-212: satu format → tombol langsung "Ekspor Excel" + tooltip ".xlsx — <isi>" (UiExportMenu). -->
        <UiExportMenu :formats="[{ key: 'xlsx', isi: 'Survei sesuai filter' }]" :loading="mengunduh" testid="skl-unduh-xlsx" @select="unduh" />
      </template>

      <p class="px-5 pt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary">
        Penilaian pegawai atas layanan kepegawaian yang telah selesai.
        <template v-if="ringkasan">Periode ringkasan {{ formatTanggalIndonesia(ringkasan.periode.dari) }} s.d. {{ formatTanggalIndonesia(ringkasan.periode.sampai) }}.</template>
      </p>

      <p v-if="error && dimuat" class="mx-5 mt-3 rounded-v5-md bg-danger-soft px-3 py-2 text-[0.8125rem] text-danger-strong" role="alert">{{ error }}</p>

      <div v-if="ringkasan" class="grid gap-3 px-5 pt-3 sm:grid-cols-3 lg:grid-cols-6" data-testid="skl-ringkasan">
        <div v-for="j in ringkasan.per_jenis" :key="j.jenis_rwy" :class="TILE" :data-testid="`skl-ringkasan-${j.jenis_rwy}`">
          <p class="text-[0.75rem] leading-4 text-v5-text-secondary">{{ namaJenis(j.jenis_rwy, j.jenis_layanan) }}</p>
          <p class="text-[1.375rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">{{ j.rata_rata === null ? '—' : j.rata_rata.toFixed(1) }}</p>
          <p class="text-[0.75rem] leading-4 text-v5-text-muted">{{ j.jumlah }} penilaian</p>
        </div>
        <div :class="TILE" data-testid="skl-ringkasan-total">
          <p class="text-[0.75rem] leading-4 text-v5-text-secondary">Seluruh layanan</p>
          <p class="text-[1.375rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">{{ ringkasan.total.rata_rata === null ? '—' : ringkasan.total.rata_rata.toFixed(1) }}</p>
          <p class="text-[0.75rem] leading-4 text-v5-text-muted">{{ ringkasan.total.jumlah }} penilaian</p>
        </div>
      </div>

      <div class="flex flex-wrap items-end gap-3 px-5 pb-4 pt-4" data-testid="skl-filter">
        <UiSelect v-model="jenis" :options="JENIS" clearable label="Jenis layanan" placeholder="Semua layanan" aria-label="Filter jenis layanan" class="w-48" />
        <UiSelect v-model="rating" :options="RATING" clearable label="Rating" placeholder="Semua rating" aria-label="Filter rating" class="w-56" />
        <div class="w-44"><FormField v-model="dari" type="date" label="Dari" name="dari" /></div>
        <div class="w-44"><FormField v-model="sampai" type="date" label="Sampai" name="sampai" /></div>
        <UiSearchInput v-model="cari" placeholder="Cari nama atau NIP" aria-label="Cari nama atau NIP" label="Cari nama atau NIP" class="min-w-[12.5rem] flex-1" />
      </div>

      <div v-if="loading" class="table-fill" data-testid="skl-loading">
        <UiTableSkeleton :rows="6" :cols="8" label="Memuat rekap survei" />
      </div>
      <div v-else-if="error && !dimuat" class="table-fill" data-testid="skl-error">
        <UiStateMessage type="error" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="skl-retry" @click="load">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <!-- CR-267: kosong hanya sesudah respons berhasil. -->
      <div v-else-if="dimuat && items.length === 0" class="table-fill" data-testid="skl-empty">
        <UiStateMessage :type="filterAktif ? 'no-result' : 'no-data'" description="Belum ada penilaian yang cocok." />
      </div>
      <div v-else class="table-fill overflow-x-auto">
        <table class="tabel-rapat min-w-full text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr class="bg-[rgb(29_29_31/0.05)]">
              <th :class="TH">Jenis Layanan</th>
              <th :class="TH">NIP</th>
              <th :class="TH">Nama</th>
              <th :class="TH">Unit Es.I</th>
              <th :class="TH">Unit Es.II</th>
              <th :class="TH">Kritik &amp; Saran</th>
              <th :class="TH">Tgl. Penilaian</th>
              <th :class="TH">Rating</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="row in items" :key="row.id" class="hover:bg-slate-50" :data-testid="`skl-row-${row.id}`">
              <td class="px-6 py-3 text-v5-text">{{ namaJenis(row.jenis_rwy, row.jenis_layanan) }}</td>
              <td class="whitespace-nowrap px-6 py-3 text-v5-text-secondary">{{ row.nip }}</td>
              <td class="px-6 py-3 text-v5-text">{{ row.nama }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ row.unit || '—' }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ row.satker || '—' }}</td>
              <td class="whitespace-pre-line px-6 py-3 text-v5-text-secondary">{{ row.kritik_saran || '—' }}</td>
              <td class="whitespace-nowrap px-6 py-3 text-v5-text-secondary">{{ formatWaktuIndonesia(row.dinilai_at) }}</td>
              <td class="whitespace-nowrap px-6 py-3">
                <UiBadge :tone="NADA_RATING[row.rate] ?? 'neutral'" dot>{{ row.rate }} — {{ LABEL_RATING[row.rate] }}</UiBadge>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="!error && (total > 0 || (loading && dimuat))"
        class="flex flex-wrap items-center justify-between gap-2 border-t border-v5-border-subtle px-6 py-3 text-[0.8125rem] leading-5 text-v5-text-muted"
        data-testid="skl-pagination"
      >
        <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <UiButton variant="secondary" :disabled="page <= 1 || loading" @click="goTo(page - 1)">Sebelumnya</UiButton>
          <UiButton variant="secondary" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">Berikutnya</UiButton>
        </div>
      </div>
    </UiCard>
  </section>
</template>
