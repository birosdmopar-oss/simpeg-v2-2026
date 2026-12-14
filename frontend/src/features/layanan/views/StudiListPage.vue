<script setup lang="ts">
/**
 * Daftar Tugas Belajar / Izin Belajar (berparameter `jenis`; PRD Fase 4 §6.7–6.8). Tab Saya (pegawai/PTT/PPPK), Perlu
 * Persetujuan (hanya bila server memberi `adalah_pic` = true), dan Monitoring (role 1/3). Tombol Ajukan hanya bila
 * `can_create` dari respons daftar. Item ⋮ dari `aksi {}` server; Hapus lewat ConfirmDialog. Halaman daftar ber-tabel
 * memakai pola gulir CR-069/CR-070.
 *
 * CR-251 (V5 Fase 4, Figma F-01..F-04/G-01): satu `UiCard glass fill` berjudul "Daftar <judul>", tab `underline-v5`
 * (angka Perlu Persetujuan dari `total` mode pic, pola CutiPage), `UiTableToolbar`, keadaan galat/offline
 * `UiStateMessage` dengan Muat Ulang. Filter Status hanya di tab Monitoring (D-10 b1; opsi = label status server). ⋮
 * "Perpanjangan" langsung membuka dialog perpanjangan di atas daftar (D-14 b2; hak tetap `aksi.perpanjangan`).
 */
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { tipeStateGalat, UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableToolbar, UiTabs } from '@/shared/ui'
import type { SelectOption, StateMessageType, TabItem } from '@/shared/ui'

import StudiFormDialog from '../components/StudiFormDialog.vue'
import StudiPerpanjanganDialog from '../components/StudiPerpanjanganDialog.vue'
import StudiProsesDialog, { type AksiProsesStudi } from '../components/StudiProsesDialog.vue'
import StudiTable from '../components/StudiTable.vue'
import { STUDI_CONFIG } from '../studiConfig'
import { ibService, tbService, type ModeStudi, type StudiItem, type StudiJenis, type StudiListResponse, type StudiOpsi, type StudiService } from '../services/studi.service'

const props = defineProps<{ jenis: StudiJenis }>()

const cfg = STUDI_CONFIG[props.jenis]
const service: StudiService = props.jenis === 'tb' ? tbService : ibService
const router = useRouter()
const auth = useAuthStore()
const PER_PAGE = 20

const crumbs = [{ label: 'Home', to: { name: 'home' } }, { label: 'Layanan' }, { label: cfg.judul }]
const admin = computed(() => auth.role === Role.SUPER_ADMIN || auth.role === Role.ADMIN_SATKER)
const pegawai = computed(() => auth.role === Role.PEGAWAI || auth.role === Role.PTT || auth.role === Role.PPPK)

const opsi = ref<StudiOpsi | null>(null)
const tab = ref<ModeStudi>(admin.value ? 'admin' : 'saya')
const search = ref('')
const page = ref(1)
const hasil = ref<StudiListResponse | null>(null)
/** CR-267 (4A): awal = memuat — tab bergantung opsi, jadi skeleton tampil selama opsi lalu daftar dimuat (bukan teks kosong). */
const memuat = ref(true)
const failure = ref<string | null>(null)
/** Galat memuat daftar (state V5 di area tabel); `failure` untuk galat aksi baris. */
const galat = ref<{ tipe: StateMessageType; pesan: string } | null>(null)
const notice = ref('')
const status = ref('')
const jumlahPic = ref<number | null>(null)

/** Opsi Status Monitoring = label status server (`TampilanStudi::LABEL`; kode 3 berlabel sama dengan 0). */
const STATUS_OPSI: SelectOption[] = [
  { value: '0', label: 'Menunggu PIC' },
  { value: '1', label: 'Disetujui' },
  { value: '2', label: 'Ditolak' },
]

const tabItems = computed<TabItem[]>(() => {
  const out: TabItem[] = []
  if (pegawai.value) out.push({ value: 'saya', label: 'Saya' })
  if (opsi.value?.adalah_pic) out.push({ value: 'pic', label: 'Perlu Persetujuan', badge: jumlahPic.value ?? undefined })
  if (admin.value) out.push({ value: 'admin', label: 'Monitoring' })
  return out
})

async function muat(): Promise<void> {
  memuat.value = true
  galat.value = null
  try {
    hasil.value = await service.list({ mode: tab.value, search: search.value, page: page.value, per_page: PER_PAGE, ...(tab.value === 'admin' && status.value !== '' ? { status: status.value } : {}) })
    // CR-251 R1 F-1: angka tab hanya dari daftar tanpa pencarian (pola CutiPage).
    if (tab.value === 'pic' && search.value.trim() === '') jumlahPic.value = hasil.value.total
  } catch (err) {
    hasil.value = null
    galat.value = { tipe: tipeStateGalat(err), pesan: describeApiError(err).message }
  } finally {
    memuat.value = false
  }
}

/** Angka tab Perlu Persetujuan (pola CutiPage): total mode pic, hanya bila server menyatakan PIC aktif. */
async function muatJumlahPic(): Promise<void> {
  if (!opsi.value?.adalah_pic) return
  try {
    jumlahPic.value = (await service.list({ mode: 'pic', page: 1, per_page: 1 })).total
  } catch {
    jumlahPic.value = null
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    // CR-251 R1 F-5: bila halaman berubah, pemantau gabungan di bawah yang memuat (satu request).
    if (page.value !== 1) page.value = 1
    else void muat()
  }, 300)
})
// CR-251 R1 F-5: reset dijalankan sinkron sebelum pemantau gabungan, jadi ganti tab/Status = satu request saja.
watch(
  tab,
  () => {
    page.value = 1
    status.value = ''
  },
  { flush: 'sync' },
)
watch(
  status,
  () => {
    page.value = 1
  },
  { flush: 'sync' },
)
watch([tab, status, page], () => void muat())

// --- Dialog & aksi baris ----------------------------------------------------------------------------------------------
const formOpen = ref(false)
const formRow = ref<StudiItem | null>(null)
const proses = ref<{ open: boolean; row: StudiItem | null; aksi: AksiProsesStudi }>({ open: false, row: null, aksi: 'setujui' })
const hapus = ref<{ open: boolean; row: StudiItem | null; loading: boolean }>({ open: false, row: null, loading: false })
const perpan = ref<{ open: boolean; row: StudiItem | null }>({ open: false, row: null })

function tambah(): void {
  notice.value = ''
  formRow.value = null
  formOpen.value = true
}

async function onAksi(row: StudiItem, key: string): Promise<void> {
  notice.value = ''
  failure.value = null
  if (key === 'edit') {
    formRow.value = row
    formOpen.value = true
  } else if (key === 'detail') {
    await router.push({ name: cfg.routeDetail, params: { id: row.id } })
  } else if (key === 'perpanjangan') {
    perpan.value = { open: true, row }
  } else if (key === 'setujui' || key === 'tolak') {
    proses.value = { open: true, row, aksi: key === 'setujui' ? 'setujui' : 'tolak' }
  } else if (key === 'surat') {
    try {
      simpanBerkas(await service.surat(row.id, `${cfg.jenis}-surat-${row.nip}`))
    } catch (err) {
      failure.value = describeApiError(err).message
    }
  } else if (key === 'hapus') {
    hapus.value = { open: true, row, loading: false }
  }
}

function onSelesai(pesan: string): void {
  notice.value = pesan
  void muat()
  if (tab.value !== 'pic') void muatJumlahPic()
}

async function konfirmasiHapus(): Promise<void> {
  const row = hapus.value.row
  if (!row) return
  hapus.value.loading = true
  try {
    await service.hapus(row.id)
    notice.value = `${cfg.judul} ${row.nama ?? row.nip} dihapus.`
  } catch (err) {
    failure.value = describeApiError(err).message
  } finally {
    hapus.value = { open: false, row: null, loading: false }
    void muat()
  }
}

onMounted(async () => {
  try {
    opsi.value = await service.opsi()
  } catch {
    opsi.value = null
  }
  if (tabItems.value.length > 0 && !tabItems.value.some((t) => t.value === tab.value)) tab.value = tabItems.value[0].value as ModeStudi
  void muat()
  if (tab.value !== 'pic') void muatJumlahPic()
})

const adaFilter = computed(() => search.value.trim() !== '' || status.value !== '')
const kosongPesan = computed(() => (tab.value === 'pic' ? `Tidak ada ${cfg.judul} yang menunggu persetujuan Anda.` : `Belum ada ${cfg.judul}.`))
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col" :data-testid="`${cfg.testid}-page`">
      <UiCard glass :title="`Daftar ${cfg.judul}`" flush fill class="flex min-h-0 flex-1 flex-col">
        <div v-if="tabItems.length > 0" class="shrink-0 border-t border-white/60 px-5">
          <UiTabs v-model="tab" :items="tabItems" variant="underline-v5" :aria-label="cfg.judul" :data-testid="`${cfg.testid}-tabs`" />
        </div>

        <UiTableToolbar class="shrink-0">
          <template #left>
            <UiButton v-if="hasil?.can_create" :data-testid="`${cfg.testid}-ajukan`" @click="tambah">
              <Plus class="h-4 w-4" aria-hidden="true" /> Ajukan {{ cfg.singkatan }}
            </UiButton>
          </template>
          <template #right>
            <UiSelect
              v-if="tab === 'admin'"
              v-model="status"
              aria-label="Status"
              placeholder="Semua Status"
              :options="STATUS_OPSI"
              clearable
              class="w-full sm:w-[11rem]"
              :data-testid="`${cfg.testid}-status`"
            />
            <UiSearchInput v-model="search" placeholder="Cari NIP / nama" :label="`Cari ${cfg.judul}`" class="w-full sm:w-[17.5rem]" :data-testid="`${cfg.testid}-search`" />
          </template>
        </UiTableToolbar>

        <div v-if="notice || failure" class="shrink-0 space-y-2 px-5 pt-3">
          <UiNotice v-if="notice" appearance="v5" tone="success" :data-testid="`${cfg.testid}-notice`">{{ notice }}</UiNotice>
          <UiNotice v-if="failure" appearance="v5" tone="danger" :data-testid="`${cfg.testid}-failure`">{{ failure }}</UiNotice>
        </div>

        <div v-if="galat" class="p-5" :data-testid="`${cfg.testid}-galat`" :data-state="galat.tipe">
          <UiStateMessage :type="galat.tipe" :title="galat.pesan" compact>
            <template #actions>
              <UiButton variant="primary" :data-testid="`${cfg.testid}-muat-ulang`" @click="muat">{{ galat.tipe === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
            </template>
          </UiStateMessage>
        </div>
        <StudiTable v-else :rows="hasil?.items ?? []" :cfg="cfg" :memuat="memuat" :kosong-pesan="kosongPesan" :ada-filter="adaFilter" @aksi="onAksi" />
        <div v-if="hasil && hasil.total > PER_PAGE" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="hasil.total" />
        </div>
      </UiCard>

      <StudiFormDialog v-model:open="formOpen" :row="formRow" :cfg="cfg" :service="service" @saved="onSelesai(formRow ? 'Data diperbarui.' : 'Pengajuan dikirim.')" />
      <StudiProsesDialog
        v-if="proses.row"
        v-model:open="proses.open"
        :row="proses.row"
        :aksi="proses.aksi"
        :cfg="cfg"
        :service="service"
        @saved="onSelesai(proses.aksi === 'setujui' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.')"
      />
      <StudiPerpanjanganDialog
        v-if="perpan.row && cfg.perpanjanganDiizinkan"
        v-model:open="perpan.open"
        :induk="perpan.row"
        :row="null"
        :service="service"
        @saved="onSelesai('Perpanjangan disimpan.')"
      />
      <ConfirmDialog
        :open="hapus.open"
        :title="`Hapus ${cfg.judul}`"
        :description="`Hapus ${cfg.judul} ${hapus.row?.nama ?? hapus.row?.nip ?? ''}? Data dan berkasnya dihapus permanen dan tercatat di audit.`"
        confirm-label="Ya, hapus"
        danger
        :loading="hapus.loading"
        @update:open="(v) => !hapus.loading && (hapus.open = v)"
        @confirm="konfirmasiHapus"
      />
    </div>
  </RedesignShell>
</template>
