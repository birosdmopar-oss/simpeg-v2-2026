<script setup lang="ts">
/**
 * Detail Tugas Belajar / Izin Belajar (berparameter `jenis`). Stepper dari `tahap[]` server; data dari `GET {jenis}/{id}`.
 * Tombol halaman (Ubah, Setujui, Tolak, Perpanjangan, Hapus) mengikuti `aksi {}` server. Lampiran dan perpanjangan
 * memakai ⋮ per baris (AGENTS §1). Label slot berkas dari `GET {jenis}/opsi`, bukan dari konfigurasi FE.
 *
 * CR-251 (V5 Fase 4, Figma F-07/G-03): satu `UiCard glass` berjudul nama modul (D-4); kepala = "<judul> — <nama>", NIP, badge,
 * dan ⋮ (pola CutiDetailPage, a12; item = `aksiBarisStudi(..., { detail: false })`). Stepper `UiStepper variant="chip"
 * size="besar"` dengan caption nama/waktu hanya dari `tahap[]` server (label "Ditolak oleh <nama>" dari server). Data
 * Pengajuan menampilkan Keterangan (D-14 b3). Lampiran dan surat = `UiBarisBerkas` dengan Unduh (D-1/D-3; format dari
 * ekstensi, tanpa ukuran). Periode tetap tanggal penuh (D-5). Path berkas mentah (`file_sp`, `file_1..3`) tidak dipakai.
 */
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBarisBerkas, UiBadge, UiButton, UiCard, UiNotice, UiStepper, UiContentSkeleton } from '@/shared/ui'
import type { Step } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import StudiFormDialog from '../components/StudiFormDialog.vue'
import StudiPerpanjanganDialog from '../components/StudiPerpanjanganDialog.vue'
import StudiProsesDialog, { type AksiProsesStudi } from '../components/StudiProsesDialog.vue'
import { STUDI_CONFIG } from '../studiConfig'
import { aksiBarisStudi, labelAksiStudi } from '../rowActionsStudi'
import { ibService, tbService, type PerpanjanganStudi, type StudiItem, type StudiDetail, type StudiJenis, type StudiOpsi, type StudiService } from '../services/studi.service'

const props = defineProps<{ jenis: StudiJenis }>()

const auth = useAuthStore()
const cfg = STUDI_CONFIG[props.jenis]
const service: StudiService = props.jenis === 'tb' ? tbService : ibService
const route = useRoute()
const router = useRouter()
/** CR-258: id rute; `null` bila param kosong/tidak valid (mis. rute sudah berpindah) → tidak memuat. */
const id = computed<number | null>(() => {
  const n = Number(route.params.id)
  return Number.isInteger(n) && n > 0 ? n : null
})

const crumbs = computed(() => [
  { label: 'Home', to: { name: 'home' } },
  { label: 'Layanan' },
  { label: cfg.judul, to: { name: cfg.routeList } },
  { label: detail.value?.nama ?? `#${id.value ?? ''}` },
])

const detail = ref<StudiDetail | null>(null)
const opsi = ref<StudiOpsi | null>(null)
const memuat = ref(false)
const failure = ref<string | null>(null)
const notice = ref('')

/** CR-258: token urutan — respons detail lama yang datang terlambat (id sudah berganti) diabaikan. */
let token = 0

async function muat(): Promise<void> {
  const sasaran = id.value
  if (sasaran === null) return
  const saya = ++token
  memuat.value = true
  failure.value = null
  try {
    const hasil = await service.detail(sasaran)
    if (saya !== token) return
    detail.value = hasil
  } catch (err) {
    if (saya !== token) return
    detail.value = null
    failure.value = describeApiError(err).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

// CR-258: detail dimuat oleh watcher id (di akhir script); opsi (label slot berkas) cukup sekali.
onMounted(async () => {
  try {
    opsi.value = await service.opsi()
  } catch {
    opsi.value = null
  }
})

const labelSlot = (tag: string | null): string => opsi.value?.slot_berkas.find((s) => s.tag === tag)?.label ?? tag ?? 'Berkas'
const tanggal = (t: string): string => (t ? t.split('-').reverse().join('/') : '-')

// --- Dialog ----------------------------------------------------------------------------------------------------------
const formOpen = ref(false)
const proses = ref<{ open: boolean; aksi: AksiProsesStudi }>({ open: false, aksi: 'setujui' })
const perpan = ref<{ open: boolean; row: PerpanjanganStudi | null }>({ open: false, row: null })
const hapus = ref<{ open: boolean; loading: boolean; perpanjangan: PerpanjanganStudi | null }>({ open: false, loading: false, perpanjangan: null })
const hapusInduk = ref(false)

function onSelesai(pesan: string): void {
  notice.value = pesan
  void muat()
}

async function unduhLampiran(idAttachment: number, tag: string | null): Promise<void> {
  try {
    if (id.value === null) return
    simpanBerkas(await service.lampiran(id.value, idAttachment, `${cfg.jenis}-${labelSlot(tag)}`))
  } catch (err) {
    failure.value = describeApiError(err).message
  }
}

async function unduhSurat(): Promise<void> {
  try {
    if (id.value === null) return
    simpanBerkas(await service.surat(id.value, `${cfg.jenis}-surat`))
  } catch (err) {
    failure.value = describeApiError(err).message
  }
}

/** Tahap server → langkah Stepper chip; caption hanya dari data (`nama_petugas`, `waktu`), FE tidak menyimpulkan nama. */
const steps = computed<Step[]>(() =>
  (detail.value?.tahap ?? []).map((t) => ({ label: t.label, state: t.state, nama: t.nama_petugas, waktu: t.waktu ? (formatApiDateTime(t.waktu) ?? null) : null })),
)

const TONE: Record<string, 'success' | 'warning' | 'danger' | 'info' | 'neutral'> = { success: 'success', warning: 'warning', danger: 'danger', info: 'info', primary: 'info' }
const nadaBadge = computed(() => TONE[detail.value?.nada_status ?? ''] ?? 'neutral')

const mengunduh = ref<string | null>(null)

async function unduhLampiranBaris(idAttachment: number, tag: string | null): Promise<void> {
  mengunduh.value = `l-${idAttachment}`
  try {
    await unduhLampiran(idAttachment, tag)
  } finally {
    mengunduh.value = null
  }
}

async function unduhSuratBaris(idAttachment: number): Promise<void> {
  mengunduh.value = `s-${idAttachment}`
  try {
    // CR-251 R1 F-7: unduh berkas baris itu lewat endpoint lampiran ber-id (BE menerima kode surat), bukan selalu surat terbaru.
    if (id.value === null) return
    simpanBerkas(await service.lampiran(id.value, idAttachment, `${cfg.jenis}-surat`))
  } catch (err) {
    failure.value = describeApiError(err).message
  } finally {
    mengunduh.value = null
  }
}

/** ⋮ kepala detail (a12): aksi yang sama dengan baris daftar, tanpa "Lihat detail". */
function onAksiKepala(key: string): void {
  notice.value = ''
  if (key === 'edit') formOpen.value = true
  else if (key === 'setujui' || key === 'tolak') proses.value = { open: true, aksi: key }
  else if (key === 'perpanjangan') perpan.value = { open: true, row: null }
  else if (key === 'surat') void unduhSurat()
  else if (key === 'hapus') hapusInduk.value = true
}
const aksiKepala = computed<RowAction[]>(() => (detail.value ? aksiBarisStudi(detail.value as StudiItem, cfg, { detail: false }) : []))

function aksiPerpan(): RowAction[] {
  return [
    { key: 'edit', label: 'Edit' },
    { key: 'hapus', label: 'Hapus', danger: true },
  ]
}

function onPerpanAksi(p: PerpanjanganStudi, key: string): void {
  if (key === 'edit') perpan.value = { open: true, row: p }
  else if (key === 'hapus') hapus.value = { open: true, loading: false, perpanjangan: p }
}

async function konfirmasiHapus(): Promise<void> {
  hapus.value.loading = true
  try {
    if (hapus.value.perpanjangan) {
      await service.hapusPerpanjangan(hapus.value.perpanjangan.id)
      notice.value = 'Perpanjangan dihapus.'
    }
  } catch (err) {
    failure.value = describeApiError(err).message
  } finally {
    hapus.value = { open: false, loading: false, perpanjangan: null }
    void muat()
  }
}

async function hapusPengajuan(): Promise<void> {
  try {
    if (id.value === null) return
    await service.hapus(id.value)
    await router.push({ name: cfg.routeList })
  } catch (err) {
    failure.value = describeApiError(err).message
    hapusInduk.value = false
  }
}

const bolehPerpanjangan = computed(() => detail.value?.aksi.perpanjangan === true && cfg.perpanjanganDiizinkan)

/**
 * CR-258: Vue Router memakai ulang halaman ini saat berpindah detail → detail (lonceng, back/forward, tautan). Saat id
 * berubah, keadaan detail lama dibersihkan (data, galat, notice, unduhan, dialog) lalu detail baru dimuat; param kosong
 * (meninggalkan halaman) tidak memicu GET.
 */
function bersihkan(): void {
  token++
  detail.value = null
  failure.value = null
  notice.value = ''
  mengunduh.value = null
  formOpen.value = false
  proses.value = { open: false, aksi: 'setujui' }
  perpan.value = { open: false, row: null }
  hapus.value = { open: false, loading: false, perpanjangan: null }
  hapusInduk.value = false
}

watch(
  id,
  (baru, lama) => {
    if (baru === null) return
    if (lama !== undefined && lama !== baru) bersihkan()
    void muat()
  },
  { immediate: true },
)
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="flex flex-col gap-4" :data-testid="`${cfg.testid}-detail-page`">
      <UiNotice v-if="notice" appearance="v5" tone="success" :data-testid="`${cfg.testid}-detail-notice`">{{ notice }}</UiNotice>
      <UiNotice v-if="failure" appearance="v5" tone="danger" :data-testid="`${cfg.testid}-detail-failure`">{{ failure }}</UiNotice>
      <UiContentSkeleton v-if="memuat && !detail" varian="detail" class="py-6" />

      <UiCard v-if="detail" glass :title="cfg.judul">
        <div class="flex flex-wrap items-start justify-between gap-3" :data-testid="`${cfg.testid}-detail-kepala`">
          <div class="min-w-0">
            <h2 class="text-[1.125rem] font-semibold leading-7 text-v5-text">{{ cfg.judul }} — {{ detail.nama ?? detail.nip }}</h2>
            <p class="text-[0.8125rem] leading-5 text-v5-text-muted">NIP {{ detail.nip }}</p>
          </div>
          <div class="flex items-center gap-3">
            <UiBadge :tone="nadaBadge" size="sm" class="whitespace-nowrap" :data-testid="`${cfg.testid}-detail-status`">{{ detail.label_status }}</UiBadge>
            <RowActionsMenu :actions="aksiKepala" :label="labelAksiStudi(detail, cfg)" :testid="`${cfg.testid}-detail-actions`" @select="onAksiKepala" />
          </div>
        </div>

        <div class="mt-5 overflow-x-auto" :data-testid="`${cfg.testid}-stepper`">
          <UiStepper :steps="steps" variant="chip" size="besar" />
        </div>

        <section class="mt-6" aria-labelledby="studi-data-judul">
          <h3 id="studi-data-judul" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Data Pengajuan</h3>
          <dl class="grid gap-x-6 gap-y-4 text-[0.875rem] sm:grid-cols-2 lg:grid-cols-4" :data-testid="`${cfg.testid}-data`">
            <div><dt class="text-[0.75rem] text-v5-text-muted">NIP</dt><dd class="text-v5-text">{{ detail.nip }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Nama</dt><dd class="text-v5-text">{{ detail.nama ?? '-' }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Institusi</dt><dd class="text-v5-text">{{ detail.institusi_pendidikan }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Jurusan</dt><dd class="text-v5-text">{{ detail.jurusan_pendidikan }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Lokasi Pendidikan</dt><dd class="text-v5-text">{{ detail.lokasi_pendidikan }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Lembaga Pendana</dt><dd class="text-v5-text">{{ detail.lembaga_yang_mendanai }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Periode</dt><dd class="text-v5-text">{{ tanggal(detail.tgl_mulai) }} – {{ tanggal(detail.tgl_akhir) }}</dd></div>
            <div><dt class="text-[0.75rem] text-v5-text-muted">Unit Pendidikan</dt><dd class="text-v5-text">{{ detail.up }}</dd></div>
            <div v-if="detail.sk.no_sk"><dt class="text-[0.75rem] text-v5-text-muted">No. SK</dt><dd class="text-v5-text">{{ detail.sk.no_sk }} ({{ tanggal(detail.sk.tgl_sk ?? '') }})</dd></div>
            <div class="sm:col-span-2" :data-testid="`${cfg.testid}-keterangan`">
              <dt class="text-[0.75rem] text-v5-text-muted">Keterangan</dt><dd class="text-v5-text [overflow-wrap:anywhere]">{{ detail.keterangan || '-' }}</dd>
            </div>
            <div v-if="detail.reason_note" class="sm:col-span-2"><dt class="text-[0.75rem] text-v5-text-muted">Alasan</dt><dd class="text-v5-text">{{ detail.reason_note }}</dd></div>
          </dl>
        </section>

        <section class="mt-6" aria-labelledby="studi-berkas-judul">
          <h3 id="studi-berkas-judul" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Berkas Lampiran</h3>
          <p v-if="detail.lampiran.length === 0 && detail.surat.length === 0" class="text-[0.875rem] text-v5-text-muted" :data-testid="`${cfg.testid}-lampiran-kosong`">Belum ada berkas.</p>
          <ul v-else class="grid gap-3 md:grid-cols-2">
            <li v-for="l in detail.lampiran" :key="`l-${l.id_attachment}`">
              <UiBarisBerkas
                :nama="l.display_name ?? labelSlot(l.tag)"
                bisa-unduh
                :mengunduh="mengunduh === `l-${l.id_attachment}`"
                :testid="`${cfg.testid}-lampiran-${l.id_attachment}`"
                @unduh="unduhLampiranBaris(l.id_attachment, l.tag)"
              />
              <p class="mt-1 px-1 text-[0.75rem] text-v5-text-muted">{{ labelSlot(l.tag) }}</p>
            </li>
            <li v-for="sr in detail.surat" :key="`s-${sr.id_attachment}`">
              <UiBarisBerkas
                :nama="sr.display_name ?? `Surat ${cfg.judul}`"
                :bisa-unduh="detail.aksi.unduh_surat === true"
                :mengunduh="mengunduh === `s-${sr.id_attachment}`"
                :testid="`${cfg.testid}-surat-${sr.id_attachment}`"
                @unduh="unduhSuratBaris(sr.id_attachment)"
              />
              <p class="mt-1 px-1 text-[0.75rem] text-v5-text-muted">Surat {{ cfg.judul }}</p>
            </li>
          </ul>
        </section>

        <section v-if="cfg.perpanjanganDiizinkan" class="mt-6" aria-labelledby="studi-perpan-judul">
          <div class="mb-3 flex items-center justify-between gap-3">
            <h3 id="studi-perpan-judul" class="text-[0.9375rem] font-semibold text-v5-text">Perpanjangan</h3>
            <UiButton v-if="bolehPerpanjangan" variant="secondary" appearance="outline" :data-testid="`${cfg.testid}-perpanjangan-tambah`" @click="perpan = { open: true, row: null }">
              <Plus class="h-4 w-4" aria-hidden="true" /> Tambah
            </UiButton>
          </div>
          <p v-if="detail.perpanjangan.length === 0" class="text-[0.875rem] text-v5-text-muted">Belum ada perpanjangan.</p>
          <div v-else class="scrollbar-slim overflow-x-auto rounded-v5-md border border-v5-border-subtle">
            <table class="min-w-full text-left text-[0.875rem]">
              <thead>
                <tr>
                  <th scope="col" class="bg-slate-50 px-4 py-3 text-[0.75rem] font-normal text-v5-text-muted">Tgl. Mulai</th>
                  <th scope="col" class="bg-slate-50 px-4 py-3 text-[0.75rem] font-normal text-v5-text-muted">Tgl. Akhir</th>
                  <th scope="col" class="bg-slate-50 px-4 py-3 text-[0.75rem] font-normal text-v5-text-muted">Surat Perpanjangan TB</th>
                  <th v-if="auth.role === Role.SUPER_ADMIN" scope="col" class="bg-slate-50 px-4 py-3 text-right text-[0.75rem] font-normal text-v5-text-muted">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-v5-border-subtle">
                <tr v-for="p in detail.perpanjangan" :key="p.id" :data-testid="`${cfg.testid}-perpan-${p.id}`">
                  <td class="whitespace-nowrap px-4 py-3 text-v5-text" data-kolom="tgl-mulai">{{ tanggal(p.tgl_mulai_perpan) }}</td>
                  <td class="whitespace-nowrap px-4 py-3 text-v5-text" data-kolom="tgl-akhir">{{ tanggal(p.tgl_akhir_perpan) }}</td>
                  <td class="px-4 py-3 text-v5-text-secondary">{{ p.lampiran.map((l) => l.display_name).filter(Boolean).join(', ') || '-' }}</td>
                  <td v-if="auth.role === Role.SUPER_ADMIN" class="px-4 py-3 text-right">
                    <RowActionsMenu :actions="aksiPerpan()" :label="`Aksi untuk perpanjangan ${tanggal(p.tgl_akhir_perpan)}`" :testid="`${cfg.testid}-perpan-actions-${p.id}`" @select="onPerpanAksi(p, $event)" />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </UiCard>

      <StudiFormDialog v-if="detail" v-model:open="formOpen" :row="detail" :cfg="cfg" :service="service" @saved="onSelesai('Data diperbarui.')" />
      <StudiProsesDialog
        v-if="detail"
        v-model:open="proses.open"
        :row="detail"
        :aksi="proses.aksi"
        :cfg="cfg"
        :service="service"
        @saved="onSelesai(proses.aksi === 'setujui' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.')"
      />
      <StudiPerpanjanganDialog
        v-if="detail"
        v-model:open="perpan.open"
        :induk="detail"
        :row="perpan.row"
        :service="service"
        @saved="onSelesai('Perpanjangan disimpan.')"
      />
      <ConfirmDialog
        :open="hapus.open"
        title="Hapus Perpanjangan"
        description="Hapus perpanjangan ini? Berkasnya dihapus permanen dan tercatat di audit."
        confirm-label="Ya, hapus"
        danger
        :loading="hapus.loading"
        @update:open="(v) => !hapus.loading && (hapus.open = v)"
        @confirm="konfirmasiHapus"
      />
      <ConfirmDialog
        :open="hapusInduk"
        :title="`Hapus ${cfg.judul}`"
        description="Hapus pengajuan ini beserta berkasnya? Data dihapus permanen dan tercatat di audit."
        confirm-label="Ya, hapus"
        danger
        @update:open="(v) => (hapusInduk = v)"
        @confirm="hapusPengajuan"
      />
    </div>
  </RedesignShell>
</template>
