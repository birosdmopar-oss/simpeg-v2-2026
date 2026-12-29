<script setup lang="ts">
/**
 * Pengaturan › Matriks kewenangan (PRD §7.10; prototipe v31 tab "Matriks kewenangan"; A). `GET pengaturan/matriks`; aksi baris
 * ⋮ (`disiplin-matriks-actions-<id>`, AGENTS.md §1: Edit → Aktifkan/Nonaktifkan → Hapus). Hapus nonaktif bila baris dipakai
 * analisis kasus (`bisa_hapus`, alasan dari server). Tambah/Edit lewat dialog; simpan/hapus lewat ConfirmDialog.
 */
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, reactive, ref } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiButton, UiCard, UiFormDialog, UiNotice, UiRadioGroup, UiSelect, UiTableSkeleton, UiTableToolbar, UiTextField, useToast } from '@/shared/ui'

import { ACUAN_MATRIKS, CATATAN_MATRIKS, LABEL_LEVEL_PENETAP, LABEL_PENETAPAN } from '../../constants'
import { disiplinService, galatKolom, kodeGalat, pesanGalat } from '../../services/disiplin.service'
import type { IsianMatriks, LevelPenetap, MatriksKewenangan } from '../../types'

const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
const OPSI_LEVEL = Object.entries(LABEL_LEVEL_PENETAP).map(([value, label]) => ({ value, label }))
const OPSI_PENETAPAN = Object.entries(LABEL_PENETAPAN).map(([value, label]) => ({ value, label }))

const toast = useToast()
const daftar = ref<MatriksKewenangan[]>([])
const memuat = ref(true)
const galat = ref('')

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [daftar, memuat])

async function muat(): Promise<void> {
  memuat.value = true
  galat.value = ''
  try {
    daftar.value = await disiplinService.matriks()
  } catch (err) {
    galat.value = pesanGalat(err, 'Matriks kewenangan gagal dimuat.')
  } finally {
    memuat.value = false
  }
}

function aksi(m: MatriksKewenangan): RowAction[] {
  return [
    { key: 'edit', label: 'Edit' },
    { key: 'aktifkan', label: 'Aktifkan', hidden: m.status === 1 },
    { key: 'nonaktifkan', label: 'Nonaktifkan', hidden: m.status !== 1 },
    { key: 'hapus', label: 'Hapus', danger: true, disabled: !m.bisa_hapus, keterangan: m.bisa_hapus ? undefined : (m.alasan_tidak_bisa_hapus ?? undefined) },
  ]
}

// --- tambah / edit
const dialog = ref(false)
const dipilih = ref<MatriksKewenangan | null>(null)
const draf = reactive({ penetap: '', level: 'jptp' as LevelPenetap, pemutus: '', penetapan: 'contoh' as 'contoh' | 'ditetapkan', order: '1' })
const galatForm = ref<Record<string, string>>({})
const konfirmasiSimpan = ref(false)
const menyimpan = ref(false)

function buka(m: MatriksKewenangan | null): void {
  dipilih.value = m
  galatForm.value = {}
  Object.assign(draf, m ? { penetap: m.penetap, level: m.level, pemutus: m.pemutus, penetapan: m.penetapan, order: String(m.order) } : { penetap: '', level: 'jptp', pemutus: '', penetapan: 'contoh', order: String(daftar.value.length + 1) })
  dialog.value = true
}

function mintaSimpan(): void {
  const g: Record<string, string> = {}
  if (!draf.penetap.trim()) g.penetap = 'Pejabat yang menetapkan wajib diisi.'
  if (!draf.pemutus.trim()) g.pemutus = 'Pejabat yang memutus keberatan wajib diisi.'
  if (!/^\d+$/.test(draf.order.trim()) || Number(draf.order) < 1) g.order = 'Urutan minimal 1.'
  galatForm.value = g
  if (!Object.keys(g).length) konfirmasiSimpan.value = true
}

function body(status: number): IsianMatriks {
  return { penetap: draf.penetap.trim(), level: draf.level, pemutus: draf.pemutus.trim(), penetapan: draf.penetapan, order: Number(draf.order), status }
}

async function simpan(): Promise<void> {
  menyimpan.value = true
  try {
    await disiplinService.simpanMatriks(dipilih.value?.id ?? null, body(dipilih.value?.status ?? 1))
    toast.success(dipilih.value ? 'Baris matriks disimpan.' : 'Baris matriks ditambahkan.')
    dialog.value = false
    void muat()
  } catch (err) {
    galatForm.value = galatKolom(err)
    if (kodeGalat(err) === 'matriks_duplikat') galatForm.value = { ...galatForm.value, penetap: galatForm.value.penetap ?? pesanGalat(err, 'Pejabat penetap sudah ada.') }
    if (!Object.keys(galatForm.value).length) toast.error(pesanGalat(err, 'Baris matriks gagal disimpan.'))
  } finally {
    menyimpan.value = false
    konfirmasiSimpan.value = false
  }
}

// --- status / hapus
const konfirmasi = ref<{ jenis: 'aktifkan' | 'nonaktifkan' | 'hapus'; baris: MatriksKewenangan } | null>(null)
const memproses = ref(false)

function pilihAksi(m: MatriksKewenangan, key: string): void {
  if (key === 'edit') buka(m)
  else if (key === 'aktifkan' || key === 'nonaktifkan' || key === 'hapus') konfirmasi.value = { jenis: key, baris: m }
}

const teks = computed(() => {
  const k = konfirmasi.value
  if (!k) return { judul: '', isi: '' }
  if (k.jenis === 'hapus') return { judul: `Hapus baris ${k.baris.penetap}?`, isi: 'Baris matriks dihapus. Perubahan tercatat di Jejak Audit.' }
  return {
    judul: `${k.jenis === 'aktifkan' ? 'Aktifkan' : 'Nonaktifkan'} ${k.baris.penetap}?`,
    isi: k.jenis === 'aktifkan' ? 'Baris aktif yang sudah ditetapkan Biro Hukum tersedia di pilihan Tahap 4.' : 'Baris nonaktif tidak lagi tersedia di pilihan Tahap 4.',
  }
})

async function jalankan(): Promise<void> {
  const k = konfirmasi.value
  if (!k) return
  memproses.value = true
  try {
    if (k.jenis === 'hapus') await disiplinService.hapusMatriks(k.baris.id)
    else {
      const m = k.baris
      await disiplinService.simpanMatriks(m.id, { penetap: m.penetap, level: m.level, pemutus: m.pemutus, penetapan: m.penetapan, order: m.order, status: k.jenis === 'aktifkan' ? 1 : 2 })
    }
    toast.success(k.jenis === 'hapus' ? 'Baris matriks dihapus.' : `Baris matriks ${k.jenis === 'aktifkan' ? 'diaktifkan' : 'dinonaktifkan'}.`)
  } catch (err) {
    toast.error(pesanGalat(err, 'Perubahan matriks gagal disimpan.'))
  } finally {
    memproses.value = false
    konfirmasi.value = null
    void muat()
  }
}

onMounted(muat)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col gap-4" data-testid="disiplin-pengaturan-matriks">
    <UiNotice tone="warning">{{ CATATAN_MATRIKS }}</UiNotice>
    <UiNotice v-if="galat" tone="danger">{{ galat }}</UiNotice>
    <UiCard flush fill>
      <UiTableToolbar label="Alat matriks kewenangan">
        <template #left>
          <p class="text-xs text-slate-500">{{ ACUAN_MATRIKS }}</p>
        </template>
        <template #right>
          <UiButton class="whitespace-nowrap" data-testid="disiplin-matriks-tambah" @click="buka(null)"><Plus class="size-4" aria-hidden="true" /> Tambah baris</UiButton>
        </template>
      </UiTableToolbar>
      <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="disiplin-matriks-tabel" @scroll.passive="updateActionsShadow">
        <table class="min-w-full text-sm">
          <thead class="bg-slate-50">
            <tr>
              <th scope="col" :class="TH">Pejabat yang menetapkan keputusan</th>
              <th scope="col" :class="TH">Level</th>
              <th scope="col" :class="TH">Pejabat yang memutus keberatan</th>
              <th scope="col" :class="TH">Penetapan</th>
              <th scope="col" :class="TH">Status</th>
              <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="memuat">
              <td colspan="6" class="p-0"><UiTableSkeleton :rows="4" :cols="6" label="Memuat matriks kewenangan" /></td>
            </tr>
            <tr v-else-if="daftar.length === 0">
              <td colspan="6" class="p-0"><div class="isi-kosong px-4 py-8 text-center text-slate-500">Belum ada baris matriks.</div></td>
            </tr>
            <template v-else>
              <tr v-for="m in daftar" :key="m.id" class="group" :data-testid="`disiplin-matriks-baris-${m.id}`">
                <td class="min-w-56 px-4 py-3 font-medium text-slate-900">{{ m.penetap }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ m.level_label }}</td>
                <td class="min-w-64 px-4 py-3 text-slate-700">{{ m.pemutus }}</td>
                <td class="px-4 py-3"><UiBadge :tone="m.penetapan === 'ditetapkan' ? 'success' : 'warning'" size="sm">{{ m.penetapan_label }}</UiBadge></td>
                <td class="px-4 py-3"><UiBadge :tone="m.status === 1 ? 'success' : 'neutral'" size="sm">{{ m.status === 1 ? 'Aktif' : 'Tidak Aktif' }}</UiBadge></td>
                <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                  <RowActionsMenu :actions="aksi(m)" :label="`Aksi untuk ${m.penetap}`" :testid="`disiplin-matriks-actions-${m.id}`" @select="pilihAksi(m, $event)" />
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </UiCard>

    <UiFormDialog v-model:open="dialog" :title="dipilih ? 'Ubah baris matriks' : 'Tambah baris matriks'" testid="disiplin-matriks-dialog">
      <div class="flex flex-col gap-4">
        <UiTextField v-model="draf.penetap" label="Pejabat yang menetapkan keputusan" required :help-text="galatForm.penetap" :state="galatForm.penetap ? 'error' : 'default'" data-testid="disiplin-matriks-penetap" />
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
          <UiSelect v-model="draf.level" :options="OPSI_LEVEL" label="Level jabatan penetap" :help-text="galatForm.level" :state="galatForm.level ? 'error' : 'default'" data-testid="disiplin-matriks-level" />
          <UiTextField v-model="draf.order" inputmode="numeric" label="Urutan" :help-text="galatForm.order" :state="galatForm.order ? 'error' : 'default'" data-testid="disiplin-matriks-order" />
        </div>
        <UiTextField v-model="draf.pemutus" label="Pejabat yang memutus keberatan" required :help-text="galatForm.pemutus" :state="galatForm.pemutus ? 'error' : 'default'" data-testid="disiplin-matriks-pemutus" />
        <UiRadioGroup v-model="draf.penetapan" :options="OPSI_PENETAPAN" label="Penetapan" :help-text="galatForm.penetapan || 'Hanya baris “Ditetapkan Biro Hukum” yang dapat dipilih di Tahap 4.'" data-testid="disiplin-matriks-penetapan" />
      </div>
      <template #footer>
        <UiButton variant="secondary" @click="dialog = false">Batal</UiButton>
        <UiButton :loading="menyimpan" data-testid="disiplin-matriks-simpan" @click="mintaSimpan">{{ dipilih ? 'Simpan perubahan' : 'Tambah baris' }}</UiButton>
      </template>
    </UiFormDialog>

    <ConfirmDialog
      v-model:open="konfirmasiSimpan"
      :title="dipilih ? 'Simpan perubahan matriks?' : 'Tambah baris matriks?'"
      description="Perubahan matriks memengaruhi kepada siapa keberatan diteruskan dan tercatat di Jejak Audit."
      :loading="menyimpan"
      keep-open
      @confirm="simpan"
    />
    <ConfirmDialog
      :open="konfirmasi !== null"
      :title="teks.judul"
      :description="teks.isi"
      :confirm-label="konfirmasi?.jenis === 'hapus' ? 'Ya, hapus' : 'Ya, lanjutkan'"
      :danger="konfirmasi?.jenis === 'hapus'"
      :loading="memproses"
      keep-open
      @update:open="(v) => { if (!v && !memproses) konfirmasi = null }"
      @confirm="jalankan"
    />
  </div>
</template>
