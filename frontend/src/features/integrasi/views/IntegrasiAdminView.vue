<script setup lang="ts">
/**
 * Halaman Admin → Integrasi (MAKE-078, ISSUE-058 / deviasi K1 Fase 6; PRD Fase 6 §6.2, F6-24) — Super Admin saja.
 *
 * - Tabel log integrasi `GET api/v1/integrasi/log`: filter layanan, status, rentang tanggal (WIB), paginasi, terbaru
 *   dulu; kolom Status hanya badge. Aksi baris lewat menu ⋮ (AGENTS.md §1): "Lihat detail" (log baca-saja, tidak ada
 *   Edit/Hapus).
 * - Tombol level halaman "Tarik Ulang e-Kinerja" → `POST api/v1/integrasi/bkn/tarik` (202 = job diantre). Bukan aksi
 *   baris karena tarik ulang berlaku per periode, bukan per baris log.
 *
 * Figma halaman ini belum ada: tata letak mengikuti halaman Pengaturan lain (Hari Libur, Konfigurasi Web): judul,
 * tombol, filter, tabel, dan paginasi dalam satu kartu kaca (CR-390).
 */
import { Eye, RefreshCw } from 'lucide-vue-next'
import { computed, nextTick, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { useIsDesktop } from '@/shared/composables/useIsDesktop'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiButton, UiCard, UiIconButton, UiPagination, UiSelect, UiStateMessage, UiTableSkeleton, UiTextField, tipeStateGalat, useToast } from '@/shared/ui'

import LogIntegrasiDetailDialog from '../components/LogIntegrasiDetailDialog.vue'
import TarikEkinerjaDialog from '../components/TarikEkinerjaDialog.vue'
import { formatWaktuWib, LABEL_ARAH, LABEL_STATUS, labelLayanan, type LogIntegrasiFilter, type LogIntegrasiRow, type TarikEkinerjaHasil } from '../integrasi.types'
import { logIntegrasiService } from '../services/logIntegrasi.service'

const PER_PAGE = 25

const STATUS_OPTIONS = [
  { value: '1', label: 'Sukses' },
  { value: '2', label: 'Gagal' },
]

const items = ref<LogIntegrasiRow[]>([])
const total = ref(0)
const page = ref(1)
const layananTersedia = ref<string[]>([])
const layanan = ref('')
const status = ref<'' | '1' | '2'>('')
const tanggalMulai = ref('')
const tanggalSelesai = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
const offline = ref(false)
const judul = ref<HTMLElement | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const toast = useToast()

const detail = ref<{ open: boolean; row: LogIntegrasiRow | null }>({ open: false, row: null })
const tarikOpen = ref(false)

const layananOptions = computed(() => layananTersedia.value.map((kode) => ({ value: kode, label: labelLayanan(kode) })))

function filter(): LogIntegrasiFilter {
  return {
    layanan: layanan.value,
    status: status.value,
    tanggal_mulai: tanggalMulai.value,
    tanggal_selesai: tanggalSelesai.value,
    page: page.value,
    per_page: PER_PAGE,
  }
}

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  offline.value = false
  fieldErrors.value = {}
  try {
    const hasil = await logIntegrasiService.list(filter())
    if (saya !== token) return
    items.value = hasil.items
    total.value = hasil.total
    layananTersedia.value = hasil.layanan_tersedia
    dimuat.value = true
  } catch (err) {
    if (saya !== token) return
    dimuat.value = false
    items.value = []
    total.value = 0
    if (isApiError(err) && err.status === 422 && err.errors) {
      fieldErrors.value = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0] ?? '']))
      error.value = 'Filter tidak valid. Periksa isian yang ditandai.'
    } else {
      error.value = isApiError(err) ? err.message : 'Gagal memuat log integrasi.'
      offline.value = tipeStateGalat(err) === 'offline'
    }
  } finally {
    if (saya === token) loading.value = false
  }
}

watch([layanan, status, tanggalMulai, tanggalSelesai], () => {
  page.value = 1
  void load()
})

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [items, loading])

async function cobaLagi(): Promise<void> {
  await load()
  await nextTick()
  judul.value?.focus()
}

function goTo(next: number): void {
  page.value = next
  void load()
}

/** CR-212 R2 (N1): kotak tanggal dipasang ulang saat reset supaya teks tidak sah (model sudah '') tidak tertinggal. */
const kunciTanggal = ref(0)

function resetFilter(): void {
  kunciTanggal.value += 1
  layanan.value = ''
  status.value = ''
  tanggalMulai.value = ''
  tanggalSelesai.value = ''
}

const adaFilter = computed(() => Boolean(layanan.value || status.value || tanggalMulai.value || tanggalSelesai.value))

function waktu(row: LogIntegrasiRow): string {
  return formatWaktuWib(row.created_at)
}

function http(row: LogIntegrasiRow): string {
  return row.http_status === null ? '—' : String(row.http_status)
}

/** Aksi baris (AGENTS.md §1): log baca-saja → hanya "Lihat detail". */
function onRowAction(row: LogIntegrasiRow, key: string): void {
  if (key === 'detail') detail.value = { open: true, row }
}

function onQueued(hasil: TarikEkinerjaHasil): void {
  const sasaran =
    hasil.jenis === 'periode'
      ? 'daftar periode'
      : hasil.tahun !== null && hasil.bulan !== null
        ? `SKP periodik ${String(hasil.bulan).padStart(2, '0')}/${hasil.tahun}`
        : 'SKP periodik (periode terpilih otomatis)'
  toast.success(`Tarik ulang e-Kinerja ${sasaran} masuk antrean. Hasilnya akan tampil di log setelah diproses.`)
}

onMounted(() => {
  void load()
})

/** CR-395 (K-31): di bawah 1024 px kolom Status pindah ke depan, terlihat tanpa menggeser tabel; desktop urutannya tetap. */
const isDesktop = useIsDesktop()
const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold uppercase leading-5 tracking-[0.4px] text-v5-text-muted'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="integrasi-admin-page">
    <UiCard glass fill flush>
      <template #header>
        <h1
          ref="judul"
          tabindex="-1"
          class="rounded-v5-sm text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        >
          Integrasi
        </h1>
        <p class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary">Log panggilan ke dan dari layanan luar (BKN, BSrE, SIASN, FCM, SIMAPI). Disimpan 180 hari.</p>
      </template>
      <template #actions>
        <UiButton data-testid="integrasi-tarik-buka" @click="tarikOpen = true"><RefreshCw class="h-4 w-4" aria-hidden="true" /> Tarik Ulang e-Kinerja</UiButton>
      </template>

      <div class="flex shrink-0 flex-wrap items-end gap-3 border-b border-v5-border-subtle px-5 pb-4" data-testid="integrasi-filters">
        <UiSelect
          v-model="layanan"
          :options="layananOptions"
          clearable
          label="Layanan"
          placeholder="Semua layanan"
          class="w-full sm:w-52"
          :state="fieldErrors.layanan ? 'error' : 'default'"
          :help-text="fieldErrors.layanan ?? ''"
          data-testid="integrasi-filter-layanan"
        />
        <UiSelect
          :model-value="status"
          :options="STATUS_OPTIONS"
          clearable
          label="Status"
          placeholder="Semua status"
          class="w-full sm:w-44"
          :state="fieldErrors.status ? 'error' : 'default'"
          :help-text="fieldErrors.status ?? ''"
          data-testid="integrasi-filter-status"
          @update:model-value="status = ($event ?? '') as '' | '1' | '2'"
        />
        <UiTextField
          :key="`mulai-${kunciTanggal}`"
          v-model="tanggalMulai"
          type="date"
          label="Dari tanggal"
          :max="tanggalSelesai || undefined"
          :state="fieldErrors.tanggal_mulai ? 'error' : 'default'"
          :help-text="fieldErrors.tanggal_mulai ?? ''"
          class="w-full sm:w-44"
          data-testid="integrasi-filter-mulai"
        />
        <UiTextField
          :key="`selesai-${kunciTanggal}`"
          v-model="tanggalSelesai"
          type="date"
          label="Sampai tanggal"
          :min="tanggalMulai || undefined"
          :state="fieldErrors.tanggal_selesai ? 'error' : 'default'"
          :help-text="fieldErrors.tanggal_selesai ?? ''"
          class="w-full sm:w-44"
          data-testid="integrasi-filter-selesai"
        />
        <UiButton v-if="adaFilter" variant="secondary" appearance="ghost" data-testid="integrasi-filter-reset" @click="resetFilter">
          Hapus filter
        </UiButton>
      </div>

      <!-- Area data: skeleton / State Message / tabel (satu-satunya area gulir data, header sticky — CR-069). -->
      <div v-if="loading" class="table-fill bg-white" data-testid="integrasi-memuat">
        <UiTableSkeleton :rows="6" :cols="8" label="Memuat log integrasi" />
      </div>
      <div v-else-if="error" class="table-fill bg-white" data-testid="integrasi-galat">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="integrasi-muat-ulang" @click="cobaLagi">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <!-- CR-267: kosong hanya sesudah respons berhasil. -->
      <div v-else-if="dimuat && items.length === 0" class="table-fill bg-white" data-testid="integrasi-kosong">
        <UiStateMessage :type="adaFilter ? 'no-result' : 'no-data'" description="Belum ada log integrasi yang cocok." />
      </div>
      <div v-else ref="tableScroller" class="table-fill overflow-x-auto bg-white" data-testid="integrasi-log-table-scroll" @scroll.passive="updateActionsShadow">
        <table class="tabel-rapat min-w-full text-[0.875rem] leading-5">
          <thead class="text-left">
            <tr class="border-b border-v5-border-subtle">
              <th :class="TH">Waktu (WIB)</th>
              <th :class="TH">Layanan</th>
              <th v-if="!isDesktop" :class="TH">Status</th>
              <th :class="TH">Arah</th>
              <th :class="TH">Operasi</th>
              <th :class="TH">HTTP</th>
              <th :class="TH">Kode</th>
              <th v-if="isDesktop" :class="TH">Status</th>
              <th :class="[TH, 'sticky right-0 z-30 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr
              v-for="row in items"
              :key="row.id_integrasi_log"
              class="group hover:bg-slate-50"
              :data-testid="`integrasi-log-row-${row.id_integrasi_log}`"
            >
              <td class="whitespace-nowrap px-4 py-4 text-v5-text max-sm:whitespace-normal">{{ waktu(row) }}</td>
              <td class="px-4 py-4 font-medium text-v5-text">{{ labelLayanan(row.layanan) }}</td>
              <td v-if="!isDesktop" class="px-4 py-4">
                <UiBadge :tone="row.status === 1 ? 'success' : 'danger'" dot>{{ LABEL_STATUS[row.status] ?? row.status }}</UiBadge>
              </td>
              <td class="px-4 py-4 text-v5-text-secondary">{{ LABEL_ARAH[row.arah] ?? row.arah }}</td>
              <td class="px-4 py-4 text-v5-text-secondary">{{ row.operasi }}</td>
              <td class="px-4 py-4 text-v5-text-secondary">{{ http(row) }}</td>
              <td class="px-4 py-4 text-v5-text-secondary">{{ row.kode ?? '—' }}</td>
              <td v-if="isDesktop" class="px-4 py-4">
                <UiBadge :tone="row.status === 1 ? 'success' : 'danger'" dot>{{ LABEL_STATUS[row.status] ?? row.status }}</UiBadge>
              </td>
              <td class="sticky right-0 z-10 bg-white px-4 py-4 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                <UiIconButton
                  :icon="Eye"
                  :label="`Lihat detail log ${labelLayanan(row.layanan)} ${row.operasi} #${row.id_integrasi_log}`"
                  :testid="`integrasi-detail-${row.id_integrasi_log}`"
                  @click="onRowAction(row, 'detail')"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="!error && dimuat" class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-v5-border-subtle px-5 py-3 text-[0.8125rem] leading-5 text-v5-text-secondary">
        <span data-testid="integrasi-log-total">{{ total }} log</span>
        <UiPagination :page="page" :per-page="PER_PAGE" :total="total" :disabled="loading" data-testid="integrasi-log-pagination" @update:page="goTo" />
      </div>
    </UiCard>

    <LogIntegrasiDetailDialog v-model:open="detail.open" :row="detail.row" />
    <TarikEkinerjaDialog v-model:open="tarikOpen" @queued="onQueued" />
  </section>
</template>
