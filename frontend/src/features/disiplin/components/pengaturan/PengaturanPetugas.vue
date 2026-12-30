<script setup lang="ts">
/**
 * Pengaturan › Petugas dan peran (PRD §7.10, K-40; prototipe v31 tab "Petugas dan peran"; A). Tabel `GET pengaturan/petugas`
 * dengan saringan peran/status + cari; aksi baris lewat menu ⋮ (`disiplin-petugas-actions-<id>`, AGENTS.md §1):
 * Aktifkan/Nonaktifkan → Hapus (danger; nonaktif dengan alasan bila petugas pernah menangani kasus). Tambah petugas lewat
 * dialog dengan pencarian kandidat pola Registrasi (AC-D10.4, bukan input NIP polos). Ubah status, hapus, dan tambah memakai
 * ConfirmDialog ([P `CONF_ACT`] ptgadd/ptgtgl).
 */
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiBadge, UiButton, UiCard, UiFormDialog, UiNotice, UiPagination, UiRadioGroup, UiSearchInput, UiSelect, UiTableSkeleton, UiTableToolbar, useToast } from '@/shared/ui'

import { CATATAN_PETUGAS, PERAN_PETUGAS_LABEL } from '../../constants'
import { disiplinService, galatKolom, kodeGalat, pesanGalat } from '../../services/disiplin.service'
import type { Halaman, KandidatPetugas, PeranPetugas, Petugas } from '../../types'
import PilihKandidatPetugas from './PilihKandidatPetugas.vue'

const PER_HALAMAN = 20
const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
const OPSI_PERAN = [
  { value: '', label: 'Semua peran' },
  { value: 'pic', label: PERAN_PETUGAS_LABEL.pic },
  { value: 'keuangan', label: PERAN_PETUGAS_LABEL.keuangan },
]
const OPSI_STATUS = [
  { value: '', label: 'Semua status' },
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
]

const toast = useToast()
const peran = ref('')
const status = ref('')
const q = ref('')
const halaman = ref(1)
const data = ref<Halaman<Petugas> | null>(null)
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
    const hasil = await disiplinService.petugas({ peran: peran.value, status: status.value, q: q.value, page: halaman.value, per_page: PER_HALAMAN })
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Daftar petugas gagal dimuat.')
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
watch([peran, status], () => {
  halaman.value = 1
  void muat()
})

/** Nama tampil petugas (CR-407: kolom `nama` dari server); akun tanpa data pegawai → `label` (nama akun). */
function namaPetugas(p: Petugas): string {
  return p.nama ?? p.label
}

function aksi(p: Petugas): RowAction[] {
  return [
    { key: 'aktifkan', label: 'Aktifkan', hidden: p.status === 1 },
    { key: 'nonaktifkan', label: 'Nonaktifkan', hidden: p.status !== 1 },
    { key: 'hapus', label: 'Hapus', danger: true, disabled: !p.bisa_hapus, keterangan: p.bisa_hapus ? undefined : (p.alasan_tidak_bisa_hapus ?? undefined) },
  ]
}

// --- ubah status / hapus
const konfirmasi = ref<{ jenis: 'aktifkan' | 'nonaktifkan' | 'hapus'; petugas: Petugas } | null>(null)
const memproses = ref(false)

function pilihAksi(p: Petugas, key: string): void {
  if (key === 'aktifkan' || key === 'nonaktifkan' || key === 'hapus') konfirmasi.value = { jenis: key, petugas: p }
}

const teksKonfirmasi = computed(() => {
  const k = konfirmasi.value
  if (!k) return { judul: '', isi: '' }
  const nama = namaPetugas(k.petugas)
  if (k.jenis === 'hapus') return { judul: `Hapus penugasan ${nama}?`, isi: 'Penugasan dihapus dari daftar. Petugas tidak lagi melihat menu penanganan.' }
  if (k.jenis === 'aktifkan') return { judul: `Aktifkan ${nama}?`, isi: 'Status petugas akan diubah. Petugas aktif melihat menu penanganan sesuai perannya.' }
  return { judul: `Nonaktifkan ${nama}?`, isi: 'Status petugas akan diubah. Petugas nonaktif tidak lagi melihat menu penanganan.' }
})

async function jalankan(): Promise<void> {
  const k = konfirmasi.value
  if (!k) return
  memproses.value = true
  try {
    if (k.jenis === 'hapus') await disiplinService.hapusPetugas(k.petugas.id)
    else await disiplinService.statusPetugas(k.petugas.id, k.jenis === 'aktifkan' ? 1 : 2)
    toast.success(k.jenis === 'hapus' ? 'Penugasan petugas dihapus.' : `Petugas ${k.jenis === 'aktifkan' ? 'diaktifkan' : 'dinonaktifkan'}.`)
  } catch (err) {
    toast.error(pesanGalat(err, 'Perubahan petugas gagal disimpan.'))
  } finally {
    memproses.value = false
    konfirmasi.value = null
    void muat()
  }
}

// --- tambah petugas
const dialog = ref(false)
const peranBaru = ref<PeranPetugas>('pic')
const kandidat = ref<KandidatPetugas | null>(null)
const galatTambah = ref<Record<string, string>>({})
const konfirmasiTambah = ref(false)
const menambah = ref(false)
const OPSI_PERAN_BARU = [
  { value: 'pic', label: PERAN_PETUGAS_LABEL.pic },
  { value: 'keuangan', label: PERAN_PETUGAS_LABEL.keuangan },
]

function bukaTambah(): void {
  peranBaru.value = 'pic'
  kandidat.value = null
  galatTambah.value = {}
  dialog.value = true
}

function gantiPeran(v: string): void {
  peranBaru.value = v === 'keuangan' ? 'keuangan' : 'pic'
  kandidat.value = null
}

function mintaTambah(): void {
  galatTambah.value = kandidat.value ? {} : { id_pengguna: 'Pilih pegawai yang akan ditugaskan.' }
  if (kandidat.value) konfirmasiTambah.value = true
}

async function tambah(): Promise<void> {
  if (!kandidat.value) return
  menambah.value = true
  try {
    await disiplinService.tambahPetugas(kandidat.value.id_pengguna, peranBaru.value)
    toast.success('Petugas ditambahkan.')
    dialog.value = false
    void muat()
  } catch (err) {
    const kolom = galatKolom(err)
    galatTambah.value = kodeGalat(err) === 'petugas_duplikat' ? { id_pengguna: pesanGalat(err, 'Pegawai sudah ditugaskan pada peran ini.') } : kolom
    if (!Object.keys(galatTambah.value).length) galatTambah.value = { id_pengguna: pesanGalat(err, 'Petugas gagal ditambahkan.') }
  } finally {
    menambah.value = false
    konfirmasiTambah.value = false
  }
}

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

onMounted(muat)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col gap-4" data-testid="disiplin-pengaturan-petugas">
    <UiNotice tone="info">{{ CATATAN_PETUGAS }}</UiNotice>
    <UiNotice v-if="galat" tone="danger">{{ galat }}</UiNotice>
    <UiCard flush fill>
      <UiTableToolbar label="Alat daftar petugas">
        <template #left>
          <div class="w-64"><UiSearchInput v-model="q" label="Cari petugas" placeholder="Cari nama atau NIP" data-testid="disiplin-petugas-cari" /></div>
          <div class="w-56"><UiSelect v-model="peran" :options="OPSI_PERAN" aria-label="Saring peran" size="sm" data-testid="disiplin-petugas-peran" /></div>
          <div class="w-44"><UiSelect v-model="status" :options="OPSI_STATUS" aria-label="Saring status" size="sm" data-testid="disiplin-petugas-status" /></div>
        </template>
        <template #right>
          <UiButton data-testid="disiplin-petugas-tambah" @click="bukaTambah"><Plus class="size-4" aria-hidden="true" /> Tambah petugas</UiButton>
        </template>
      </UiTableToolbar>
      <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="disiplin-petugas-tabel" @scroll.passive="updateActionsShadow">
        <table class="min-w-full text-sm">
          <thead class="bg-slate-50">
            <tr>
              <th scope="col" :class="TH">Pegawai</th>
              <th scope="col" :class="TH">Jabatan</th>
              <th scope="col" :class="TH">Peran</th>
              <th scope="col" :class="TH">Status</th>
              <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="memuat">
              <td colspan="5" class="p-0"><UiTableSkeleton :rows="5" :cols="5" label="Memuat petugas" /></td>
            </tr>
            <tr v-else-if="(data?.items.length ?? 0) === 0">
              <td colspan="5" class="p-0"><div class="isi-kosong px-4 py-8 text-center text-slate-500">Belum ada petugas yang cocok.</div></td>
            </tr>
            <template v-else>
              <tr v-for="p in data?.items ?? []" :key="p.id" class="group" :data-testid="`disiplin-petugas-baris-${p.id}`">
                <td class="px-4 py-3">
                  <p class="font-medium text-slate-900">{{ namaPetugas(p) }}</p>
                  <p class="font-mono text-xs text-slate-500">{{ p.nip ?? '—' }}</p>
                </td>
                <td class="px-4 py-3 text-slate-700">
                  <p>{{ p.jabatan ?? '—' }}</p>
                  <p v-if="p.unit" class="text-xs text-slate-500">{{ p.unit }}</p>
                </td>
                <td class="px-4 py-3 text-slate-700">{{ PERAN_PETUGAS_LABEL[p.peran] }}</td>
                <td class="px-4 py-3">
                  <UiBadge :tone="p.status === 1 ? 'success' : 'neutral'" size="sm">{{ p.status === 1 ? 'Aktif' : 'Tidak Aktif' }}</UiBadge>
                  <p v-if="!p.akun_memenuhi_syarat" class="mt-1 text-xs text-amber-700">Akun tidak lagi memenuhi syarat petugas</p>
                </td>
                <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                  <RowActionsMenu :actions="aksi(p)" :label="`Aksi untuk ${namaPetugas(p)}`" :testid="`disiplin-petugas-actions-${p.id}`" @select="pilihAksi(p, $event)" />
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

    <ConfirmDialog
      :open="konfirmasi !== null"
      :title="teksKonfirmasi.judul"
      :description="teksKonfirmasi.isi"
      :confirm-label="konfirmasi?.jenis === 'hapus' ? 'Ya, hapus' : 'Ya, lanjutkan'"
      :danger="konfirmasi?.jenis === 'hapus'"
      :loading="memproses"
      keep-open
      @update:open="(v) => { if (!v && !memproses) konfirmasi = null }"
      @confirm="jalankan"
    />

    <UiFormDialog v-model:open="dialog" title="Tambah petugas" description="Pegawai dipilih dari SIMPEG; menu penanganan muncul sesuai peran yang dipilih." testid="disiplin-petugas-dialog">
      <div class="flex flex-col gap-4">
        <UiRadioGroup :model-value="peranBaru" :options="OPSI_PERAN_BARU" label="Peran" required data-testid="disiplin-petugas-peran-baru" @update:model-value="gantiPeran" />
        <PilihKandidatPetugas v-model:kandidat="kandidat" :peran="peranBaru" :error="galatTambah.id_pengguna || galatTambah.peran" testid="disiplin-petugas-kandidat" />
      </div>
      <template #footer>
        <UiButton variant="secondary" @click="dialog = false">Batal</UiButton>
        <UiButton :loading="menambah" data-testid="disiplin-petugas-simpan" @click="mintaTambah">Tambah petugas</UiButton>
      </template>
    </UiFormDialog>

    <ConfirmDialog
      v-model:open="konfirmasiTambah"
      title="Tambah petugas?"
      description="Pegawai akan ditugaskan sesuai peran yang dipilih dan langsung mendapat akses menu penanganan."
      :loading="menambah"
      keep-open
      @confirm="tambah"
    />
  </div>
</template>
