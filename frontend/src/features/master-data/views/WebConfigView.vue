<script setup lang="ts">
/**
 * Halaman Web Config (G-09, DBV-006/CR-030) — role 1. Menampilkan seluruh key katalog backend per kelompok dengan nilai
 * yang berlaku (tersimpan atau bawaan), lalu key tak dikenal hasil impor. Aksi baris lewat menu titik tiga
 * (AGENTS.md bagian 1): Edit (key katalog) → Hapus (danger, hanya bila ada nilai tersimpan; nilai kembali ke bawaan,
 * lewat ConfirmDialog). Tabel ini tidak punya status 1/2/10, jadi kolom Keterangan hanya badge Bawaan/Tidak valid/
 * Tidak dikenal. Nilai HTML ditampilkan sebagai teks (tidak dirender).
 *
 * CR-199 (V5, izin #26.6, pola Master Data CR-198): satu kartu kaca (judul + subjudul main), toolbar UiSearchInput
 * (U1, testid tetap; penyaringan di klien seperti main), tabel TETAP per grup (termasuk grup Kop Dokumen PDF CR-191) dengan
 * label grup sticky kiri dan kolom Aksi sticky kanan, badge pill, State Message (memuat / tidak ditemukan + Reset Filter /
 * galat + Coba lagi, fokus U10), toast teks main (K4), Hapus = ConfirmDialog merah keep-open + fokus kembali. Tanpa
 * paginasi seperti main.
 */
import { Pencil, Trash2 } from 'lucide-vue-next'
import { computed, nextTick, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiButton, UiCard, UiSearchInput, UiStateMessage, UiTableSkeleton, tipeStateGalat, useToast } from '@/shared/ui'

import WebConfigFormDialog from '../components/WebConfigFormDialog.vue'
import { webConfigService } from '../services/webConfig.service'
import { WEB_CONFIG_TYPE_LABELS, type WebConfigItem } from '../webConfig.types'

const toast = useToast()
const items = ref<WebConfigItem[]>([])
const search = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
const error = ref('')
const offline = ref(false)

const formOpen = ref(false)
const editing = ref<WebConfigItem | null>(null)
const confirm = ref<{ open: boolean; item: WebConfigItem | null; loading: boolean }>({ open: false, item: null, loading: false })

/**
 * ISSUE-029 (CR-053): kolom Aksi menempel di kanan area tabel (`sticky right-0`) supaya header "Aksi" dan tombol ⋮ selalu
 * terlihat di 600/390 px; bayangan hanya selama masih ada kolom tergulir di bawahnya (pola `MasterDataView`).
 */
const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [items, loading, search])

/** Kelompok berurutan sesuai katalog, setelah filter pencarian (label atau config_name). */
const groups = computed(() => {
  const q = search.value.trim().toLowerCase()
  const result: Array<{ name: string; items: WebConfigItem[] }> = []
  for (const item of items.value) {
    if (q !== '' && !item.label.toLowerCase().includes(q) && !item.config_name.toLowerCase().includes(q)) continue
    let group = result.find((g) => g.name === item.group)
    if (!group) {
      group = { name: item.group, items: [] }
      result.push(group)
    }
    group.items.push(item)
  }
  return result
})

/** Teks tampilan nilai (HTML sebagai teks, dipotong). */
function display(item: WebConfigItem): string {
  const value = item.effective ?? ''
  if (value === '') return '—'
  return value.length > 120 ? `${value.slice(0, 117)}...` : value
}

function testidOf(item: WebConfigItem): string {
  return item.config_name.replace(/[^A-Za-z0-9_-]/g, '-')
}

function messageOf(err: unknown, fallback: string): string {
  return isApiError(err) ? err.message : fallback
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    items.value = await webConfigService.list()
  } catch (err) {
    error.value = messageOf(err, 'Gagal memuat web config.')
    offline.value = tipeStateGalat(err) === 'offline'
  } finally {
    loading.value = false
  }
}

function rowActions(item: WebConfigItem): RowAction[] {
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: !item.known },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: item.is_default },
  ]
}

function onRowAction(item: WebConfigItem, key: string): void {
  if (key === 'edit') {
    editing.value = item
    formOpen.value = true
  } else if (key === 'delete') {
    confirm.value = { open: true, item, loading: false }
  }
}

function onSaved(item: WebConfigItem): void {
  toast.success(`"${item.label}" disimpan.`)
  void load()
}

const confirmDescription = computed(() => {
  const item = confirm.value.item
  if (!item) return ''
  if (!item.known) return 'Baris key tak dikenal ini dihapus permanen (tercatat di log audit).'
  const fallback = item.default === null || item.default === '' ? 'kosong / belum diatur' : item.default
  return `Nilai tersimpan dihapus dan aplikasi kembali memakai nilai bawaan (${fallback}). Perubahan tercatat di log audit.`
})

const judul = ref<HTMLElement | null>(null)

/** U10: Reset Filter (kosongkan cari, penyaringan di klien) → fokus ke kotak cari; Coba lagi → judul halaman. */
async function resetFilter(): Promise<void> {
  search.value = ''
  await nextTick()
  document.querySelector<HTMLElement>('input[data-testid="web-config-search"]')?.focus()
}

async function cobaLagi(): Promise<void> {
  await load()
  await nextTick()
  judul.value?.focus()
}

async function onConfirmDelete(): Promise<void> {
  const item = confirm.value.item
  if (!item) return
  const id = testidOf(item)
  confirm.value.loading = true
  try {
    await webConfigService.remove(item.config_name)
    toast.success(item.known ? `"${item.label}" kembali ke nilai bawaan.` : `Key "${item.config_name}" dihapus.`)
    confirm.value.open = false
    await load()
  } catch (err) {
    toast.error(messageOf(err, 'Gagal menghapus.'))
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
  await nextTick()
  const pemicu = document.querySelector<HTMLElement>(`[data-testid="web-config-actions-${id}"]`)
  ;(pemicu ?? judul.value)?.focus()
}

onMounted(() => {
  void load()
})

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold uppercase leading-5 tracking-[0.4px] text-v5-text-muted'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="web-config-page">
    <UiCard glass fill flush>
      <template #header>
        <h1
          ref="judul"
          tabindex="-1"
          class="rounded-v5-sm text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        >
          Konfigurasi Web
        </h1>
        <p class="mt-0.5 max-w-3xl text-[0.8125rem] leading-5 text-v5-text-secondary">
          Parameter sistem (identitas instansi, kop PDF, tarif potongan tukin, uang makan, dll.). Perubahan langsung dipakai
          aplikasi; menghapus nilai mengembalikannya ke nilai bawaan.
        </p>
      </template>

      <div class="flex shrink-0 flex-wrap items-end gap-3 border-b border-v5-border-subtle px-5 pb-4" data-testid="web-config-filters">
        <UiSearchInput v-model="search" placeholder="Cari nama atau key" label="Cari web config" class="min-w-[12.5rem] flex-1 sm:max-w-md" data-testid="web-config-search" />
      </div>

      <div v-if="loading" class="table-fill bg-white" data-testid="web-config-loading">
        <UiTableSkeleton :rows="8" :cols="4" label="Memuat web config" />
      </div>
      <div v-else-if="error" class="table-fill bg-white" data-testid="web-config-error">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="web-config-retry" @click="cobaLagi">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="groups.length === 0" class="table-fill bg-white" data-testid="web-config-empty">
        <UiStateMessage v-if="search.trim() !== ''" type="no-result" description="Tidak ada web config yang cocok.">
          <template #actions>
            <UiButton variant="secondary" data-testid="web-config-reset-filter" @click="resetFilter">Reset Filter</UiButton>
          </template>
        </UiStateMessage>
        <UiStateMessage v-else type="no-data" description="Tidak ada web config yang cocok." />
      </div>
      <div
        v-else
        ref="tableScroller"
        class="table-fill overflow-x-auto bg-white"
        data-testid="web-config-table-scroll"
        @scroll.passive="updateActionsShadow"
      >
        <table class="tabel-hp min-w-full text-[0.875rem] leading-5">
          <thead class="text-left">
            <tr class="border-b border-v5-border-subtle">
              <th :class="TH">Nama</th>
              <th :class="TH">Nilai</th>
              <th :class="TH">Tipe</th>
              <th :class="TH">Keterangan</th>
              <th
                :class="[TH, 'sticky right-0 z-30 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]"
                data-testid="web-config-col-actions"
              >
                Aksi
              </th>
            </tr>
          </thead>
          <tbody v-for="group in groups" :key="group.name" class="divide-y divide-v5-border-subtle">
            <tr class="bg-brand-secondary/60">
              <!-- CR-058: label grup menempel di kiri area gulir (pasangan kolom Aksi sticky kanan), tidak ikut tergulir. -->
              <th colspan="5" class="p-0 text-left text-[0.75rem] font-semibold uppercase tracking-[0.4px] text-brand-primary" scope="colgroup">
                <span class="sticky left-0 inline-block whitespace-nowrap px-4 py-2" :data-testid="`web-config-group-${group.name}`">{{ group.name }}</span>
              </th>
            </tr>
            <tr v-for="item in group.items" :key="item.config_name" class="group hover:bg-slate-50" :data-testid="`web-config-row-${testidOf(item)}`">
              <td class="px-4 py-3">
                <div class="font-medium text-v5-text">{{ item.label }}</div>
                <code class="text-[0.75rem] text-v5-text-secondary">{{ item.config_name }}</code>
              </td>
              <td class="max-w-md whitespace-pre-line break-words px-4 py-3 text-v5-text" data-testid="web-config-value">{{ display(item) }}</td>
              <td class="px-4 py-3 text-v5-text-secondary">{{ item.type ? WEB_CONFIG_TYPE_LABELS[item.type] : '—' }}</td>
              <td class="px-4 py-3">
                <UiBadge v-if="!item.known" tone="warning" dot data-badge="unknown">Tidak dikenal</UiBadge>
                <UiBadge v-else-if="item.is_default" tone="neutral" dot data-badge="default">Bawaan</UiBadge>
                <UiBadge v-else-if="!item.valid" tone="danger" dot data-badge="invalid">Tidak valid — memakai bawaan</UiBadge>
              </td>
              <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                <RowActionsMenu
                  :actions="rowActions(item)"
                  :label="`Aksi untuk ${item.label}`"
                  :testid="`web-config-actions-${testidOf(item)}`"
                  @select="onRowAction(item, $event)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </UiCard>

    <WebConfigFormDialog v-model:open="formOpen" :item="editing" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="`Hapus nilai &quot;${confirm.item?.label ?? ''}&quot;?`"
      :description="confirmDescription"
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      keep-open
      @confirm="onConfirmDelete"
    />
  </section>
</template>
