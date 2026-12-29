<script setup lang="ts">
/**
 * Master Angka Kredit JF `dm_ak_jf` (MAKE-021, role 1; legacy Data Master > JABATAN > "Angka Kredit JF",
 * `C_jabatan::akjf`). Daftar seluruh pasangan jabatan × gol. ruang (urut sub group, jenjang, pangkat) dengan pencarian
 * di sisi klien (legacy DataTables). Aksi baris lewat menu ⋮ (AGENTS.md §1): hanya Edit — tanpa hapus [K] (hapus legacy
 * tidak berfungsi). Kolom Aksi menempel di kanan (`sticky right-0`, pola CR-038) supaya ⋮ terlihat di layar sempit (CR-052).
 *
 * CR-369 (V5, Figma Flow 48 `3289:303511`): satu kartu kaca berisi judul, keterangan, tombol tambah, pencarian, dan tabel;
 * Gol. Ruang tampil sebagai badge; galat muat = pita di atas pencarian dengan "Coba lagi".
 */
import { Pencil, Plus, RotateCw } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiButton, UiCard, UiNotice, UiSearchInput, UiStateMessage, UiTableSkeleton, useToast } from '@/shared/ui'

import AkJfFormDialog from './AkJfFormDialog.vue'
import { akJfService, type AkJfRow } from './akJf.service'

const items = ref<AkJfRow[]>([])
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
const toast = useToast()
const search = ref('')
const formOpen = ref(false)
const editing = ref<AkJfRow | null>(null)

const angka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 })

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (q === '') return items.value
  return items.value.filter((r) =>
    [r.jabatan, r.group_jabatan, r.sub_group_jabatan, r.jenjang_jf, r.gol_ruang, r.pangkat].some((v) => String(v ?? '').toLowerCase().includes(q)),
  )
})

const idOf = (row: AkJfRow): string => `${row.id_jabatan}-${row.id_pangkat}`

/** Bayangan pemisah kolom Aksi selama tabel masih bisa digeser (pola CR-038 MasterDataView, CR-053). */
const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [filtered, loading])

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    items.value = await akJfService.list()
    dimuat.value = true
  } catch (err) {
    dimuat.value = false
    error.value = isApiError(err) ? err.message : 'Gagal memuat data.'
  } finally {
    loading.value = false
  }
}

function openCreate(): void {
  editing.value = null
  formOpen.value = true
}

function rowActions(): RowAction[] {
  return [{ key: 'edit', label: 'Edit', icon: Pencil }]
}

function onRowAction(row: AkJfRow, key: string): void {
  if (key === 'edit') {
    editing.value = row
    formOpen.value = true
  }
}

async function onSaved(row: AkJfRow): Promise<void> {
  toast.success(`Angka kredit JF ${row.jabatan} gol. ${row.gol_ruang} tersimpan.`)
  await load()
}

onMounted(() => void load())

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold leading-5 text-v5-text-muted'
const TD = 'px-4 py-3'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="ak-jf-page">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.125rem] font-semibold leading-7 tracking-[-0.2px] text-v5-text">Angka Kredit JF</h1>
        <p class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary">
          Angka kredit per jabatan fungsional dan gol. ruang — dipakai menghitung AK kumulatif riwayat angka kredit.
        </p>
      </template>
      <template #actions>
        <UiButton data-testid="ak-jf-add" @click="openCreate"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Angka Kredit JF</UiButton>
      </template>

      <div class="flex flex-col gap-3 border-t border-v5-border-subtle px-5 py-4">
        <UiNotice v-if="error" tone="danger" data-testid="ak-jf-galat">
          <span>{{ error }}</span>
          <UiButton size="sm" appearance="outline" class="ml-3" data-testid="ak-jf-coba-lagi" @click="load"><RotateCw class="h-3.5 w-3.5" aria-hidden="true" /> Coba lagi</UiButton>
        </UiNotice>
        <UiSearchInput v-model="search" placeholder="Cari jabatan, jenjang, atau gol. ruang" label="Cari angka kredit JF" data-testid="ak-jf-search" />
      </div>

      <div ref="tableScroller" class="table-fill scrollbar-slim overflow-x-auto" data-testid="ak-jf-table-scroll" @scroll.passive="updateActionsShadow">
        <table class="tabel-hp min-w-full bg-white text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr>
              <th :class="[TH, 'pl-5']">Jabatan</th>
              <th :class="TH">Group Jabatan</th>
              <th :class="TH">Sub Group Jabatan</th>
              <th :class="TH">Jenjang JF</th>
              <th :class="TH">Gol. Ruang</th>
              <th :class="[TH, 'text-right']">Angka Kredit</th>
              <th :class="[TH, 'sticky right-0 z-10 pr-5 text-right', { 'shadow-sticky-end': actionsShadow }]" data-testid="ak-jf-col-actions">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="loading">
              <td colspan="7" class="p-0"><UiTableSkeleton :rows="6" :cols="7" label="Memuat angka kredit JF" /></td>
            </tr>
            <!-- CR-267: kosong hanya sesudah respons berhasil. -->
            <tr v-else-if="dimuat && filtered.length === 0">
              <td colspan="7" class="p-0" data-testid="ak-jf-kosong"><UiStateMessage type="no-result" title="Belum ada angka kredit JF yang cocok." /></td>
            </tr>
            <tr v-for="row in filtered" v-else :key="idOf(row)" class="group hover:bg-slate-50" :data-testid="`ak-jf-row-${idOf(row)}`">
              <td :class="[TD, 'pl-5 text-v5-text']">{{ row.jabatan }}</td>
              <td :class="[TD, 'text-v5-text-secondary']" data-label="Group">{{ row.group_jabatan ?? '—' }}</td>
              <td :class="[TD, 'text-v5-text-secondary']" data-label="Sub Group">{{ row.sub_group_jabatan ?? '—' }}</td>
              <td :class="[TD, 'text-v5-text-secondary']" data-label="Jenjang">{{ row.jenjang_jf ? `${row.kategori_jf} — ${row.jenjang_jf}` : '—' }}</td>
              <td :class="[TD, 'whitespace-nowrap']" data-label="Gol. Ruang"><UiBadge tone="neutral">{{ row.gol_ruang }}</UiBadge></td>
              <td :class="[TD, 'text-right tabular-nums text-v5-text']" data-label="Angka Kredit">{{ angka.format(row.ak) }}</td>
              <td :class="[TD, 'sticky right-0 z-10 bg-white pr-5 text-right group-hover:bg-slate-50', { 'shadow-sticky-end': actionsShadow }]">
                <RowActionsMenu
                  :actions="rowActions()"
                  :label="`Aksi untuk ${row.jabatan} gol. ${row.gol_ruang}`"
                  :testid="`ak-jf-actions-${idOf(row)}`"
                  @select="onRowAction(row, $event)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </UiCard>

    <AkJfFormDialog v-model:open="formOpen" :row="editing" @saved="onSaved" />
  </section>
</template>
