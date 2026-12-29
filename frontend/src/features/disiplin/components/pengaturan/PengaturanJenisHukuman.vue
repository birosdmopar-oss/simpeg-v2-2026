<script setup lang="ts">
/**
 * Pengaturan › Jenis hukuman (PRD §7.10; prototipe v31 tab "Jenis hukuman"; A). `GET pengaturan/jenis-hukuman` dengan saringan
 * untuk/status + cari. Aksi baris ⋮ (`disiplin-hukuman-actions-<id>`, AGENTS.md §1 urutan Edit → Aktifkan/Nonaktifkan; tidak ada
 * Hapus di kontrak). Edit/Tambah lewat `JenisHukumanDialog`; ubah status lewat ConfirmDialog. Jenis yang terkunci (dipakai
 * kasus) diberi keterangan "Sudah dipakai kasus".
 */
import { Plus } from 'lucide-vue-next'
import { onMounted, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiSelect, UiTableSkeleton, UiTableToolbar, useToast } from '@/shared/ui'

import { ALASAN_KOLOM_TERKUNCI, CATATAN_JENIS_HUKUMAN, LABEL_KELOMPOK_HUKUMAN, LABEL_TINGKAT_HUKUMAN, LABEL_UNTUK_HUKUMAN, LABEL_UPAYA_HUKUMAN } from '../../constants'
import { disiplinService, pesanGalat } from '../../services/disiplin.service'
import type { Halaman, JenisHukumanAdmin } from '../../types'
import JenisHukumanDialog from './JenisHukumanDialog.vue'

const PER_HALAMAN = 50
const TH = 'px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
const OPSI_UNTUK = [{ value: '', label: 'Semua' }, ...Object.entries(LABEL_UNTUK_HUKUMAN).map(([value, label]) => ({ value, label }))]
const OPSI_STATUS = [
  { value: '', label: 'Semua status' },
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
]

const toast = useToast()
const untuk = ref('')
const status = ref('')
const q = ref('')
const halaman = ref(1)
const data = ref<Halaman<JenisHukumanAdmin> | null>(null)
const memuat = ref(true)
const galat = ref('')
let urutan = 0

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [data, memuat])

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.jenisHukuman({ untuk: untuk.value, status: status.value, q: q.value, page: halaman.value, per_page: PER_HALAMAN })
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Jenis hukuman gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

let jeda: ReturnType<typeof setTimeout> | undefined
watch(q, () => {
  clearTimeout(jeda)
  jeda = setTimeout(() => {
    halaman.value = 1
    void muat()
  }, 300)
})
watch([untuk, status], () => {
  halaman.value = 1
  void muat()
})

function aksi(j: JenisHukumanAdmin): RowAction[] {
  return [
    { key: 'edit', label: 'Edit' },
    { key: 'aktifkan', label: 'Aktifkan', hidden: j.status === 1 },
    { key: 'nonaktifkan', label: 'Nonaktifkan', hidden: j.status !== 1 },
  ]
}

const dialog = ref(false)
const dipilih = ref<JenisHukumanAdmin | null>(null)
const ubahStatus = ref<{ jenis: JenisHukumanAdmin; status: 1 | 2 } | null>(null)
const memproses = ref(false)

function tambah(): void {
  dipilih.value = null
  dialog.value = true
}

function pilihAksi(j: JenisHukumanAdmin, key: string): void {
  if (key === 'edit') {
    dipilih.value = j
    dialog.value = true
  } else if (key === 'aktifkan' || key === 'nonaktifkan') {
    ubahStatus.value = { jenis: j, status: key === 'aktifkan' ? 1 : 2 }
  }
}

async function jalankanStatus(): Promise<void> {
  const u = ubahStatus.value
  if (!u) return
  memproses.value = true
  try {
    await disiplinService.statusJenisHukuman(u.jenis.id, u.status)
    toast.success(`Jenis hukuman ${u.status === 1 ? 'diaktifkan' : 'dinonaktifkan'}.`)
  } catch (err) {
    toast.error(pesanGalat(err, 'Status jenis hukuman gagal diubah.'))
  } finally {
    memproses.value = false
    ubahStatus.value = null
    void muat()
  }
}

function tersimpan(): void {
  toast.success(dipilih.value ? 'Jenis hukuman disimpan.' : 'Jenis hukuman ditambahkan.')
  void muat()
}

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

const ya = (b: boolean): string => (b ? 'Ya' : '—')

onMounted(muat)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col gap-4" data-testid="disiplin-pengaturan-hukuman">
    <UiNotice tone="info">{{ CATATAN_JENIS_HUKUMAN }}</UiNotice>
    <UiNotice v-if="galat" tone="danger">{{ galat }}</UiNotice>
    <UiCard flush fill>
      <UiTableToolbar label="Alat daftar jenis hukuman">
        <template #left>
          <div class="w-64"><UiSearchInput v-model="q" label="Cari jenis hukuman" placeholder="Cari nama atau dasar" data-testid="disiplin-hukuman-cari" /></div>
          <div class="w-40"><UiSelect v-model="untuk" :options="OPSI_UNTUK" aria-label="Saring untuk" size="sm" data-testid="disiplin-hukuman-untuk-saring" /></div>
          <div class="w-44"><UiSelect v-model="status" :options="OPSI_STATUS" aria-label="Saring status" size="sm" data-testid="disiplin-hukuman-status-saring" /></div>
        </template>
        <template #right>
          <UiButton data-testid="disiplin-hukuman-tambah" @click="tambah"><Plus class="size-4" aria-hidden="true" /> Tambah jenis hukuman</UiButton>
        </template>
      </UiTableToolbar>
      <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="disiplin-hukuman-tabel" @scroll.passive="updateActionsShadow">
        <table class="min-w-full text-sm">
          <thead class="bg-slate-50">
            <tr>
              <th scope="col" :class="TH">Untuk</th>
              <th scope="col" :class="TH">Tingkat</th>
              <th scope="col" :class="TH">Jenis hukuman</th>
              <th scope="col" :class="[TH, 'text-right']">Masa (bulan)</th>
              <th scope="col" :class="[TH, 'text-right']">Potongan tunkin</th>
              <th scope="col" :class="TH">Upaya administratif</th>
              <th scope="col" :class="TH">Blokir KGB dan kenaikan pangkat</th>
              <th scope="col" :class="TH">Blokir promosi/mutasi</th>
              <th scope="col" :class="TH">Dampak keuangan</th>
              <th scope="col" :class="TH">Status</th>
              <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="memuat">
              <td colspan="11" class="p-0"><UiTableSkeleton :rows="6" :cols="11" label="Memuat jenis hukuman" /></td>
            </tr>
            <tr v-else-if="(data?.items.length ?? 0) === 0">
              <td colspan="11" class="p-0"><div class="isi-kosong px-4 py-8 text-center text-slate-500">Belum ada jenis hukuman yang cocok.</div></td>
            </tr>
            <template v-else>
              <tr v-for="j in data?.items ?? []" :key="j.id" class="group" :class="{ 'text-slate-500': j.status !== 1 }" :data-testid="`disiplin-hukuman-baris-${j.id}`">
                <td class="whitespace-nowrap px-3 py-3">{{ LABEL_UNTUK_HUKUMAN[j.untuk] ?? j.untuk }}</td>
                <td class="whitespace-nowrap px-3 py-3">
                  {{ LABEL_TINGKAT_HUKUMAN[j.tingkat] ?? j.tingkat }}
                  <p v-if="j.kelompok" class="text-xs text-slate-500">{{ LABEL_KELOMPOK_HUKUMAN[j.kelompok] ?? j.kelompok }}</p>
                </td>
                <td class="min-w-72 px-3 py-3">
                  <p class="font-medium text-slate-900">{{ j.nama }}</p>
                  <p class="text-xs text-slate-500">{{ j.dasar }}</p>
                  <p v-if="j.terkunci" class="text-xs text-amber-700" :data-testid="`disiplin-hukuman-terkunci-${j.id}`">{{ ALASAN_KOLOM_TERKUNCI }}</p>
                </td>
                <td class="px-3 py-3 text-right tabular-nums">{{ j.masa_bulan || '—' }}</td>
                <td class="px-3 py-3 text-right tabular-nums">{{ j.persen_tunkin ? `${j.persen_tunkin}%` : '—' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ LABEL_UPAYA_HUKUMAN[j.upaya] ?? j.upaya }}</td>
                <td class="px-3 py-3">{{ ya(j.blokir_kgb_pangkat) }}</td>
                <td class="px-3 py-3">{{ ya(j.blokir_promosi) }}</td>
                <td class="px-3 py-3">{{ ya(j.berdampak_keuangan) }}</td>
                <td class="px-3 py-3">
                  <UiBadge :tone="j.status === 1 ? 'success' : 'neutral'" size="sm">{{ j.status === 1 ? 'Aktif' : 'Tidak Aktif' }}</UiBadge>
                </td>
                <td class="sticky right-0 z-10 bg-white px-3 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                  <RowActionsMenu :actions="aksi(j)" :label="`Aksi untuk ${j.nama}`" :testid="`disiplin-hukuman-actions-${j.id}`" @select="pilihAksi(j, $event)" />
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <div v-if="data && data.total > PER_HALAMAN" class="px-5 py-3">
        <UiPagination :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />
      </div>
    </UiCard>

    <JenisHukumanDialog v-model:open="dialog" :jenis="dipilih" @tersimpan="tersimpan" />

    <ConfirmDialog
      :open="ubahStatus !== null"
      :title="ubahStatus ? `${ubahStatus.status === 1 ? 'Aktifkan' : 'Nonaktifkan'} ${ubahStatus.jenis.nama}?` : ''"
      :description="ubahStatus?.status === 2 ? 'Jenis yang nonaktif tidak lagi tersedia di pilihan Tahap 5; keputusan lama tetap memakai snapshot.' : 'Jenis ini kembali tersedia di pilihan Tahap 5.'"
      :loading="memproses"
      keep-open
      @update:open="(v) => { if (!v && !memproses) ubahStatus = null }"
      @confirm="jalankanStatus"
    />
  </div>
</template>
