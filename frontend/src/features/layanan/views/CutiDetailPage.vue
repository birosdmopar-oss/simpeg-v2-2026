<script setup lang="ts">
/**
 * Detail Cuti (PRD §6.11.1): data pengajuan, stepper tahap (dari `tahap[]` server), catatan approver, ketua tim,
 * lampiran bukti, dan surat. Aksi lewat satu menu ⋮ (`cuti-actions-<id>`) yang disaring `aksi {}` server. 404 → "Data
 * tidak ditemukan"; 403 → "Anda tidak berhak …" (describeApiError).
 *
 * CR-248 (V5 Fase 4, Figma B-12..B-15, E-04/E-05): satu `UiCard glass` "Detail Cuti" (label breadcrumb main) berisi kepala
 * (jenis — nama, NIP, badge, ⋮) lalu sub-kartu:
 * - Stepper `UiStepper variant="chip" size="besar"`, caption hanya dari `tahap[]` server (`nama_petugas`; waktu hanya
 *   Diajukan = `created_at`, CR-253 K-4) — FE tidak menyimpulkan tahap/waktu;
 * - data cuti grid 4 kolom, Tanggal = rentang ringkas "14–18 Desember 2026" (D-5);
 * - Catatan Persetujuan SELALU tampil, tiga kolom, "-" bila kosong (D-14 b-8);
 * - Berkas: lampiran + SATU baris surat = versi yang diunduh `GET cuti/{id}/surat` (TTE terakhir, kalau tidak belum TTE;
 *   K-6), `UiBarisBerkas`; Unduh surat hanya bila `aksi.unduh_surat` (D-3). Keterangan "Surat cuti (sudah/belum TTE)" = main.
 * Dialog hapus = teks B-17 (D-6), tombol "Ya, hapus". Dialog proses/TTE tidak diubah (CR-249/CR-250).
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBarisBerkas, UiCard, UiContentSkeleton, UiNotice, UiStepper, useToast } from '@/shared/ui'
import { rentangTanggalRingkas } from '@/shared/utils/rentangTanggal'

import CutiFormDialog from '../components/CutiFormDialog.vue'
import CutiProsesDialog from '../components/CutiProsesDialog.vue'
import EsignDialog from '../components/EsignDialog.vue'
import StatusLayananBadge from '../components/StatusLayananBadge.vue'
import { useCutiAksi } from '../composables/useCutiAksi'
import { useFokusPemicu } from '../composables/useFokusPemicu'
import { aksiBarisCuti, labelAksiCuti } from '../rowActionsCuti'
import { LAYANAN_ROUTE } from '../routes.layanan'
import { cutiService } from '../services/cuti.service'
import { tahapKeSteps } from '../tahapStepper'
import { DESKRIPSI_HAPUS_CUTI, judulHapusCuti, periodePenuhCuti } from '../teksCuti'
import type { CutiDetail, SuratCuti } from '../types'

const route = useRoute()
const router = useRouter()
/** CR-258: id rute; `null` bila param kosong/tidak valid (mis. rute sudah berpindah) → tidak memuat. */
const id = computed<number | null>(() => {
  const n = Number(route.params.id)
  return Number.isInteger(n) && n > 0 ? n : null
})

const detail = ref<CutiDetail | null>(null)
const memuat = ref(true)
const galat = ref('')

const crumbs = computed(() => [
  { label: 'Home', to: { name: 'home' } },
  { label: 'Layanan' },
  { label: 'Cuti', to: { name: LAYANAN_ROUTE.CUTI } },
  { label: 'Detail Cuti' },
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
    const hasil = await cutiService.detail(sasaran)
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

const aksi = useCutiAksi(async (jenis) => {
  if (jenis === 'hapus') {
    await router.replace({ name: LAYANAN_ROUTE.CUTI })
    return
  }
  await muat()
}, muat)

// CR-072 butir 8: fokus kembali ke ⋮ setelah dialog proses ditutup (Esc, Batal, atau selesai).
useFokusPemicu(aksi.prosesOpen, () => (detail.value ? `[data-testid="cuti-actions-${detail.value.id}"]` : null))


const periode = computed(() => (detail.value ? rentangTanggalRingkas(detail.value.tgl_mulai, detail.value.tgl_akhir, 'panjang') : ''))
const steps = computed(() => (detail.value ? tahapKeSteps(detail.value.tahap) : []))

/** K-6: satu baris surat = versi yang diunduh endpoint (TTE terakhir bila ada, selain itu belum TTE terakhir). */
const surat = computed<SuratCuti | null>(() => {
  const s = detail.value?.surat ?? []
  return [...s].reverse().find((x) => x.jenis === 'tte') ?? [...s].reverse().find((x) => x.jenis === 'belum_tte') ?? null
})

/** Lampiran yang diunduh endpoint `GET cuti/{id}/lampiran` = lampiran terakhir (sama seperti server). */
const lampiran = computed(() => detail.value?.lampiran.at(-1) ?? null)

const toast = useToast()
const mengunduh = ref<'lampiran' | 'surat' | null>(null)

async function unduh(jenis: 'lampiran' | 'surat'): Promise<void> {
  if (!detail.value || mengunduh.value) return
  mengunduh.value = jenis
  try {
    simpanBerkas(await (jenis === 'lampiran' ? cutiService.lampiran(detail.value.id) : cutiService.surat(detail.value.id)))
  } catch (e) {
    // CR-249 R1 F-2: satu wadah galat unduh di halaman ini (toast), sama dengan jalur ⋮ "Unduh surat".
    aksi.notice.value = null
    toast.error(describeApiError(e).message)
  } finally {
    mengunduh.value = null
  }
}

const formOpen = ref(false)

function onAction(key: string): void {
  if (!detail.value) return
  if (key === 'edit') formOpen.value = true
  else aksi.pilih(key, detail.value)
}

function onSaved(): void {
  aksi.notice.value = { tone: 'success', text: 'Pengajuan cuti disimpan.' }
  void muat()
}

const subjekProses = computed(() => (detail.value ? `${detail.value.nama_jenis_cuti} - ${detail.value.nama}` : ''))
/** D-14 b-8: tiga kolom catatan selalu tampil; kosong → "-". */
const catatan = computed(() => {
  const r = detail.value?.riwayat_approval
  return [
    { label: 'Catatan Petugas', teks: r?.keterangan_petugas_approval },
    { label: 'Alasan Atasan Langsung', teks: r?.reason_note_al },
    { label: 'Alasan Pejabat Berwenang', teks: r?.reason_note_pyb },
  ].map((c) => ({ label: c.label, teks: c.teks && c.teks.trim() !== '' ? c.teks : '-' }))
})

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
  aksi.esignOpen.value = false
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
    <div class="flex flex-col gap-4" data-testid="cuti-detail-page">
      <UiNotice v-if="galat" appearance="v5" tone="danger" data-testid="cuti-detail-error">{{ galat }}</UiNotice>
      <UiNotice v-if="aksi.notice.value" appearance="v5" :tone="aksi.notice.value.tone" data-testid="cuti-detail-notice">{{ aksi.notice.value.text }}</UiNotice>
      <UiContentSkeleton v-if="memuat && !detail" varian="detail" class="py-10" />

      <UiCard v-if="detail" glass title="Detail Cuti">
        <div class="flex flex-wrap items-start justify-between gap-3" data-testid="cuti-detail-kepala">
          <div class="min-w-0">
            <!-- Judul kartu ("Detail Cuti") sudah h2; kepala ini h3 supaya tidak ada dua h2 berurutan. -->
            <h3 class="text-[1.375rem] font-semibold leading-8 tracking-[-0.3px] text-v5-text">{{ detail.nama_jenis_cuti }} — {{ detail.nama }}</h3>
            <p class="text-[0.8125rem] font-medium leading-5 text-v5-text-secondary">NIP {{ detail.nip }}</p>
          </div>
          <div class="flex items-center gap-3">
            <StatusLayananBadge :label="detail.label_status" :nada="detail.nada_status" />
            <RowActionsMenu
              :actions="aksiBarisCuti(detail, { busy: aksi.busyId.value === detail.id, detail: false })"
              :label="labelAksiCuti(detail, periodePenuhCuti(detail), true)"
              :testid="`cuti-actions-${detail.id}`"
              @select="onAction"
            />
          </div>
        </div>

        <div class="mt-5 flex flex-col gap-4">
          <div :class="[SUB, 'overflow-x-auto']" data-testid="cuti-stepper">
            <UiStepper :steps="steps" variant="chip" size="besar" />
          </div>

          <dl :class="[SUB, 'grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-4']" data-testid="cuti-detail-data">
            <div><dt :class="DT">Tanggal</dt><dd :class="DD" data-testid="cuti-detail-periode">{{ periode }}</dd></div>
            <div><dt :class="DT">Lama</dt><dd :class="DD">{{ detail.lama_cuti }} hari</dd></div>
            <div><dt :class="DT">Atasan Langsung</dt><dd :class="DD">{{ detail.nama_atasan_langsung ?? '—' }}</dd></div>
            <div><dt :class="DT">Pejabat Berwenang</dt><dd :class="DD">{{ detail.nama_yang_menyetujui ?? '—' }}</dd></div>
            <div><dt :class="DT">No. Telepon Saat Cuti</dt><dd :class="DD">{{ detail.no_telp_saat_cuti || '—' }}</dd></div>
            <div><dt :class="DT">Alamat Saat Cuti</dt><dd :class="DD">{{ detail.alamat_saat_cuti || '—' }}</dd></div>
            <div><dt :class="DT">Keterangan</dt><dd :class="[DD, 'whitespace-pre-line']">{{ detail.keterangan || '—' }}</dd></div>
            <div v-if="detail.ketua_tim_detail.length">
              <dt :class="DT">Tembusan Ketua Tim</dt>
              <dd :class="DD">{{ detail.ketua_tim_detail.map((k) => k.nama).join(', ') }}</dd>
            </div>
          </dl>

          <section :class="SUB" aria-labelledby="cuti-catatan-judul">
            <h4 id="cuti-catatan-judul" class="mb-3 text-[0.875rem] font-semibold text-v5-text">Catatan Persetujuan</h4>
            <dl class="grid gap-x-6 gap-y-4 md:grid-cols-3" data-testid="cuti-catatan">
              <div v-for="c in catatan" :key="c.label">
                <dt :class="DT">{{ c.label }}</dt>
                <dd :class="[DD, 'whitespace-pre-line']">{{ c.teks }}</dd>
              </div>
            </dl>
          </section>

          <section :class="SUB" aria-labelledby="cuti-berkas-judul">
            <h4 id="cuti-berkas-judul" class="mb-3 text-[0.875rem] font-semibold text-v5-text">Berkas</h4>
            <ul class="flex flex-col gap-3" data-testid="cuti-berkas">
              <li v-if="lampiran">
                <UiBarisBerkas
                  :nama="lampiran.display_name ?? 'berkas'"
                  bisa-unduh
                  :mengunduh="mengunduh === 'lampiran'"
                  :disabled="mengunduh === 'surat'"
                  testid="cuti-lampiran"
                  @unduh="unduh('lampiran')"
                />
                <p class="mt-1 px-1 text-[0.75rem] text-v5-text-muted">Lampiran bukti</p>
              </li>
              <li v-if="surat" :data-jenis="surat.jenis">
                <UiBarisBerkas
                  :nama="surat.display_name || 'Surat cuti'"
                  :ekstensi="surat.file_ext ?? ''"
                  :bisa-unduh="detail.aksi.unduh_surat === true"
                  :mengunduh="mengunduh === 'surat'"
                  :disabled="mengunduh === 'lampiran'"
                  testid="cuti-surat"
                  @unduh="unduh('surat')"
                />
                <p class="mt-1 px-1 text-[0.75rem] text-v5-text-muted" data-testid="cuti-surat-jenis">Surat cuti {{ surat.jenis === 'tte' ? '(sudah TTE)' : '(belum TTE)' }}</p>
              </li>
              <li v-if="!lampiran && !surat" class="text-[0.875rem] text-v5-text-muted">Belum ada berkas.</li>
            </ul>
          </section>
        </div>
      </UiCard>
    </div>

    <CutiFormDialog v-if="detail" v-model:open="formOpen" :row="detail" @saved="onSaved" />

    <CutiProsesDialog
      v-if="aksi.prosesRow.value"
      :open="aksi.prosesOpen.value"
      :aksi="aksi.prosesAksi.value"
      :atas-nama="aksi.prosesAtasNama.value"
      :subject="subjekProses"
      :loading="aksi.prosesBusy.value"
      :error="aksi.prosesError.value"
      @update:open="(v) => (aksi.prosesOpen.value = v)"
      @confirm="aksi.proses"
    />

    <EsignDialog
      :open="aksi.esignOpen.value"
      :subject="aksi.esignRow.value ? `surat cuti ${aksi.esignRow.value.nama}` : ''"
      :loading="aksi.esignBusy.value"
      :errors="aksi.esignErrors.value"
      :umum="aksi.esignUmum.value"
      :atas-nama="aksi.esignAtasNama.value ? (aksi.esignRow.value?.nama_yang_menyetujui ?? aksi.esignRow.value?.nama_atasan_langsung ?? 'pejabat penanda tangan') : ''"
      @update:open="(v) => (aksi.esignOpen.value = v)"
      @confirm="aksi.esign"
    />

    <ConfirmDialog
      :open="aksi.hapusOpen.value"
      :title="judulHapusCuti(detail)"
      :description="DESKRIPSI_HAPUS_CUTI"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (aksi.hapusOpen.value = v)"
      @confirm="aksi.hapus"
    />
  </RedesignShell>
</template>
