<script setup lang="ts">
/**
 * Tab "Histori Approval" (legacy `hr/notification/ah`): data yang sudah diproses pengguna pada bulan terpilih
 * (12 bulan terakhir, dari server). Tombol ikon "Buka" membuka halaman sumber.
 *
 * CR-232 (V5 Fase 3, Figma Flow 14 `2452:39576`/`2452:41138`/`2486:58298`/`2486:58679`): tabel pola V5 (header abu sticky,
 * `UiBadge` ber-titik, `UiPagination`), area gulir tabel mandiri (`table-fill` di dalam `UiCard fill` halaman),
 * kosong = `UiStateMessage no-data`, galat = `UiStateMessage error` + "Muat Ulang", jaringan terputus = `offline` +
 * "Coba Lagi". Teks dan label status tetap main.
 *
 * CR-241 (P-6): kolom Approver (nama bergelar) dan Alasan; satu tombol ikon per baris — "Lihat detail" → Detail History
 * hanya-baca bila server mengirim `url_detail_fe` (jenis yang boleh dibuka role itu), selain itu "Buka" → halaman sumber
 * (konket/berita/lkh/cuti tidak punya detail).
 *
 * CR-296 (Catatan Evaluasi Horii 15-12): kategori horizontal "Semua · <jenis>" (pill, jumlah per jenis dari server) dan panel
 * saringan Bulan · Status · Unit/Satker (role 1/3) · rentang Tanggal (menggantikan Bulan bila diisi) sebagai DRAF — berlaku
 * setelah "Terapkan"; "Reset" mengosongkan saringan. Saringan berlaku tampil sebagai chip (× menghapus). Semua disinkron ke URL.
 */
import { ExternalLink, Eye } from 'lucide-vue-next'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import {
  UiBadge,
  UiButton,
  UiChip,
  UiIconButton,
  UiPagination,
  UiSelect,
  UiStateMessage,
  UiTableSkeleton,
  UiTabs,
  UiTextField,
  tipeStateGalat,
  type SelectOption,
  type StateMessageType,
  type TabItem,
} from '@/shared/ui'
import { formatApiDateTime, formatTanggalIndonesia } from '@/shared/utils/dateTime'

import { pathAman } from '../pengajuan'

import { notifikasiService } from '../services/notifikasi.service'
import type { HistoriApproval, ItemApproval, QueryHistori } from '../types'

const PER_PAGE = 20
const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
const STATUS_OPSI: SelectOption[] = ['Disetujui', 'Ditolak', 'Revisi', 'Ditangguhkan'].map((s) => ({ value: s, label: s }))

const TH = 'bg-slate-50 px-5 pb-3 pt-4 align-bottom text-[0.8125rem] font-semibold text-v5-text shadow-[inset_0_-1px_0_rgb(226_232_240)]'

const route = useRoute()
const router = useRouter()
const data = ref<HistoriApproval | null>(null)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const galat = ref('')
const tipeGalat = ref<StateMessageType>('error')
let token = 0

// ── CR-296: saringan di URL (sumber kebenaran) ─────────────────────────────────────────────────────────────────────
const dariQuery = (kunci: string): string => {
  const v = route.query[kunci]
  return (Array.isArray(v) ? v[0] : v) ?? ''
}
const jenis = computed(() => dariQuery('jenis'))
const page = computed(() => Math.max(1, Number.parseInt(dariQuery('page'), 10) || 1))

const query = computed<QueryHistori>(() => ({
  bulan: dariQuery('bulan') || undefined,
  jenis: jenis.value || undefined,
  status: dariQuery('status') || undefined,
  unit: dariQuery('unit') ? Number(dariQuery('unit')) : undefined,
  satker: dariQuery('satker') ? Number(dariQuery('satker')) : undefined,
  tgl_mulai: dariQuery('tgl_mulai') || undefined,
  tgl_akhir: dariQuery('tgl_akhir') || undefined,
  page: page.value,
  per_page: PER_PAGE,
}))

/** Ubah sebagian query URL (nilai kosong dibuang); perubahan saringan kembali ke halaman 1. */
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
  galat.value = ''
  tipeGalat.value = 'error'
  try {
    const hasil = await notifikasiService.historiApproval(query.value)
    if (saya !== token) return
    data.value = hasil
  } catch (e) {
    if (saya !== token) return
    galat.value = isApiError(e) && e.message ? e.message : 'Histori approval gagal dimuat.'
    tipeGalat.value = tipeStateGalat(e)
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(query, () => void muat(), { immediate: true, deep: true })
onBeforeUnmount(() => {
  token++
})

const namaBulan = (b: string): string => {
  const [t, m] = b.split('-')
  return `${NAMA_BULAN[Number(m) - 1] ?? m} ${t}`
}
const opsiBulan = computed<SelectOption[]>(() => (data.value?.pilihan_bulan ?? []).map((b) => ({ value: b, label: namaBulan(b) })))

/** Kategori horizontal "Semua · <jenis>" dengan jumlah per jenis dari server. */
const kategori = computed<TabItem[]>(() => {
  const jumlah = data.value?.jumlah_per_jenis ?? {}
  const semua = Object.values(jumlah).reduce((a, b) => a + b, 0)
  return [
    { value: 'semua', label: 'Semua', badge: semua },
    ...(data.value?.opsi_jenis ?? []).map((o) => ({ value: o.kode, label: o.label, badge: jumlah[o.kode] ?? 0 })),
  ]
})

const opsiLingkup = computed<SelectOption[]>(() =>
  (data.value?.opsi_lingkup ?? []).flatMap((u) => [
    { value: `unit:${u.id}`, label: u.label },
    ...u.satker.map((sk) => ({ value: `satker:${sk.id}`, label: `— ${sk.label}` })),
  ]),
)
const labelLingkup = (nilai: string): string => opsiLingkup.value.find((o) => o.value === nilai)?.label.replace(/^— /, '') ?? nilai

// ── Draf panel (berlaku setelah "Terapkan") ──────────────────────────────────────────────────────────────────────
const lingkupBerlaku = computed(() => (dariQuery('unit') ? `unit:${dariQuery('unit')}` : dariQuery('satker') ? `satker:${dariQuery('satker')}` : ''))
const draf = ref({ bulan: '', status: '', lingkup: '', tglMulai: '', tglAkhir: '' })
function salinDraf(): void {
  draf.value = { bulan: dariQuery('bulan'), status: dariQuery('status'), lingkup: lingkupBerlaku.value, tglMulai: dariQuery('tgl_mulai'), tglAkhir: dariQuery('tgl_akhir') }
}
watch(() => route.query, salinDraf, { immediate: true })

/** Rentang tanggal harus lengkap (keduanya) atau kosong. */
const rentangSetengah = computed(() => Boolean(draf.value.tglMulai) !== Boolean(draf.value.tglAkhir))

function terapkan(): void {
  if (rentangSetengah.value) return
  const [tipe, id] = draf.value.lingkup.split(':')
  setQuery({
    bulan: draf.value.bulan || undefined,
    status: draf.value.status || undefined,
    unit: tipe === 'unit' ? id : undefined,
    satker: tipe === 'satker' ? id : undefined,
    tgl_mulai: draf.value.tglMulai || undefined,
    tgl_akhir: draf.value.tglAkhir || undefined,
  })
}

function reset(): void {
  setQuery({ bulan: undefined, status: undefined, unit: undefined, satker: undefined, tgl_mulai: undefined, tgl_akhir: undefined })
}

/** Chip saringan yang berlaku (bulan bawaan tidak dihitung). */
const chips = computed(() => {
  const out: { key: string; label: string; hapus: Record<string, undefined> }[] = []
  if (dariQuery('tgl_mulai') && dariQuery('tgl_akhir')) {
    out.push({ key: 'tanggal', label: `Tanggal: ${formatTanggalIndonesia(dariQuery('tgl_mulai'))} s.d. ${formatTanggalIndonesia(dariQuery('tgl_akhir'))}`, hapus: { tgl_mulai: undefined, tgl_akhir: undefined } })
  } else if (dariQuery('bulan')) {
    out.push({ key: 'bulan', label: `Bulan: ${namaBulan(dariQuery('bulan'))}`, hapus: { bulan: undefined } })
  }
  if (dariQuery('status')) out.push({ key: 'status', label: `Status: ${dariQuery('status')}`, hapus: { status: undefined } })
  if (lingkupBerlaku.value) out.push({ key: 'lingkup', label: `Unit / Satker: ${labelLingkup(lingkupBerlaku.value)}`, hapus: { unit: undefined, satker: undefined } })
  return out
})
const adaFilter = computed(() => chips.value.length > 0 || Boolean(jenis.value))

/** Satu aksi per baris: Detail History bila ada (`url_detail_fe`, path aman), selain itu halaman sumber. */
function tujuan(row: ItemApproval): { path: string; detail: boolean } | null {
  const detail = pathAman(row.url_detail_fe)
  if (detail) return { path: detail, detail: true }
  const sumber = pathAman(row.url_fe)
  return sumber ? { path: sumber, detail: false } : null
}

function onAction(row: ItemApproval): void {
  const t = tujuan(row)
  if (t) void router.push(t.path)
}

function toneStatus(label: string | null): 'success' | 'danger' | 'warning' | 'neutral' {
  if (label === 'Disetujui') return 'success'
  if (label === 'Ditolak') return 'danger'
  if (label === 'Revisi') return 'warning'
  return 'neutral'
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" data-testid="notifikasi-histori">
    <UiTabs
      :model-value="jenis || 'semua'"
      :items="kategori"
      variant="pill"
      aria-label="Kategori approval"
      class="mb-4"
      data-testid="histori-kategori"
      @update:model-value="(v) => setQuery({ jenis: v === 'semua' ? undefined : v })"
    />

    <form class="mb-3 flex flex-wrap items-end gap-3" data-testid="histori-filter" @submit.prevent="terapkan">
      <div class="w-full sm:w-44">
        <UiSelect v-model="draf.bulan" label="Bulan" :placeholder="data ? namaBulan(data.bulan) : 'Bulan ini'" :options="opsiBulan" clearable data-testid="histori-bulan" />
      </div>
      <div class="w-full sm:w-40">
        <UiSelect v-model="draf.status" label="Status" placeholder="Semua status" :options="STATUS_OPSI" clearable data-testid="histori-status" />
      </div>
      <div v-if="opsiLingkup.length > 0" class="w-full sm:w-60">
        <UiSelect v-model="draf.lingkup" label="Unit / Satker" placeholder="Semua unit / satker" :options="opsiLingkup" clearable searchable data-testid="histori-lingkup" />
      </div>
      <div class="w-full sm:w-44">
        <UiTextField v-model="draf.tglMulai" type="date" label="Tanggal mulai" data-testid="histori-tgl-mulai" />
      </div>
      <div class="w-full sm:w-44">
        <UiTextField v-model="draf.tglAkhir" type="date" label="Tanggal akhir" data-testid="histori-tgl-akhir" />
      </div>
      <div class="flex gap-2">
        <UiButton type="button" variant="secondary" appearance="soft" data-testid="histori-reset" @click="reset">Reset</UiButton>
        <UiButton type="submit" variant="primary" :disabled="rentangSetengah" data-testid="histori-terapkan">Terapkan</UiButton>
      </div>
    </form>

    <ul v-if="chips.length > 0" class="mb-4 flex flex-wrap gap-2" aria-label="Saringan aktif" data-testid="histori-chips">
      <li v-for="c in chips" :key="c.key">
        <UiChip :label="c.label" :testid="`histori-chip-${c.key}`" @remove="setQuery(c.hapus)" />
      </li>
    </ul>

    <div v-if="galat" class="rounded-v5-lg border border-v5-border-subtle" data-testid="histori-galat" :data-state="tipeGalat">
      <UiStateMessage :type="tipeGalat" :title="galat" compact>
        <template #actions>
          <UiButton variant="primary" data-testid="histori-muat-ulang" @click="muat">{{ tipeGalat === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
        </template>
      </UiStateMessage>
    </div>

    <template v-else>
      <div class="table-fill scrollbar-slim overflow-x-auto">
        <table class="tabel-hp w-full min-w-[60rem] border-collapse text-left text-body1" data-testid="histori-table">
          <thead>
            <tr>
              <th scope="col" :class="TH">Waktu</th>
              <th scope="col" :class="TH">Jenis</th>
              <th scope="col" :class="TH">Pegawai</th>
              <th scope="col" :class="TH">Status</th>
              <th scope="col" :class="TH">Approver</th>
              <th scope="col" :class="TH">Alasan</th>
              <th scope="col" :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="memuat && !data">
              <td colspan="7" class="p-0"><UiTableSkeleton :rows="6" :cols="7" /></td>
            </tr>
            <tr v-else-if="data && data.items.length === 0">
              <td colspan="7" class="p-0" data-testid="histori-empty">
                <UiStateMessage
                  :type="adaFilter ? 'no-result' : 'no-data'"
                  :title="adaFilter ? undefined : 'Belum ada data yang Anda proses pada bulan ini.'"
                  compact
                />
              </td>
            </tr>
            <tr
              v-for="row in data?.items ?? []"
              v-else
              :key="row.id"
              class="transition-colors hover:bg-brand-secondary/40"
              :data-testid="`histori-row-${row.id}`"
            >
              <td class="whitespace-nowrap px-5 py-4 text-[0.875rem] text-v5-text">{{ formatApiDateTime(row.waktu) ?? '—' }}</td>
              <td class="px-5 py-4 text-[0.875rem] text-v5-text">{{ row.judul }}</td>
              <td class="px-5 py-4">
                <span class="block text-[0.875rem] font-medium text-v5-text">{{ row.nama ?? '—' }}</span>
                <span class="block text-[0.8125rem] text-v5-text-muted">{{ row.nip }}</span>
              </td>
              <td class="px-5 py-4">
                <UiBadge v-if="row.status_label" :tone="toneStatus(row.status_label)" size="sm" dot>{{ row.status_label }}</UiBadge>
                <span v-else class="text-v5-text-muted">—</span>
              </td>
              <td class="px-5 py-4 text-[0.875rem] text-v5-text" data-label="Approver" :data-testid="`histori-approver-${row.id.replace(':', '-')}`">{{ row.approver?.nama ?? '—' }}</td>
              <td class="max-w-[16rem] break-words px-5 py-4 text-[0.875rem] text-v5-text" data-label="Alasan" :data-testid="`histori-alasan-${row.id.replace(':', '-')}`">{{ row.reason_note ?? '—' }}</td>
              <td class="sticky right-0 bg-white px-5 py-4 text-right">
                <UiIconButton
                  v-if="tujuan(row)?.detail"
                  :icon="Eye"
                  :label="`Lihat detail ${row.judul} ${row.nama ?? row.nip ?? ''}`.trim()"
                  tooltip="Lihat detail"
                  :testid="`histori-detail-${row.id.replace(':', '-')}`"
                  @click="onAction(row)"
                />
                <UiIconButton
                  v-else
                  :icon="ExternalLink"
                  :label="`Buka ${row.judul} ${row.nama ?? row.nip ?? ''}`.trim()"
                  :testid="`histori-buka-${row.id.replace(':', '-')}`"
                  @click="onAction(row)"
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
