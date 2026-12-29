<script setup lang="ts">
/**
 * Tab "History Pengajuan" di halaman Notifikasi (CR-242, P-7; role 2/6/7) — `GET notifikasi/pengajuan`
 * (kontrak `backend/app/Controllers/Api/Notifikasi/README.md`). Figma Flow 08 `2438:195722` (default), `2438:196449`
 * (kosong), `2438:197369` (galat), `2438:196872` (memuat), `2438:197758` (offline).
 *
 * - Jenis (K-1/K-7): Semua · Biodata · Riwayat · Kartu Pegawai · Karis/Karsu (label kartu sama dengan halaman Usulan
 *   Karpeg/Karis); role 6 hanya Semua · Biodata · Riwayat (K-6, server 422 untuk kartu).
 * - Filter Status (Menunggu/Disetujui/Ditolak, angka dari `jumlah_per_status`), cari `q`, paginasi server 10 per halaman
 *   (tanpa pemilih jumlah baris, c8-1). Filter + halaman disinkron ke URL (`tab=pengajuan&jenis=&status=&q=&page=`) supaya
 *   "Kembali" dari Detail memulihkan daftar.
 * - Kolom: Jenis Pengajuan · Data yang Diajukan · Tanggal Pengajuan · Status · Tanggal Diproses · Aksi. Status & label dari
 *   server (tanpa "Sudah Dilihat Admin"/"Digantikan", K-3/K-4); alasan tolak di bawah badge (legacy tooltip `VL:74-80`).
 * - Aksi = satu tombol ikon "Lihat detail" (AGENTS §1 MAKE-098, daftar umpan) → `url_fe` (Detail Pengajuan). Tanpa Hapus.
 * - State V5: `UiTableSkeleton`, `UiStateMessage` kosong / tanpa hasil, galat "Muat Ulang", offline "Coba Lagi".
 */
import { Eye } from 'lucide-vue-next'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { isApiError } from '@/lib/axios'
import {
  UiBadge,
  UiButton,
  UiIconButton,
  UiPagination,
  UiSearchInput,
  UiSelect,
  UiStateMessage,
  UiTableSkeleton,
  UiTabs,
  tipeStateGalat,
  type SelectOption,
  type StateMessageType,
  type TabItem,
} from '@/shared/ui'

import { formatTanggalPengajuan, NADA_STATUS_PENGAJUAN, pathAman } from '../pengajuan'
import { notifikasiService } from '../services/notifikasi.service'
import type { DaftarPengajuan, FilterStatusPengajuan, ItemPengajuan } from '../types'

const PER_PAGE = 10
/** CR-242 R1 (F-2): batas `q` server (≤ 100 karakter; lebih → 422). */
const MAKS_Q = 100
const KOLOM = 6
const TH = 'bg-slate-50 px-5 pb-3 pt-4 align-bottom text-[0.8125rem] font-semibold text-v5-text shadow-[inset_0_-1px_0_rgb(226_232_240)]'
const STATUS: readonly FilterStatusPengajuan[] = ['menunggu', 'disetujui', 'ditolak']
const LABEL_STATUS: Record<Exclude<FilterStatusPengajuan, ''>, string> = { menunggu: 'Menunggu', disetujui: 'Disetujui', ditolak: 'Ditolak' }

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const jenisTabs = computed<TabItem[]>(() => [
  { value: 'semua', label: 'Semua' },
  { value: 'biodata', label: 'Biodata' },
  { value: 'riwayat', label: 'Riwayat' },
  ...(auth.role === Role.PTT ? [] : [{ value: 'karpeg', label: 'Kartu Pegawai' }, { value: 'kariskarsu', label: 'Karis/Karsu' }]),
])

const dariQuery = (kunci: string): string => {
  const v = route.query[kunci]
  return (Array.isArray(v) ? v[0] : v) ?? ''
}

const jenis = computed(() => (jenisTabs.value.some((t) => t.value === dariQuery('jenis')) ? dariQuery('jenis') : 'semua'))
const status = computed<FilterStatusPengajuan>(() => (STATUS.includes(dariQuery('status') as FilterStatusPengajuan) ? (dariQuery('status') as FilterStatusPengajuan) : ''))
const q = computed(() => dariQuery('q'))
// CR-242 R1 (F-3): `?page=` dinormalkan ke bilangan bulat ≥ 1 (mis. "2.5"/"abc"/"-1" → 2/1/1).
const page = computed(() => Math.max(1, Number.parseInt(dariQuery('page'), 10) || 1))
const cari = ref(q.value)

const data = ref<DaftarPengajuan | null>(null)
const memuat = ref(false)
const galat = ref<{ tipe: StateMessageType; pesan: string } | null>(null)
let token = 0
let timer: ReturnType<typeof setTimeout> | undefined

function setQuery(patch: Record<string, string | undefined>, resetPage = true): void {
  const baru: Record<string, string> = {}
  for (const [k, v] of Object.entries({ ...route.query, ...(resetPage ? { page: undefined } : {}), ...patch })) {
    const nilai = Array.isArray(v) ? v[0] : v
    if (typeof nilai === 'string' && nilai !== '') baru[k] = nilai
  }
  void router.replace({ query: baru })
}

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  galat.value = null
  try {
    const hasil = await notifikasiService.pengajuan({ jenis: jenis.value, status: status.value, q: q.value, page: page.value, per_page: PER_PAGE })
    if (saya !== token) return
    data.value = hasil
    if (hasil.items.length === 0 && hasil.total > 0 && page.value > 1) {
      const terakhir = Math.max(1, Math.ceil(hasil.total / PER_PAGE))
      setQuery({ page: terakhir > 1 ? String(terakhir) : undefined }, false)
    }
  } catch (e) {
    if (saya !== token) return
    galat.value = { tipe: tipeStateGalat(e), pesan: isApiError(e) && e.message ? e.message : 'History pengajuan gagal dimuat.' }
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(
  () => [jenis.value, status.value, q.value, page.value],
  () => void muat(),
  { immediate: true },
)
watch(q, (v) => {
  if (v !== cari.value.trim()) cari.value = v
})
watch(cari, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    if (v.trim() !== q.value) setQuery({ q: v.trim() || undefined })
  }, 300)
})
onBeforeUnmount(() => {
  clearTimeout(timer)
  token++
})

const opsiStatus = computed<SelectOption[]>(() =>
  STATUS.map((s) => {
    const k = s as Exclude<FilterStatusPengajuan, ''>
    const n = data.value?.jumlah_per_status[k]
    return { value: s, label: n === undefined ? LABEL_STATUS[k] : `${LABEL_STATUS[k]} (${n})` }
  }),
)

const adaFilter = computed(() => Boolean(status.value || q.value || jenis.value !== 'semua'))

function lihat(row: ItemPengajuan): void {
  const tujuan = pathAman(row.url_fe)
  if (tujuan) void router.push(tujuan)
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" data-testid="history-pengajuan">
    <UiTabs
      :model-value="jenis"
      :items="jenisTabs"
      variant="pill"
      aria-label="Jenis pengajuan"
      class="mb-4"
      @update:model-value="(v) => setQuery({ jenis: v === 'semua' ? undefined : v })"
    />

    <div class="mb-4 flex flex-wrap items-end gap-3">
      <div class="w-full sm:w-56">
        <UiSelect
          :model-value="status"
          label="Status"
          placeholder="Semua status"
          :options="opsiStatus"
          clearable
          data-testid="pengajuan-filter-status"
          @update:model-value="(v) => setQuery({ status: String(v ?? '') || undefined })"
        />
      </div>
      <div class="w-full sm:ml-auto sm:w-72">
        <UiSearchInput v-model="cari" placeholder="Cari jenis atau data pengajuan" label="Cari pengajuan" :max-chars="MAKS_Q" data-testid="pengajuan-cari" />
      </div>
    </div>

    <div v-if="galat" class="rounded-v5-lg border border-v5-border-subtle" data-testid="pengajuan-galat" :data-state="galat.tipe">
      <UiStateMessage :type="galat.tipe" :title="galat.pesan" compact>
        <template #actions>
          <UiButton variant="primary" data-testid="pengajuan-muat-ulang" @click="muat">{{ galat.tipe === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
        </template>
      </UiStateMessage>
    </div>

    <template v-else>
      <div class="table-fill scrollbar-slim overflow-x-auto">
        <table class="tabel-hp w-full min-w-[52rem] border-collapse text-left text-body1" data-testid="pengajuan-table">
          <thead>
            <tr>
              <th scope="col" :class="TH">Jenis Pengajuan</th>
              <th scope="col" :class="TH">Data yang Diajukan</th>
              <th scope="col" :class="TH">Tanggal Pengajuan</th>
              <th scope="col" :class="TH">Status</th>
              <th scope="col" :class="TH">Tanggal Diproses</th>
              <th scope="col" :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="memuat && !data">
              <td :colspan="KOLOM" class="p-0" data-testid="pengajuan-loading"><UiTableSkeleton :rows="8" :cols="KOLOM - 1" /></td>
            </tr>
            <tr v-else-if="!data || data.items.length === 0">
              <td :colspan="KOLOM" class="p-0" data-testid="pengajuan-empty">
                <UiStateMessage :type="adaFilter ? 'no-result' : 'no-data'" compact />
              </td>
            </tr>
            <tr
              v-for="row in data?.items ?? []"
              v-else
              :key="row.id"
              class="transition-colors hover:bg-brand-secondary/40"
              :data-testid="`pengajuan-row-${row.id.replace(':', '-')}`"
              :data-dibaca="row.dibaca === null ? undefined : String(row.dibaca)"
            >
              <td class="px-5 py-4 text-[0.875rem] font-medium text-v5-text">{{ row.label_jenis }}</td>
              <td class="px-5 py-4 text-[0.875rem] text-v5-text [overflow-wrap:anywhere]">{{ row.ringkasan ?? '—' }}</td>
              <td class="whitespace-nowrap px-5 py-4 text-[0.875rem] text-v5-text" data-label="Diajukan">{{ formatTanggalPengajuan(row.tanggal_pengajuan) }}</td>
              <td class="px-5 py-4">
                <UiBadge :tone="NADA_STATUS_PENGAJUAN[row.status]" dot :data-status="row.status">{{ row.status_label }}</UiBadge>
                <p
                  v-if="row.status === 2 && row.reason_note"
                  class="mt-1 max-w-[16rem] text-[0.75rem] leading-4 text-v5-text-muted [overflow-wrap:anywhere]"
                  :data-testid="`pengajuan-alasan-${row.id.replace(':', '-')}`"
                >
                  Alasan: {{ row.reason_note }}
                </p>
              </td>
              <td class="whitespace-nowrap px-5 py-4 text-[0.875rem] text-v5-text" data-label="Diproses">{{ formatTanggalPengajuan(row.tanggal_diproses) }}</td>
              <td class="sticky right-0 bg-white px-5 py-4 text-right">
                <UiIconButton
                  v-if="pathAman(row.url_fe)"
                  :icon="Eye"
                  :label="`Lihat detail ${row.label_jenis}`"
                  :testid="`pengajuan-detail-${row.id.replace(':', '-')}`"
                  @click="lihat(row)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <UiPagination
        v-if="data && data.total > PER_PAGE"
        :page="page"
        class="mt-4"
        :per-page="PER_PAGE"
        :total="data.total"
        :disabled="memuat"
        @update:page="(p) => setQuery({ page: p > 1 ? String(p) : undefined }, false)"
      />
    </template>
  </div>
</template>
