<script setup lang="ts">
/**
 * Kelola form digital (F-06, MAKE-083, role 1; PRD Fase 7 v2.0 §5.7). Aksi baris lewat menu ⋮ (AGENTS.md bagian 1):
 * Edit → Aktifkan/Nonaktifkan → Lihat respons → Lihat target → Hapus (ConfirmDialog). Kolom Status hanya badge.
 * Hapus = lunak (status Dihapus, jawaban tetap — Q7-19); form yang sudah dijawab terkunci pertanyaannya (Q7-25).
 */
import { ClipboardList, Pencil, Plus, Power, PowerOff, Trash2, Users } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import type { SelectOption } from '@/shared/ui'
import { UiBadge, UiButton, UiCard, UiSearchInput, UiSelect, UiStateMessage, UiTableSkeleton, useToast } from '@/shared/ui'
import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'

import FormDigitalEditorDialog from '../components/FormDigitalEditorDialog.vue'
import FormDigitalTargetDialog from '../components/FormDigitalTargetDialog.vue'
import { FORM_DIGITAL_ROUTE } from '../routes'
import { formDigitalService } from '../services/formDigital.service'
import type { FormRingkas } from '../types'

const LABEL: Record<number, string> = { 1: 'Aktif', 2: 'Tidak Aktif', 10: 'Dihapus' }
const NADA: Record<number, 'success' | 'neutral' | 'danger'> = { 1: 'success', 2: 'neutral', 10: 'danger' }
/** Kolom tabel V5 (Figma E-01): judul sel header + bantalan. */
const TH = 'whitespace-nowrap px-6 py-2.5 text-[0.75rem] font-semibold leading-4 tracking-[0.1px] text-v5-text-muted'
const FILTER: SelectOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
  { value: '10', label: 'Dihapus' },
]

const router = useRouter()
const items = ref<FormRingkas[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 20
const cari = ref('')
const statusFilter = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
const toast = useToast()
const busy = ref(false)

const editorOpen = ref(false)
const editingId = ref<number | null>(null)
const targetRow = ref<FormRingkas | null>(null)
const confirm = ref<{ open: boolean; row: FormRingkas | null; loading: boolean }>({ open: false, row: null, loading: false })

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
const pesan = (e: unknown, c: string): string => (isApiError(e) ? e.message : c)
const filterAktif = computed(() => cari.value.trim() !== '' || statusFilter.value !== '')
const angka = (n: number): string => n.toLocaleString('id-ID')
const tanggal = (v: string): string => {
  const d = new Date(`${v.slice(0, 10)}T00:00:00`)
  return Number.isNaN(d.getTime()) ? v : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}
const periode = (row: FormRingkas): string => `${tanggal(row.tgl_mulai)} s.d. ${tanggal(row.tgl_akhir)}`

async function load(): Promise<void> {
  const saya = pemuat.mulai()
  loading.value = true
  error.value = ''
  try {
    const r = await formDigitalService.daftar({
      page: page.value,
      per_page: perPage,
      q: pemuat.cariBerlaku.value || undefined,
      status: statusFilter.value ? Number(statusFilter.value) : undefined,
    })
    if (!pemuat.terkini(saya)) return
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    dimuat.value = false
    error.value = pesan(e, 'Gagal memuat form digital.')
  } finally {
    if (pemuat.terkini(saya)) loading.value = false
  }
}

// CR-323 (audit #13): Cari ditunda 300 ms (dulu 1 request per ketikan) + penanda respons basi.
const pemuat = useMuatDaftar({ page, filter: [statusFilter], cari, muat: load })

function goTo(n: number): void {
  // CR-323: perubahan halaman dimuat oleh pemantau `useMuatDaftar` (satu request).
  page.value = Math.min(Math.max(1, n), totalPages.value)
}

function tambah(): void {
  editingId.value = null
  editorOpen.value = true
}

function onSaved(): void {
  toast.success(editingId.value ? 'Form diperbarui.' : 'Form ditambahkan.')
  void load()
}

async function jalankan(aksi: () => Promise<void>, sukses: string, gagal: string): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    await aksi()
    toast.success(sukses)
    await load()
  } catch (e) {
    toast.error(pesan(e, gagal))
  } finally {
    busy.value = false
  }
}

function rowActions(row: FormRingkas): RowAction[] {
  const dihapus = row.status === 10
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: dihapus },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: row.status !== 1, disabled: busy.value },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: row.status !== 2, disabled: busy.value },
    { key: 'respons', label: 'Lihat respons', icon: ClipboardList },
    { key: 'target', label: 'Lihat target', icon: Users },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: dihapus },
  ]
}

function onRowAction(row: FormRingkas, key: string): void {
  if (key === 'edit') {
    editingId.value = row.id
    editorOpen.value = true
  } else if (key === 'activate' || key === 'deactivate') {
    const status = key === 'activate' ? 1 : 2
    void jalankan(() => formDigitalService.setStatus(row.id, status), status === 1 ? 'Form diaktifkan.' : 'Form dinonaktifkan.', 'Gagal mengubah status.')
  } else if (key === 'respons') {
    void router.push({ name: FORM_DIGITAL_ROUTE.RESPONS, params: { id: row.id } })
  } else if (key === 'target') {
    targetRow.value = row
  } else if (key === 'delete') {
    confirm.value = { open: true, row, loading: false }
  }
}

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row) return
  confirm.value.loading = true
  await jalankan(() => formDigitalService.hapus(row.id), 'Form dihapus.', 'Gagal menghapus form.')
  confirm.value = { open: false, row: null, loading: false }
}

onMounted(() => void load())
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="form-digital-kelola">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">Form Digital</h1>
      </template>
      <template #actions>
        <UiButton variant="primary" data-testid="form-digital-add" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah form</UiButton>
      </template>

      <p class="px-5 pt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary">Kuesioner yang wajib diisi pegawai sasaran selama periode aktif.</p>

      <div class="flex flex-wrap items-end gap-3 px-5 pb-4 pt-4" data-testid="form-digital-filter">
        <UiSearchInput v-model="cari" placeholder="Cari judul form" aria-label="Cari judul form" label="Cari judul form" class="min-w-[12.5rem] flex-1" />
        <UiSelect
          v-model="statusFilter"
          :options="FILTER"
          clearable
          label="Status"
          placeholder="Aktif & Tidak Aktif"
          aria-label="Filter status"
          class="w-full sm:w-56"
        />
      </div>

      <div v-if="loading" class="table-fill" data-testid="form-digital-loading">
        <UiTableSkeleton :rows="6" :cols="8" label="Memuat daftar form digital" />
      </div>
      <div v-else-if="error" class="table-fill" data-testid="form-digital-error">
        <UiStateMessage type="error" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="form-digital-retry" @click="load">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <!-- CR-267: kosong hanya sesudah respons berhasil. -->
      <div v-else-if="dimuat && items.length === 0" class="table-fill" data-testid="form-digital-empty">
        <UiStateMessage :type="filterAktif ? 'no-result' : 'no-data'" description="Belum ada form digital yang cocok.">
          <template v-if="!filterAktif" #actions>
            <UiButton variant="primary" data-testid="form-digital-empty-add" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah form</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else class="table-fill overflow-x-auto">
        <table class="min-w-full text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr class="bg-[rgb(29_29_31/0.05)]">
              <th :class="TH">Judul</th>
              <th :class="TH">Periode</th>
              <th :class="TH">Urutan</th>
              <th :class="TH">Target</th>
              <th :class="TH">Sudah</th>
              <th :class="TH">Belum</th>
              <th :class="TH">Status</th>
              <th :class="[TH, 'text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="row in items" :key="row.id" class="hover:bg-slate-50" :data-testid="`form-digital-row-${row.id}`">
              <td class="px-6 py-3 font-normal text-v5-text">
                {{ row.judul_form }}
                <span v-if="row.terkunci" class="ml-1 text-[0.75rem] font-normal text-v5-text-muted">(terkunci)</span>
              </td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ periode(row) }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ row.order }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ angka(row.jumlah_target) }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ angka(row.sudah_mengisi) }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ angka(row.belum_mengisi) }}</td>
              <td class="px-6 py-3">
                <UiBadge :tone="NADA[row.status] ?? 'neutral'" dot :data-status="row.status">{{ LABEL[row.status] }}</UiBadge>
              </td>
              <td class="px-6 py-3 text-right">
                <div class="flex justify-end">
                  <RowActionsMenu
                    :actions="rowActions(row)"
                    :label="`Aksi untuk ${row.judul_form}`"
                    :testid="`form-digital-actions-${row.id}`"
                    @select="onRowAction(row, $event)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="!error && (total > 0 || (loading && dimuat))"
        class="flex flex-wrap items-center justify-between gap-2 border-t border-v5-border-subtle px-6 py-3 text-[0.8125rem] leading-5 text-v5-text-muted"
        data-testid="form-digital-pagination"
      >
        <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <UiButton variant="secondary" :disabled="page <= 1 || loading" @click="goTo(page - 1)">Sebelumnya</UiButton>
          <UiButton variant="secondary" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">Berikutnya</UiButton>
        </div>
      </div>
    </UiCard>

    <FormDigitalEditorDialog v-model:open="editorOpen" :id-form="editingId" @saved="onSaved" />
    <FormDigitalTargetDialog :row="targetRow" @close="targetRow = null" />

    <ConfirmDialog
      v-model:open="confirm.open"
      title="Hapus form ini?"
      description="Form tidak lagi tampil ke pegawai. Jawaban yang sudah masuk tetap disimpan."
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      @confirm="onConfirmDelete"
    />
  </section>
</template>
