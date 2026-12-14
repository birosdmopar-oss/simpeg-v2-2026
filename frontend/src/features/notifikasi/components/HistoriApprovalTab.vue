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
 * (konket/berita/lkh/cuti tidak punya detail). Filter jenis/status/satker/tanggal Figma bukan scope (B-7).
 */
import { ExternalLink, Eye } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import { UiBadge, UiButton, UiIconButton, UiPagination, UiSelect, UiStateMessage, UiTableSkeleton, tipeStateGalat, type SelectOption, type StateMessageType } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import { pathAman } from '../pengajuan'

import { notifikasiService } from '../services/notifikasi.service'
import type { HistoriApproval, ItemApproval } from '../types'

const PER_PAGE = 20
const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']

const TH = 'bg-slate-50 px-5 pb-3 pt-4 align-bottom text-[0.8125rem] font-semibold text-v5-text shadow-[inset_0_-1px_0_rgb(226_232_240)]'

const router = useRouter()
const data = ref<HistoriApproval | null>(null)
const bulan = ref('')
const page = ref(1)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const galat = ref('')
const tipeGalat = ref<StateMessageType>('error')

const opsiBulan = computed<SelectOption[]>(() =>
  (data.value?.pilihan_bulan ?? []).map((b) => {
    const [t, m] = b.split('-')
    return { value: b, label: `${NAMA_BULAN[Number(m) - 1] ?? m} ${t}` }
  }),
)

async function muat(): Promise<void> {
  memuat.value = true
  galat.value = ''
  tipeGalat.value = 'error'
  try {
    data.value = await notifikasiService.historiApproval({ bulan: bulan.value || undefined, page: page.value, per_page: PER_PAGE })
    if (!bulan.value) bulan.value = data.value.bulan
  } catch (e) {
    galat.value = isApiError(e) && e.message ? e.message : 'Histori approval gagal dimuat.'
    tipeGalat.value = tipeStateGalat(e)
  } finally {
    memuat.value = false
  }
}

watch(bulan, (_baru, lama) => {
  if (lama === '') return
  page.value = 1
  void muat()
})
watch(page, () => void muat())
onMounted(() => void muat())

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
    <div class="mb-4 w-full max-w-xs">
      <UiSelect v-model="bulan" label="Bulan" :options="opsiBulan" data-testid="histori-bulan" />
    </div>

    <div v-if="galat" class="rounded-v5-lg border border-slate-200" data-testid="histori-galat" :data-state="tipeGalat">
      <UiStateMessage :type="tipeGalat" :title="galat" compact>
        <template #actions>
          <UiButton variant="primary" data-testid="histori-muat-ulang" @click="muat">{{ tipeGalat === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
        </template>
      </UiStateMessage>
    </div>

    <template v-else>
      <div class="table-fill scrollbar-slim overflow-x-auto">
        <table class="w-full min-w-[60rem] border-collapse text-left text-body1" data-testid="histori-table">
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
          <tbody class="divide-y divide-slate-200">
            <tr v-if="memuat && !data">
              <td colspan="7" class="p-0"><UiTableSkeleton :rows="6" :cols="7" /></td>
            </tr>
            <tr v-else-if="data && data.items.length === 0">
              <td colspan="7" class="p-0" data-testid="histori-empty">
                <UiStateMessage type="no-data" title="Belum ada data yang Anda proses pada bulan ini." compact />
              </td>
            </tr>
            <tr
              v-for="row in data?.items ?? []"
              v-else
              :key="row.id"
              class="transition-colors hover:bg-slate-50/70"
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
              <td class="px-5 py-4 text-[0.875rem] text-v5-text" :data-testid="`histori-approver-${row.id.replace(':', '-')}`">{{ row.approver?.nama ?? '—' }}</td>
              <td class="max-w-[16rem] break-words px-5 py-4 text-[0.875rem] text-v5-text" :data-testid="`histori-alasan-${row.id.replace(':', '-')}`">{{ row.reason_note ?? '—' }}</td>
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

      <UiPagination v-if="data && data.total > PER_PAGE" v-model:page="page" class="mt-4" :per-page="PER_PAGE" :total="data.total" />
    </template>
  </div>
</template>
