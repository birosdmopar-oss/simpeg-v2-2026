<script setup lang="ts">
/**
 * Master sederhana konten (role 1; PRD Fase 7 v2.0 Q7-07/11): kategori berita dan jenis DIBO — nama + urutan + status.
 * Aksi baris lewat menu ⋮ (AGENTS.md bagian 1): Edit → Aktifkan/Nonaktifkan → Naikkan/Turunkan urutan → Pulihkan →
 * Hapus (ConfirmDialog). Kolom Status hanya badge. Endpoint masih draf.
 *
 * CR-341 (V5 Fase 7, B-08 Kategori Berita `3021:189096` + Tambah `3021:190575`, Jenis Kamus `3022:193473` + Tambah
 * `3022:196554`): kartu kaca (judul + Tambah di kepala kartu), tabel ber-header abu, keadaan memuat/kosong/galat pola
 * Kelola Popup (B-08 tanpa frame keadaan), kolom Aksi menempel di kanan (CR-401), dialog Tambah/Ubah memakai `UiFormDialog`. Daftar tanpa paginasi (seperti main).
 */
import { ArrowDown, ArrowUp, Pencil, Plus, Power, PowerOff, RotateCcw, RotateCw, Save, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, ref, useId } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import FormField from '@/shared/components/FormField.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { FORM_INLINE_ALERT_CLASS } from '@/shared/components/formLayout'
import { UiButton, UiCard, UiFormDialog, UiStateMessage, UiTableSkeleton, tipeStateGalat, useToast } from '@/shared/ui'

import { masterKontenService } from '../services/kelolaTeks.service'
import type { JenisMasterKonten, MasterKontenRow } from '../types'

const props = defineProps<{ jenis: JenisMasterKonten }>()

const judul = computed(() => (props.jenis === 'dibo-jenis' ? 'Jenis Kamus Kepegawaian' : 'Kategori Berita'))
const svc = computed(() => masterKontenService(props.jenis))
const LABEL = { '1': 'Aktif', '2': 'Tidak Aktif', '10': 'Dihapus' } as const
const KELAS = { '1': 'bg-green-100 text-green-800', '2': 'bg-slate-200 text-slate-600', '10': 'bg-red-100 text-red-700' } as const

const items = ref<MasterKontenRow[]>([])
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
/** Galat daftar karena tidak ada koneksi → State Message "offline". */
const offline = ref(false)
const formId = `konten-master-${useId()}`
const toast = useToast()
const busy = ref(false)

const formOpen = ref(false)
const editing = ref<MasterKontenRow | null>(null)
const nama = ref('')
const allowAp = ref(false)
const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const confirm = ref<{ open: boolean; row: MasterKontenRow | null; loading: boolean }>({ open: false, row: null, loading: false })

const pesan = (e: unknown, c: string): string => (isApiError(e) ? e.message : c)
const namaError = computed(() => (submitted.value && nama.value.trim() === '' ? 'Nama wajib diisi.' : undefined))

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    items.value = await svc.value.list()
    dimuat.value = true
  } catch (e) {
    dimuat.value = false
    error.value = pesan(e, `Gagal memuat ${judul.value.toLowerCase()}.`)
    offline.value = tipeStateGalat(e) === 'offline'
  } finally {
    loading.value = false
  }
}

function bukaForm(row: MasterKontenRow | null): void {
  editing.value = row
  nama.value = row?.nama ?? ''
  allowAp.value = row?.allow_ap ?? false
  submitted.value = false
  formError.value = ''
  formOpen.value = true
}

async function onSubmit(): Promise<void> {
  submitted.value = true
  if (nama.value.trim() === '' || submitting.value) return
  submitting.value = true
  formError.value = ''
  try {
    await svc.value.simpan(editing.value?.id ?? null, nama.value.trim(), allowAp.value)
    toast.success(editing.value ? `${judul.value} diperbarui.` : `${judul.value} ditambahkan.`)
    formOpen.value = false
    await load()
  } catch (e) {
    formError.value = pesan(e, 'Terjadi kesalahan. Silakan coba lagi.')
  } finally {
    submitting.value = false
  }
}

async function jalankan(aksi: () => Promise<void>, sukses: string, gagal: string): Promise<void> {
  busy.value = true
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

function rowActions(row: MasterKontenRow, i: number): RowAction[] {
  const dihapus = row.status === '10'
  return [
    { key: 'edit', label: 'Edit', icon: Pencil, hidden: dihapus },
    { key: 'deactivate', label: 'Nonaktifkan', icon: PowerOff, hidden: row.status !== '1', disabled: busy.value },
    { key: 'activate', label: 'Aktifkan', icon: Power, hidden: row.status !== '2', disabled: busy.value },
    { key: 'up', label: 'Naikkan urutan', icon: ArrowUp, hidden: dihapus, disabled: busy.value || i === 0 },
    { key: 'down', label: 'Turunkan urutan', icon: ArrowDown, hidden: dihapus, disabled: busy.value || i === items.value.length - 1 },
    { key: 'restore', label: 'Pulihkan', icon: RotateCcw, hidden: !dihapus, disabled: busy.value },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, hidden: dihapus },
  ]
}

function onRowAction(row: MasterKontenRow, key: string): void {
  const j = judul.value
  if (key === 'edit') bukaForm(row)
  else if (key === 'deactivate') void jalankan(() => svc.value.setStatus(row.id, '2'), `${j} dinonaktifkan.`, 'Gagal mengubah status.')
  else if (key === 'activate') void jalankan(() => svc.value.setStatus(row.id, '1'), `${j} diaktifkan.`, 'Gagal mengubah status.')
  else if (key === 'restore') void jalankan(() => svc.value.setStatus(row.id, '1'), `${j} dipulihkan.`, 'Gagal memulihkan.')
  else if (key === 'up') void jalankan(() => svc.value.geser(row.id, 'naik'), 'Urutan dinaikkan.', 'Gagal mengubah urutan.')
  else if (key === 'down') void jalankan(() => svc.value.geser(row.id, 'turun'), 'Urutan diturunkan.', 'Gagal mengubah urutan.')
  else if (key === 'delete') confirm.value = { open: true, row, loading: false }
}

async function onConfirmDelete(): Promise<void> {
  const row = confirm.value.row
  if (!row) return
  confirm.value.loading = true
  try {
    await svc.value.remove(row.id)
    toast.success(`${judul.value} dihapus; bisa dipulihkan.`)
    confirm.value.open = false
    await load()
  } catch (e) {
    toast.error(pesan(e, 'Gagal menghapus.'))
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
}

onMounted(() => void load())

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold leading-5 text-v5-text-muted first:rounded-l-v5-md last:rounded-r-v5-md'
const TD = 'px-4 py-4'
</script>

<template>
  <section class="page-fill flex flex-col" :data-testid="`konten-${jenis}-kelola`">
    <UiCard glass fill flush>
      <template #header>
        <h1 class="text-[1.125rem] font-semibold leading-7 tracking-[-0.2px] text-v5-text">{{ judul }}</h1>
      </template>
      <template #actions>
        <UiButton :data-testid="`konten-${jenis}-add`" @click="bukaForm(null)"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah</UiButton>
      </template>

      <div v-if="loading" class="table-fill border-t border-v5-border-subtle px-5 pt-4" :data-testid="`konten-${jenis}-loading`">
        <UiTableSkeleton :rows="6" :cols="4" :label="`Memuat ${judul.toLowerCase()}`" />
      </div>
      <div v-else-if="error" class="table-fill border-t border-v5-border-subtle px-5 pt-4" :data-testid="`konten-${jenis}-error`">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" :data-testid="`konten-${jenis}-retry`" @click="load"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="dimuat && items.length === 0" class="table-fill border-t border-v5-border-subtle px-5 py-4" :data-testid="`konten-${jenis}-empty`">
        <div class="rounded-v5-lg bg-white/70">
          <UiStateMessage type="no-data" description="Belum ada data.">
            <template #actions>
              <UiButton :data-testid="`konten-${jenis}-empty-add`" @click="bukaForm(null)"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah</UiButton>
            </template>
          </UiStateMessage>
        </div>
      </div>
      <div v-else class="table-fill mx-5 mb-4 mt-4 overflow-x-auto" :data-testid="`konten-${jenis}-table-scroll`">
        <table class="min-w-full text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr>
              <th :class="TH">Nama</th>
              <th :class="TH">Urutan</th>
              <th :class="TH">Status</th>
              <th :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="(row, i) in items" :key="row.id" class="hover:bg-white/60" :data-testid="`konten-${jenis}-row-${row.id}`">
              <td :class="[TD, 'text-v5-text']">{{ row.nama }}</td>
              <td :class="[TD, 'text-v5-text-secondary']">{{ row.urutan }}</td>
              <td :class="TD">
                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="KELAS[row.status]" :data-status="row.status">
                  {{ LABEL[row.status] }}
                </span>
              </td>
              <td :class="[TD, 'sticky right-0 text-right']">
                <RowActionsMenu
                  :actions="rowActions(row, i)"
                  :label="`Aksi untuk ${row.nama}`"
                  :testid="`konten-${jenis}-actions-${row.id}`"
                  @select="onRowAction(row, $event)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </UiCard>

    <UiFormDialog
      v-model:open="formOpen"
      size="sm"
      :title="`${editing ? 'Ubah' : 'Tambah'} ${judul}`"
      description="Nama harus unik."
      :tahan="submitting"
      :testid="`konten-${jenis}-form-dialog`"
    >
      <form :id="formId" class="flex flex-col gap-4" novalidate :data-testid="`konten-${jenis}-form`" @submit.prevent="onSubmit">
        <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ formError }}</p>
        <FormField v-model="nama" name="nama" label="Nama" required :error="namaError" />
        <FormField
          v-if="jenis === 'berita-kategori'"
          :model-value="allowAp ? '1' : '0'"
          name="allow_ap"
          label="Boleh dipakai penulis berita (Admin Satker)"
          type="checkbox"
          @update:model-value="allowAp = $event === '1'"
        />
      </form>
      <template #footer="{ tutup }">
        <UiButton variant="secondary" :data-testid="`konten-${jenis}-form-batal`" @click="tutup">Batal</UiButton>
        <UiButton type="submit" :form="formId" :disabled="submitting" :data-testid="`konten-${jenis}-form-simpan`"><Save class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Menyimpan...' : 'Simpan' }}</UiButton>
      </template>
    </UiFormDialog>

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="`Hapus ${judul.toLowerCase()} ini?`"
      description="Statusnya menjadi Dihapus dan tidak bisa dipilih lagi, dan bisa dipulihkan."
      danger
      confirm-label="Hapus"
      :loading="confirm.loading"
      @confirm="onConfirmDelete"
    />
  </section>
</template>
