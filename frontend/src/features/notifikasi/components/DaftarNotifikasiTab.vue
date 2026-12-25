<script setup lang="ts">
/**
 * Tab "Notifikasi" (legacy `hr/notification/index`): daftar gabungan milik pengguna, terbaru dulu.
 * Aksi baris tombol ikon (MAKE-099, CR-212): Buka → Tandai dibaca → Hapus (merah, ConfirmDialog). "Buka" menandai dibaca lalu membuka halaman sumber
 * (Q7-31: dibaca saat item dibuka). Hapus hanya untuk notifikasi riwayat (`dapat_dihapus`); layanan tanpa hapus (Q7-33).
 */
import { CheckCheck, ExternalLink, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiBadge, UiButton, UiIconButton, UiNotice, UiPagination, UiSelect, type SelectOption, UiTableSkeleton, useToast } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'
import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'

import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { notifikasiService } from '../services/notifikasi.service'
import type { DaftarNotifikasi, ItemNotifikasi, StatusDaftar } from '../types'

const props = defineProps<{ bolehHapus: boolean }>()

const PER_PAGE = 20
const STATUS_OPSI: SelectOption[] = [
  { value: 'semua', label: 'Semua' },
  { value: 'belum', label: 'Belum dibaca' },
]

const router = useRouter()
const { muatUlang } = useRingkasanNotifikasi()

const data = ref<DaftarNotifikasi | null>(null)
const status = ref<StatusDaftar>('semua')
const page = ref(1)
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const toast = useToast()
const notice = ref<{ tone: 'danger'; text: string } | null>(null)
const hapusRow = ref<ItemNotifikasi | null>(null)
const hapusBusy = ref(false)

const adaBelum = computed(() => (data.value?.belum_dibaca ?? 0) > 0)

function pesan(e: unknown, fallback: string): string {
  return isApiError(e) && e.message ? e.message : fallback
}

async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  try {
    const hasil = await notifikasiService.daftar({ status: status.value, page: page.value, per_page: PER_PAGE })
    if (!pemuat.terkini(saya)) return
    data.value = hasil
    notice.value = null
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    data.value = null // CR-267 R1 (F-2): muat ulang gagal tidak meninggalkan daftar/kosong lama.
    notice.value = { tone: 'danger', text: pesan(e, 'Notifikasi gagal dimuat.') }
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

// CR-324 (N4): ganti status dari halaman > 1 dulu = 2 request; kini satu + respons basi diabaikan.
const pemuat = useMuatDaftar({ page, filter: [status], muat })
onMounted(() => void muat())

function waktu(row: ItemNotifikasi): string {
  return formatApiDateTime(row.waktu) ?? '—'
}

function toneStatus(label: string | null): 'success' | 'danger' | 'warning' | 'info' | 'neutral' {
  switch (label) {
    case 'Disetujui':
      return 'success'
    case 'Ditolak':
      return 'danger'
    case 'Revisi':
    case 'Menunggu':
    case 'Diproses':
      return 'warning'
    case null:
      return 'neutral'
    default:
      return 'info'
  }
}

/** MAKE-099 (AGENTS §1 daftar umpan): tombol ikon langsung; testid `notifikasi-<aksi>-<id>`. */
const idUji = (row: ItemNotifikasi): string => row.id.replace(':', '-')
const bolehHapusBaris = (row: ItemNotifikasi): boolean => props.bolehHapus && row.dapat_dihapus

async function tandai(ids: string[] | 'semua'): Promise<void> {
  try {
    await notifikasiService.baca(ids === 'semua' ? { semua: true } : { ids })
    await Promise.all([muat(), muatUlang()])
  } catch (e) {
    toast.error(pesan(e, 'Notifikasi gagal ditandai dibaca.'))
  }
}

async function buka(row: ItemNotifikasi): Promise<void> {
  if (!row.dibaca) {
    try {
      await notifikasiService.baca({ ids: [row.id] })
      void muatUlang()
    } catch {
      // Tetap buka halaman sumber walau penanda baca gagal.
    }
  }
  if (row.url_fe) await router.push(row.url_fe)
}

function onAction(key: string, row: ItemNotifikasi): void {
  if (key === 'buka') void buka(row)
  else if (key === 'baca') void tandai([row.id])
  else if (key === 'hapus') hapusRow.value = row
}

async function hapus(): Promise<void> {
  const row = hapusRow.value
  if (!row) return
  hapusBusy.value = true
  try {
    await notifikasiService.hapus(row.id)
    toast.success('Notifikasi dihapus.')
    hapusRow.value = null
    await Promise.all([muat(), muatUlang()])
  } catch (e) {
    toast.error(pesan(e, 'Notifikasi gagal dihapus.'))
    hapusRow.value = null
  } finally {
    hapusBusy.value = false
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" data-testid="notifikasi-daftar">
    <div class="mb-4 flex shrink-0 flex-wrap items-end justify-between gap-3">
      <div class="w-full max-w-xs">
        <UiSelect v-model="status" label="Tampilkan" :options="STATUS_OPSI" data-testid="notifikasi-filter-status" />
      </div>
      <UiButton variant="secondary" :disabled="!adaBelum" data-testid="notifikasi-baca-semua" @click="tandai('semua')">
        <CheckCheck class="h-4 w-4" aria-hidden="true" /> Tandai semua dibaca
      </UiButton>
    </div>

    <UiNotice v-if="notice" :tone="notice.tone" class="mb-4" data-testid="notifikasi-notice">{{ notice.text }}
      <UiButton variant="secondary" size="sm" class="mt-2" :loading="memuat" data-testid="notifikasi-coba-lagi" @click="muat">Coba Lagi</UiButton>
    </UiNotice>

    <div class="table-fill scrollbar-slim overflow-x-auto">
      <table class="tabel-hp w-full min-w-[44rem] border-collapse text-left text-body1" data-testid="notifikasi-table">
        <thead>
          <tr class="border-b border-v5-border-subtle text-body2 font-semibold text-v5-text">
            <th scope="col" class="px-4 py-3">Waktu</th>
            <th scope="col" class="px-4 py-3">Jenis</th>
            <th scope="col" class="px-4 py-3">Keterangan</th>
            <th scope="col" class="px-4 py-3">Status</th>
            <th scope="col" class="sticky right-0 bg-white px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-v5-border-subtle">
          <tr v-if="memuat && !data">
            <td colspan="5" class="p-0"><UiTableSkeleton :rows="6" :cols="5" /></td>
          </tr>
          <tr v-else-if="data && data.items.length === 0">
            <td colspan="5" class="p-0" data-testid="notifikasi-empty">
              <div class="isi-kosong px-4 py-10 text-center text-[0.8125rem] leading-5 text-v5-text-muted">
                {{ status === 'belum' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.' }}
              </div>
            </td>
          </tr>
          <tr
            v-for="row in data?.items ?? []"
            v-else
            :key="row.id"
            :class="row.dibaca ? '' : 'bg-brand-primary/5 [--sel-sticky:rgb(245_245_250)]'"
            :data-testid="`notifikasi-row-${row.id}`"
          >
            <td class="whitespace-nowrap px-4 py-3 text-v5-text-secondary">{{ waktu(row) }}</td>
            <td class="px-4 py-3" :class="row.dibaca ? 'text-v5-text-secondary' : 'font-semibold text-v5-text'">{{ row.judul }}</td>
            <td class="max-w-md px-4 py-3 text-v5-text-secondary">
              <span class="sm:line-clamp-2">{{ row.keterangan }}</span>
              <span v-if="row.reason_note" class="block text-caption text-v5-text-muted">Catatan: {{ row.reason_note }}</span>
            </td>
            <td class="px-4 py-3">
              <div class="flex flex-wrap gap-1">
                <UiBadge v-if="row.status_label" :tone="toneStatus(row.status_label)" size="sm">{{ row.status_label }}</UiBadge>
                <UiBadge :tone="row.dibaca ? 'neutral' : 'primary'" size="sm">{{ row.dibaca ? 'Dibaca' : 'Belum Dibaca' }}</UiBadge>
              </div>
            </td>
            <td class="sticky right-0 whitespace-nowrap bg-white px-4 py-3 text-right">
              <div class="inline-flex items-center gap-1">
                <UiIconButton :icon="ExternalLink" :label="`Buka notifikasi ${row.judul}`" :testid="`notifikasi-buka-${idUji(row)}`" @click="onAction('buka', row)" />
                <UiIconButton
                  v-if="!row.dibaca"
                  :icon="CheckCheck"
                  :label="`Tandai dibaca notifikasi ${row.judul}`"
                  :testid="`notifikasi-baca-${idUji(row)}`"
                  @click="onAction('baca', row)"
                />
                <UiIconButton
                  v-if="bolehHapusBaris(row)"
                  :icon="Trash2"
                  tone="danger"
                  :label="`Hapus notifikasi ${row.judul}`"
                  :testid="`notifikasi-hapus-${idUji(row)}`"
                  @click="onAction('hapus', row)"
                />
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <UiPagination v-if="data && data.total > PER_PAGE" v-model:page="page" class="mt-4" :per-page="PER_PAGE" :total="data.total" />

    <ConfirmDialog
      :open="hapusRow !== null"
      title="Hapus notifikasi?"
      :description="hapusRow ? `Notifikasi ${hapusRow.judul} dihapus dari daftar Anda. Data riwayatnya tidak berubah.` : ''"
      confirm-label="Ya, hapus"
      danger
      :loading="hapusBusy"
      keep-open
      @update:open="(v) => (hapusRow = v ? hapusRow : null)"
      @confirm="hapus"
    />
  </div>
</template>
