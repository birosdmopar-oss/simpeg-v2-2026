<script setup lang="ts">
/**
 * Detail pengajuan PMK (PRD §6.11.1): data pengajuan, stepper dari `tahap[]` server, alasan penolakan, dan berkas yang
 * diunggah. Aksi (Edit, Proses/Setujui/Tolak PIC, Unduh berkas, Hapus) lewat satu menu ⋮ (`pmk-actions-<id>`) yang
 * disaring `aksi {}`/`aksi_tersedia[]` server. 404 → "Data tidak ditemukan"; 403 → "Anda tidak berhak …".
 *
 * CR-252 (V5 Fase 4, Figma H-06): satu `UiCard glass` "Detail PMK" berisi kepala ("PMK <jenis> - <nama>", teks disetujui
 * D-6 / PMK B-7; NIP, badge, ⋮) lalu sub-kartu: stepper `chip` besar (caption hanya dari `tahap[]` server: nama PIC dan
 * waktu, D-2), data pengajuan grid 4 kolom (isian tetap seperti main), dan Berkas sebagai `UiBarisBerkas` dengan Unduh
 * per berkas (D-3; endpoint yang sama dengan item ⋮, format dari `format_berkas`, tanpa ukuran D-1). Item ⋮ tidak berubah.
 */
import { formatApiDateTime, formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBarisBerkas, UiCard, UiContentSkeleton, UiNotice, UiStepper } from '@/shared/ui'

import PmkFormDialog from '../components/PmkFormDialog.vue'
import PmkProsesDialog from '../components/PmkProsesDialog.vue'
import StatusLayananBadge from '../components/StatusLayananBadge.vue'
import { useFokusPemicu } from '../composables/useFokusPemicu'
import { usePmkAksi } from '../composables/usePmkAksi'
import { aksiBarisPmk, LABEL_BAWAAN, labelAksiPmk } from '../rowActionsPmk'
import { LAYANAN_ROUTE } from '../routes.layanan'
import { KOLOM_BERKAS_PMK, pmkService } from '../services/pmk.service'
import { tahapKeSteps } from '../tahapStepper'
import type { KolomBerkasPmk, PmkItem } from '../types'

const route = useRoute()
const router = useRouter()
/** CR-258: id rute; `null` bila param kosong/tidak valid (mis. rute sudah berpindah) → tidak memuat. */
const id = computed<number | null>(() => {
  const n = Number(route.params.id)
  return Number.isInteger(n) && n > 0 ? n : null
})

const detail = ref<PmkItem | null>(null)
const labelBerkas = ref<Record<string, string>>({})
const memuat = ref(true)
const galat = ref('')
const formOpen = ref(false)

const crumbs = computed(() => [
  { label: 'Home', to: { name: 'home' } },
  { label: 'Layanan' },
  { label: 'PMK', to: { name: LAYANAN_ROUTE.PMK } },
  { label: 'Detail PMK' },
])

/** CR-258: token urutan — respons detail lama yang datang terlambat (id sudah berganti) diabaikan. */
let token = 0

async function muat(): Promise<void> {
  const sasaran = id.value
  if (sasaran === null) return
  const saya = ++token
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await pmkService.detail(sasaran)
    if (saya !== token) return
    detail.value = hasil
  } catch (e) {
    if (saya !== token) return
    detail.value = null
    galat.value = describeApiError(e).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

const aksi = usePmkAksi(async (jenis) => {
  if (jenis === 'hapus') {
    await router.replace({ name: LAYANAN_ROUTE.PMK })
    return
  }
  await muat()
})

// CR-258: detail dimuat oleh watcher id (di akhir script); label berkas cukup sekali.
onMounted(async () => {
  try {
    labelBerkas.value = (await pmkService.opsi()).berkas
  } catch {
    // Label bawaan dipakai bila opsi gagal (mis. role tanpa hak ajukan).
  }
})

function onAction(key: string): void {
  if (!detail.value) return
  if (key === 'edit') formOpen.value = true
  else aksi.pilih(key, detail.value)
}

function onSaved(): void {
  aksi.notice.value = { tone: 'success', text: 'Pengajuan PMK disimpan.' }
  void muat()
}

/** Putusan Horii U-2: waktu pengajuan dari `created_at` yang sudah dikirim server. */
const diajukan = computed(() => (detail.value?.created_at ? (formatApiDateTime(detail.value.created_at) ?? '-') : '-'))
const periode = computed(() => (detail.value ? `${tgl(detail.value.tgl_awal)} s.d. ${tgl(detail.value.tgl_akhir)}` : ''))
const subjekProses = computed(() => (detail.value ? `PMK ${detail.value.nama || detail.value.nip}` : ''))
// CR-072 butir 8: fokus kembali ke ⋮ setelah dialog proses ditutup (Esc, Batal, atau selesai).
useFokusPemicu(aksi.prosesOpen, () => (detail.value ? `[data-testid="pmk-actions-${detail.value.id}"]` : null))
// R1 F-2: cadangan = label bawaan yang sama dengan menu ⋮ (bukan kunci kolom mentah).
const labelKolom = (kolom: string): string => labelBerkas.value[kolom] ?? LABEL_BAWAAN[kolom] ?? kolom

/** Satu unduhan berkas sekaligus dari kartu Berkas (endpoint yang sama dengan item ⋮ "Unduh …"). */
const mengunduh = ref<KolomBerkasPmk | null>(null)
async function unduh(kolom: KolomBerkasPmk): Promise<void> {
  // R1 F-3: unduhan yang berjalan dari menu ⋮ (`busyId`) juga menahan unduhan dari kartu.
  if (!detail.value || mengunduh.value || aksi.busyId.value === detail.value.id) return
  mengunduh.value = kolom
  try {
    await aksi.unduh(detail.value, kolom)
  } finally {
    mengunduh.value = null
  }
}

const DT = 'text-[0.75rem] leading-4 text-v5-text-muted'
const DD = 'mt-0.5 text-[0.875rem] font-medium leading-5 text-v5-text [overflow-wrap:anywhere]'
const SUB = 'rounded-v5-lg border border-v5-border-subtle bg-white/70 p-5'

/**
 * CR-258: Vue Router memakai ulang halaman ini saat berpindah detail → detail (lonceng, back/forward, tautan). Saat id
 * berubah, keadaan detail lama dibersihkan (data, galat, notice, unduhan, dialog) lalu detail baru dimuat; param kosong
 * (meninggalkan halaman) tidak memicu GET.
 */
function bersihkan(): void {
  token++
  detail.value = null
  galat.value = ''
  mengunduh.value = null
  formOpen.value = false
  aksi.notice.value = null
  aksi.prosesOpen.value = false
  aksi.hapusOpen.value = false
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
    <div class="flex flex-col gap-4" data-testid="pmk-detail-page">
      <UiNotice v-if="galat" appearance="v5" tone="danger" data-testid="pmk-detail-error">{{ galat }}</UiNotice>
      <UiNotice v-if="aksi.notice.value" appearance="v5" :tone="aksi.notice.value.tone" data-testid="pmk-detail-notice">{{ aksi.notice.value.text }}</UiNotice>
      <UiContentSkeleton v-if="memuat && !detail" varian="detail" class="py-10" />

      <UiCard v-if="detail" glass title="Detail PMK">
        <div class="flex flex-wrap items-start justify-between gap-3" data-testid="pmk-detail-kepala">
          <div class="min-w-0">
            <!-- Judul kartu ("Detail PMK") sudah h2; kepala ini h3. -->
            <h3 class="text-[1.375rem] font-semibold leading-8 tracking-[-0.3px] text-v5-text">PMK {{ detail.jenis_pmk }} - {{ detail.nama || detail.nip }}</h3>
            <p class="text-[0.8125rem] font-medium leading-5 text-v5-text-secondary">NIP {{ detail.nip }}</p>
          </div>
          <div class="flex items-center gap-3">
            <StatusLayananBadge :label="detail.label_status" :nada="detail.nada_status" />
            <RowActionsMenu
              :actions="aksiBarisPmk(detail, { busy: aksi.busyId.value === detail.id, detail: false, labelBerkas })"
              :label="labelAksiPmk(detail, periode)"
              :testid="`pmk-actions-${detail.id}`"
              @select="onAction"
            />
          </div>
        </div>

        <div class="mt-5 flex flex-col gap-4">
          <div :class="[SUB, 'overflow-x-auto']" data-testid="pmk-stepper">
            <UiStepper :steps="tahapKeSteps(detail.tahap)" variant="chip" size="besar" />
          </div>

          <dl :class="[SUB, 'grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-4']" data-testid="pmk-detail-data">
            <div><dt :class="DT">Nama</dt><dd :class="DD" data-testid="pmk-detail-nama">{{ detail.nama || '-' }}</dd></div>
            <div><dt :class="DT">Jenis PMK</dt><dd :class="DD">{{ detail.jenis_pmk }}</dd></div>
            <div><dt :class="DT">Instansi</dt><dd :class="DD">{{ detail.instansi }}</dd></div>
            <div><dt :class="DT">Periode</dt><dd :class="DD">{{ periode }}</dd></div>
            <div><dt :class="DT">Masa Kerja</dt><dd :class="DD">{{ detail.mker_th }} tahun {{ detail.mker_bl }} bulan</dd></div>
            <div><dt :class="DT">Diajukan</dt><dd :class="DD" data-testid="pmk-detail-diajukan">{{ diajukan }}</dd></div>
            <div v-if="detail.status === 2 && detail.reason_note" class="sm:col-span-2 lg:col-span-4">
              <dt :class="DT">Alasan Penolakan</dt>
              <dd class="mt-0.5 whitespace-pre-line text-[0.875rem] font-medium leading-5 text-v5-error-strong [overflow-wrap:anywhere]" data-testid="pmk-alasan">{{ detail.reason_note }}</dd>
            </div>
          </dl>

          <section :class="SUB" aria-labelledby="pmk-berkas-judul">
            <h4 id="pmk-berkas-judul" class="mb-3 text-[0.875rem] font-semibold text-v5-text">Berkas</h4>
            <ul class="flex flex-col gap-3" data-testid="pmk-berkas">
              <li v-for="kolom in KOLOM_BERKAS_PMK" :key="kolom" :data-kolom="kolom">
                <!-- D-1/D-3: baris berkas + Unduh per berkas; format dari `format_berkas` server, tanpa ukuran. -->
                <UiBarisBerkas
                  v-if="detail.berkas[kolom]"
                  :nama="labelKolom(kolom)"
                  :ekstensi="detail.format_berkas?.[kolom] ?? ''"
                  bisa-unduh
                  :mengunduh="mengunduh === kolom"
                  :disabled="(mengunduh !== null && mengunduh !== kolom) || (mengunduh === null && aksi.busyId.value === detail.id)"
                  :testid="`pmk-detail-berkas-${kolom}`"
                  @unduh="unduh(kolom)"
                />
                <p v-else class="flex items-center justify-between gap-3 rounded-v5-md border border-dashed border-v5-border-subtle px-4 py-3 text-[0.875rem]" :data-testid="`pmk-detail-berkas-${kolom}-kosong`">
                  <span class="text-v5-text">{{ labelKolom(kolom) }}</span>
                  <span class="text-v5-text-muted">Belum ada</span>
                </p>
              </li>
            </ul>
          </section>
        </div>
      </UiCard>
    </div>

    <PmkFormDialog v-if="detail" v-model:open="formOpen" :row="detail" @saved="onSaved" />

    <PmkProsesDialog
      v-if="aksi.prosesRow.value"
      :open="aksi.prosesOpen.value"
      :aksi="aksi.prosesAksi.value"
      :subject="subjekProses"
      :loading="aksi.prosesBusy.value"
      :error="aksi.prosesError.value"
      @update:open="(v) => (aksi.prosesOpen.value = v)"
      @confirm="aksi.proses"
    />

    <ConfirmDialog
      :open="aksi.hapusOpen.value"
      title="Hapus pengajuan PMK?"
      description="Pengajuan beserta berkas yang diunggah akan dihapus."
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (aksi.hapusOpen.value = v)"
      @confirm="aksi.hapus"
    />
  </RedesignShell>
</template>
